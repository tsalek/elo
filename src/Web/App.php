<?php

declare(strict_types=1);

namespace Web;

use Application\RankingService;
use Domain\Names;
use Domain\Season;
use Domain\ValidationException;
use Infrastructure\Auth;
use Infrastructure\Database;
use Infrastructure\LegacyJsonImporter;
use Infrastructure\LoginResult;
use Infrastructure\LoginThrottle;
use Infrastructure\Session;
use Infrastructure\Settings;
use Infrastructure\SqliteMatchRepository;
use Infrastructure\SqlitePlayerRepository;
use Infrastructure\SqliteSeasonRepository;

/**
 * Obsługa żądań HTTP (front controller wywoływany z public_html/index.php).
 */
final class App
{
    private const TITLE = 'Ranking Bilardowy (Elo)';

    private const LATEST_MATCHES = 20;

    /** Tylu najlepszych graczy jest zaznaczonych na wykresie po wczytaniu strony. */
    private const CHART_DEFAULT_SELECTION = 3;

    private const CONTENT_SECURITY_POLICY = "default-src 'self'; "
        . "script-src 'self' https://cdn.jsdelivr.net; "
        . "style-src 'self' https://cdn.jsdelivr.net; "
        . "img-src 'self' data:; "
        . "object-src 'none'; base-uri 'none'; form-action 'self'; frame-ancestors 'none'";

    public function __construct(
        private readonly RankingService $ranking,
        private readonly Auth $auth,
        private readonly Session $session,
        private readonly View $view,
    ) {
    }

    /** Punkt wejścia: składa zależności i obsługuje bieżące żądanie. */
    public static function main(): void
    {
        $debug = getenv('APP_DEBUG') === '1';
        ini_set('display_errors', $debug ? '1' : '0');

        try {
            self::create(APP_ROOT)->run();
        } catch (\Throwable $e) {
            error_log('elo: ' . $e);
            if ($debug) {
                throw $e;
            }
            if (!headers_sent()) {
                // Statyczna strona błędu ma własny, osadzony styl.
                header_remove('Content-Security-Policy');
                http_response_code(500);
                header('Content-Type: text/html; charset=UTF-8');
            }
            readfile(APP_ROOT . '/public_html/errors/500.html');
        }
    }

    public static function create(string $root): self
    {
        $database = self::openDatabase($root);
        $players = new SqlitePlayerRepository($database->pdo);
        $matches = new SqliteMatchRepository($database->pdo);
        $seasons = new SqliteSeasonRepository($database->pdo);

        $secure = self::isHttps();
        $setCookie = static function (string $name, string $value, int $expiresAt) use ($secure): void {
            setcookie($name, $value, [
                'expires' => $expiresAt,
                'path' => '/',
                'secure' => $secure,
                'httponly' => true,
                'samesite' => 'Lax',
            ]);
        };

        return new self(
            new RankingService($players, $matches, $seasons, $database),
            new Auth($root . '/auth.json', new LoginThrottle($database->pdo), new Settings($database->pdo), $setCookie),
            Session::start($secure),
            new View($root . '/templates'),
        );
    }

    /**
     * Otwiera bazę i w razie potrzeby aktualizuje schemat. Nowa baza dostaje dane
     * ze starych plików JSON w public_html/ (jeśli są) albo pusty pierwszy sezon.
     */
    public static function openDatabase(string $root): Database
    {
        $database = Database::open($root . '/data/elo.sqlite');
        $players = new SqlitePlayerRepository($database->pdo);
        $matches = new SqliteMatchRepository($database->pdo);
        $seasons = new SqliteSeasonRepository($database->pdo);

        $database->migrate(static function () use ($root, $players, $matches, $seasons): void {
            $now = new \DateTimeImmutable();
            $importer = new LegacyJsonImporter($players, $matches, $seasons);
            $imported = $importer->import($root . '/public_html/players.json', $root . '/public_html/matches.json', $now);
            if (!$imported) {
                $seasons->start(LegacyJsonImporter::SEASON_NAME, $now);
            }
        });

        return $database;
    }

    public function run(): void
    {
        header('Content-Security-Policy: ' . self::CONTENT_SECURITY_POLICY);
        header('X-Content-Type-Options: nosniff');
        header('X-Frame-Options: DENY');
        header('Referrer-Policy: same-origin');

        $isPost = ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST';
        if (!$this->auth->hasAccess()) {
            // Bez hasła dla znajomych działa tylko logowanie.
            if ($isPost && self::postString('action') === 'login') {
                $this->handlePost();
            } else {
                $this->showGate();
            }

            return;
        }

        if ($isPost) {
            $this->handlePost();
        } elseif (isset($_GET['export'])) {
            $this->exportCsv();
        } elseif (isset($_GET['player'])) {
            $this->showPlayer();
        } else {
            $this->showHome();
        }
    }

