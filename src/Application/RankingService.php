<?php

declare(strict_types=1);

namespace Application;

use Domain\MatchRepository;
use Domain\Player;
use Domain\PlayerName;
use Domain\PlayerRepository;
use Domain\RatedMatch;
use Domain\RatingReplay;
use Domain\Season;
use Domain\SeasonRepository;
use Domain\SeasonTable;
use Domain\ValidationException;

final class RankingService
{
    /** @var \Closure(): \DateTimeImmutable */
    private readonly \Closure $clock;

    /**
     * @param (\Closure(): \DateTimeImmutable)|null $clock
     */
    public function __construct(
        private readonly PlayerRepository $players,
        private readonly MatchRepository $matches,
        private readonly SeasonRepository $seasons,
        private readonly TransactionRunner $transactions,
        private readonly RatingReplay $replay = new RatingReplay(),
        ?\Closure $clock = null,
    ) {
        $this->clock = $clock ?? static fn (): \DateTimeImmutable => new \DateTimeImmutable();
    }

    public function addPlayer(string $rawName): Player
    {
        $name = PlayerName::fromInput($rawName);

        return $this->transactions->transactional(function () use ($name): Player {
            $existing = $this->players->findByName($name);
            if ($existing !== null) {
                throw new ValidationException($existing->hidden
                    ? sprintf('Gracz „%s” już istnieje, ale jest ukryty. Przywróć go na jego stronie (lista ukrytych graczy jest w panelu admina).', $existing->name)
                    : sprintf('Gracz „%s” już istnieje.', $existing->name));
            }

            return $this->players->add($name, $this->now());
        });
    }

    public function recordMatch(int $winnerId, int $loserId): RatedMatch
    {
        if ($winnerId === $loserId) {
            throw new ValidationException('Zwycięzca i przegrany muszą być różnymi graczami.');
        }

        return $this->transactions->transactional(function () use ($winnerId, $loserId): RatedMatch {
            $winner = $this->players->get($winnerId) ?? throw new ValidationException('Wybierz zwycięzcę.');
            $loser = $this->players->get($loserId) ?? throw new ValidationException('Wybierz przegranego.');
            foreach ([$winner, $loser] as $player) {
                if ($player->hidden) {
                    throw new ValidationException(sprintf('Gracz „%s” jest ukryty. Przywróć go, aby zapisać mecz.', $player->name));
                }
            }

            $season = $this->seasons->active();
            $match = $this->matches->add($season->id, $winnerId, $loserId, $this->now());
            $lastRated = $this->table($season)->latestMatches(1)[0] ?? null;
            if ($lastRated === null || $lastRated->match->id !== $match->id) {
                throw new \LogicException('The recorded match is not the latest one in the season.');
            }

            return $lastRated;
        });
    }

    public function deleteMatch(int $matchId): void
    {
        $this->transactions->transactional(function () use ($matchId): void {
            $match = $this->matches->get($matchId);
            if ($match === null) {
                throw new ValidationException('Ten mecz już nie istnieje.');
            }
            if ($match->seasonId !== $this->seasons->active()->id) {
                throw new ValidationException('Można usuwać tylko mecze z bieżącego sezonu.');
            }
            $this->matches->delete($matchId);
        });
    }

    /**
     * Ukrywa gracza (znika z rankingu i formularzy, mecze zostają) albo go przywraca.
     */
    public function setPlayerHidden(int $playerId, bool $hidden): Player
    {
        return $this->transactions->transactional(function () use ($playerId, $hidden): Player {
            $player = $this->players->get($playerId) ?? throw new ValidationException('Nie ma takiego gracza.');
            if ($player->hidden !== $hidden) {
                $this->players->setHidden($playerId, $hidden, $this->now());
            }

            return new Player($player->id, $player->name, $hidden);
        });
    }

    /**
     * Kończy bieżący sezon (trafia do archiwum) i zaczyna nowy, w którym wszyscy
     * gracze startują od rankingu początkowego.
     */
    public function startNewSeason(string $rawName): Season
    {
        $name = trim((string) preg_replace('/\s+/u', ' ', $rawName));
        if (mb_strlen($name) > Season::MAX_NAME_LENGTH) {
            throw new ValidationException(sprintf('Nazwa sezonu może mieć maksymalnie %d znaków.', Season::MAX_NAME_LENGTH));
        }

        return $this->transactions->transactional(function () use ($name): Season {
            $now = $this->now();
            if ($name === '') {
                $name = sprintf('Sezon %d', count($this->seasons->all()) + 1);
            }
            $this->seasons->end($this->seasons->active()->id, $now);

            return $this->seasons->start($name, $now);
        });
    }

    /** @return list<Season> od najnowszego */
    public function seasons(): array
    {
        return $this->seasons->all();
    }

    /** Sezon o podanym id albo bieżący, gdy id nie podano. */
    public function season(?int $id): ?Season
    {
        return $id === null ? $this->seasons->active() : $this->seasons->get($id);
    }

    public function player(int $id): ?Player
    {
        return $this->players->get($id);
    }

    /** @return list<Player> wszyscy gracze, także ukryci */
    public function players(): array
    {
        return $this->players->all();
    }

    /**
     * Tabela sezonu. Pomija ukrytych graczy (chyba że $includeHidden),
     * a w archiwalnych sezonach także graczy bez meczów.
     */
    public function table(Season $season, bool $includeHidden = false): SeasonTable
    {
        $table = $this->replay->run(
            $this->players->all(),
            $this->matches->forSeason($season->id),
            $this->seasons->startRatings($season->id),
        );
        if (!$includeHidden) {
            $table = $table->withoutHiddenPlayers();
        }

        return $season->isActive() ? $table : $table->withoutInactivePlayers();
    }

    private function now(): \DateTimeImmutable
    {
        return ($this->clock)();
    }
}
