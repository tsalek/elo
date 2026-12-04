<?php

declare(strict_types=1);

namespace Domain;

/**
 * Wynik przeliczenia sezonu: tabela graczy i mecze z wyliczonymi zmianami rankingu.
 */
final class SeasonTable
{
    /** @var array<int, PlayerStanding> */
    private readonly array $byPlayerId;

    /** @var array<int, Player> wszyscy gracze, także pominięci w tabeli (do nazw w historii meczów) */
    private readonly array $players;

    /**
     * @param list<PlayerStanding> $standings od najwyższego rankingu
     * @param list<RatedMatch> $matches chronologicznie
     * @param array<int, Player> $players
     */
    public function __construct(
        public readonly array $standings,
        public readonly array $matches,
        array $players = [],
    ) {
        $byPlayerId = [];
        foreach ($standings as $standing) {
            $byPlayerId[$standing->player->id] = $standing;
            $players[$standing->player->id] ??= $standing->player;
        }
        $this->byPlayerId = $byPlayerId;
        $this->players = $players;
    }

    public function standingOf(int $playerId): ?PlayerStanding
    {
        return $this->byPlayerId[$playerId] ?? null;
    }

    public function player(int $playerId): ?Player
    {
        return $this->players[$playerId] ?? null;
    }

    public function playerName(int $playerId): string
    {
        return $this->player($playerId)->name ?? '?';
    }

    /** Tabela bez graczy, którzy nie rozegrali w sezonie żadnego meczu. */
    public function withoutInactivePlayers(): self
    {
        return $this->filterStandings(static fn (PlayerStanding $s): bool => $s->played > 0);
    }

    /** Tabela bez ukrytych graczy; ich mecze zostają w historii. */
    public function withoutHiddenPlayers(): self
    {
        return $this->filterStandings(static fn (PlayerStanding $s): bool => !$s->player->hidden);
    }

    /** @param callable(PlayerStanding): bool $keep */
    private function filterStandings(callable $keep): self
    {
        return new self(array_values(array_filter($this->standings, $keep)), $this->matches, $this->players);
    }

    /** @return list<RatedMatch> od najnowszego */
    public function latestMatches(?int $limit = null): array
    {
        return array_slice(array_reverse($this->matches), 0, $limit);
    }

    /** @return list<RatedMatch> od najnowszego */
    public function matchesOf(int $playerId): array
    {
        return array_values(array_filter(
            $this->latestMatches(),
            static fn (RatedMatch $m): bool => $m->involves($playerId),
        ));
    }

    /** @return list<HeadToHead> od rywala, z którym gracz grał najczęściej */
    public function headToHead(int $playerId): array
    {
        /** @var array<int, array{played: int, wins: int, points: int}> $stats */
        $stats = [];
        foreach ($this->matches as $match) {
            if (!$match->involves($playerId)) {
                continue;
            }
            $opponentId = $match->opponentOf($playerId);
            $row = $stats[$opponentId] ?? ['played' => 0, 'wins' => 0, 'points' => 0];
            $row['played']++;
            $row['wins'] += $match->isWonBy($playerId) ? 1 : 0;
            $row['points'] += $match->deltaFor($playerId);
            $stats[$opponentId] = $row;
        }

        $result = [];
        foreach ($stats as $opponentId => $row) {
            $opponent = $this->player($opponentId);
            if ($opponent !== null) {
                $result[] = new HeadToHead($opponent, $row['played'], $row['wins'], $row['points']);
            }
        }
        usort(
            $result,
            static fn (HeadToHead $a, HeadToHead $b): int => ($b->played <=> $a->played)
                ?: Names::compare($a->opponent->name, $b->opponent->name),
        );

        return $result;
    }
}