    private function handlePost(): void
    {
        $action = self::postString('action');
        // Po logowaniu wracamy na stronę, z której przyszedł formularz (np. link do gracza).
        $redirectTo = $action === 'login' ? (self::safeReturnTo(self::postString('return_to')) ?? './') : './';

        if (!$this->session->isValidCsrfToken($_POST['_csrf'] ?? null)) {
            $this->session->flash('danger', 'Formularz wygasł. Odśwież stronę i spróbuj ponownie.');
            $this->redirect($redirectTo);

            return;
        }

        try {
            switch ($action) {
                case 'login':
                    $this->login();
                    break;
                case 'logout':
                    $this->auth->logout();
                    $this->session->flash('info', 'Wylogowano.');
                    break;
                case 'add_player':
                case 'record_match':
                case 'delete_match':
                case 'new_season':
                case 'hide_player':
                case 'show_player':
                    $redirectTo = $this->adminAction($action) ?? $redirectTo;
                    break;
                default:
                    $this->session->flash('danger', 'Nieznana akcja.');
            }
        } catch (ValidationException $e) {
            $this->session->flash('danger', $e->getMessage());
        }

        $this->redirect($redirectTo);
    }

    private function login(): void
    {
        $hadAccess = $this->auth->hasAccess();
        $result = $this->auth->login(self::postString('password'), (string) ($_SERVER['REMOTE_ADDR'] ?? 'unknown'));

        match ($result) {
            LoginResult::Success => $this->session->flash('success', 'Zalogowano jako admin.'),
            LoginResult::SuccessWithPlainTextPassword => $this->session->flash(
                'warning',
                'Zalogowano jako admin. Hasło w auth.json jest zapisane jawnym tekstem: zamień je na hash (php bin/set-password.php admin, instrukcja w README).',
            ),
            LoginResult::ViewerSuccess => $hadAccess
                ? $this->session->flash('info', 'To hasło daje dostęp do strony, ale nie uprawnienia admina.')
                : null,
            LoginResult::InvalidPassword => $this->session->flash('danger', 'Nieprawidłowe hasło.'),
            LoginResult::TooManyAttempts => $this->session->flash(
                'danger',
                sprintf('Za dużo nieudanych prób logowania. Spróbuj ponownie za %d minut.', intdiv(LoginThrottle::WINDOW_SECONDS, 60)),
            ),
            LoginResult::NotConfigured => $this->session->flash('danger', 'Logowanie jest niedostępne: na serwerze brakuje poprawnego pliku auth.json.'),
        };
    }

    /** @return string|null adres, na który wrócić po akcji (domyślnie strona główna) */
    private function adminAction(string $action): ?string
    {
        if (!$this->auth->isLoggedIn()) {
            $this->session->flash('danger', 'Ta akcja wymaga zalogowania.');

            return null;
        }

        switch ($action) {
            case 'add_player':
                $player = $this->ranking->addPlayer(self::postString('name'));
                $this->session->flash('success', sprintf('Dodano gracza „%s”.', $player->name));
                break;

            case 'record_match':
                $rated = $this->ranking->recordMatch(
                    self::postId('winner') ?? throw new ValidationException('Wybierz zwycięzcę.'),
                    self::postId('loser') ?? throw new ValidationException('Wybierz przegranego.'),
                );
                $this->session->flash('success', sprintf(
                    'Zapisano mecz: %s pokonał %s (%s pkt).',
                    $this->ranking->player($rated->match->winnerId)?->name,
                    $this->ranking->player($rated->match->loserId)?->name,
                    format_delta($rated->delta),
                ));
                break;

            case 'delete_match':
                $this->ranking->deleteMatch(self::postId('match_id') ?? throw new ValidationException('Nie wskazano meczu.'));
                $this->session->flash('success', 'Usunięto mecz. Rankingi zostały przeliczone.');
                break;

            case 'new_season':
                $season = $this->ranking->startNewSeason(self::postString('season_name'));
                $this->session->flash('success', sprintf('Rozpoczęto sezon „%s”. Poprzedni sezon jest w archiwum.', $season->name));
                break;

            case 'hide_player':
            case 'show_player':
                $player = $this->ranking->setPlayerHidden(
                    self::postId('player_id') ?? throw new ValidationException('Nie wskazano gracza.'),
                    $action === 'hide_player',
                );
                $this->session->flash('success', $player->hidden
                    ? sprintf('Ukryto gracza „%s”. Jego mecze zostają w historii.', $player->name)
                    : sprintf('Przywrócono gracza „%s”.', $player->name));

                return url(['player' => $player->id]);
        }

        return null;
    }

    private function showGate(): void
    {
        header('X-Robots-Tag: noindex, nofollow');
        // Przed zalogowaniem strona nie zdradza, czego dotyczy.
        $this->render('gate', 'Logowanie', gate: true);
    }

    private function showHome(): void
    {
        $season = $this->requestedSeason();
        if ($season === null) {
            $this->notFound();

            return;
        }

        $table = $this->ranking->table($season);
        $players = $this->ranking->players();
        $topPlayers = array_map(
            static fn ($standing): int => $standing->player->id,
            array_slice($table->standings, 0, self::CHART_DEFAULT_SELECTION),
        );

        $this->render('home', self::TITLE, [
            'season' => $season,
            'seasons' => $this->ranking->seasons(),
            'table' => $table,
            'latestMatches' => $table->latestMatches(self::LATEST_MATCHES),
            'playersAlphabetical' => Names::sortPlayers(array_values(array_filter($players, static fn ($p): bool => !$p->hidden))),
            'hiddenPlayers' => Names::sortPlayers(array_values(array_filter($players, static fn ($p): bool => $p->hidden))),
            'chart' => $table->matches === [] ? null : ChartData::forSeason($table, $topPlayers),
        ]);
    }

    private function showPlayer(): void
    {
        $player = $this->ranking->player(self::queryId('player') ?? 0);
        $season = $this->requestedSeason();
        if ($player === null || $season === null) {
            $this->notFound();

            return;
        }

        // Strona ukrytego gracza też działa (stąd admin może go przywrócić).
        $table = $this->ranking->table($season, includeHidden: true);
        $this->render('player', $player->name . ' · ' . self::TITLE, [
            'player' => $player,
            'season' => $season,
            'seasons' => $this->ranking->seasons(),
            'table' => $table,
            'standing' => $table->standingOf($player->id),
            'headToHead' => $table->headToHead($player->id),
            'matches' => $table->matchesOf($player->id),
            'chart' => ChartData::forPlayer($table, $player->id),
        ]);
    }

    private function exportCsv(): void
    {
        if (!$this->auth->isLoggedIn()) {
            $this->session->flash('danger', 'Zaloguj się, aby wyeksportować ranking.');
            $this->redirect('./');

            return;
        }
        $season = $this->requestedSeason();
        if ($season === null) {
            $this->notFound();

            return;
        }

        header('Content-Type: text/csv; charset=UTF-8');
        header(sprintf('Content-Disposition: attachment; filename="ranking-sezon-%d.csv"', $season->id));
        $out = fopen('php://output', 'w');
        if ($out === false) {
            throw new \RuntimeException('Cannot open output stream.');
        }
        fputcsv($out, ['Imie', 'Ranking'], ',', '"', '');
        foreach ($this->ranking->table($season)->standings as $standing) {
            fputcsv($out, [self::csvCell($standing->player->name), $standing->rating], ',', '"', '');
        }
        fclose($out);
    }

    /**
     * Arkusze traktują komórki zaczynające się od =, +, -, @ jako formuły;
     * apostrof na początku wymusza zwykły tekst.
     */
    private static function csvCell(string $value): string
    {
        return preg_match('/^[=+\-@\t\r]/', $value) === 1 ? "'" . $value : $value;
    }

    /** Sezon z parametru ?season= albo bieżący; null, gdy podano nieistniejący. */
    private function requestedSeason(): ?Season
    {
        if (!isset($_GET['season'])) {
            return $this->ranking->season(null);
        }

        return $this->ranking->season(self::queryId('season') ?? 0);
    }

    private function notFound(): void
    {
        http_response_code(404);
        $this->render('not_found', 'Nie znaleziono · ' . self::TITLE);
    }

    /** @param array<string, mixed> $vars */
    private function render(string $template, string $title, array $vars = [], bool $gate = false): void
    {
        $query = (string) ($_SERVER['QUERY_STRING'] ?? '');
        $common = [
            'isAdmin' => $this->auth->isLoggedIn(),
            'csrfToken' => $this->session->csrfToken(),
            'currentUrl' => self::safeReturnTo($query === '' ? './' : '?' . $query) ?? './',
        ];
        $content = $this->view->render($template, $vars + $common);

        header('Content-Type: text/html; charset=UTF-8');
        echo $this->view->render('layout', $common + [
            'title' => $title,
            'content' => $content,
            'isGate' => $gate,
            'flashes' => $this->session->takeFlashes(),
            'theme' => ($_COOKIE['theme'] ?? null) === 'light' ? 'light' : 'dark',
        ]);
    }

    private function redirect(string $location): void
    {
        header('Location: ' . $location, true, 303);
    }

    /**
     * Adres powrotu po logowaniu: tylko względny link do tej aplikacji („./” albo „?player=3”),
     * żeby formularza nie dało się użyć do przekierowania na obcą stronę.
     */
    private static function safeReturnTo(string $value): ?string
    {
        return $value === './' || preg_match('/^\?[A-Za-z0-9_=&%.+\-]{0,200}$/', $value) === 1 ? $value : null;
    }

    private static function postString(string $key): string
    {
        $value = $_POST[$key] ?? '';

        return is_string($value) ? $value : '';
    }

    private static function postId(string $key): ?int
    {
        return self::toId($_POST[$key] ?? null);
    }

    private static function queryId(string $key): ?int
    {
        return self::toId($_GET[$key] ?? null);
    }

    private static function toId(mixed $value): ?int
    {
        $id = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);

        return is_int($id) ? $id : null;
    }

    private static function isHttps(): bool
    {
        return (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
            || strtolower((string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https';
    }
}
