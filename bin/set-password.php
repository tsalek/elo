<?php

/**
 * Ustawia hasło w auth.json; pozostałe hasła w pliku zostają bez zmian.
 *
 * Użycie:  php bin/set-password.php viewer   hasło dla znajomych (wejście na stronę)
 *          php bin/set-password.php admin    hasło admina
 *          php bin/set-password.php viewer /ścieżka/do/auth.json
 *
 * Hasło jest wczytywane z klawiatury (bez wyświetlania) i wpisywane dwa razy.
 */

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

const PASSWORD_KEYS = ['admin' => 'password_hash', 'viewer' => 'viewer_password_hash'];
const MIN_LENGTH = 8;

function fail(string $message): never
{
    fwrite(STDERR, $message . PHP_EOL);
    exit(1);
}

function readPassword(string $prompt, bool $interactive): string
{
    if ($interactive) {
        fwrite(STDERR, $prompt);
        shell_exec('stty -echo 2>/dev/null');
    }
    $line = fgets(STDIN);
    if ($interactive) {
        shell_exec('stty echo 2>/dev/null');
        fwrite(STDERR, PHP_EOL);
    }

    return rtrim((string) $line, "\r\n");
}

$role = $argv[1] ?? '';
if (!array_key_exists($role, PASSWORD_KEYS)) {
    fail('Użycie: php bin/set-password.php admin|viewer [plik auth.json]');
}
$file = $argv[2] ?? dirname(__DIR__) . '/auth.json';

$data = [];
if (is_file($file)) {
    try {
        $data = json_decode((string) file_get_contents($file), true, 512, JSON_THROW_ON_ERROR);
    } catch (JsonException $e) {
        fail(sprintf('Plik %s nie jest poprawnym JSON-em (%s). Popraw go albo usuń i uruchom skrypt ponownie.', $file, $e->getMessage()));
    }
    // Stary format: [{"password": "..."}].
    if (is_array($data) && array_is_list($data)) {
        $data = $data[0] ?? [];
    }
    if (!is_array($data)) {
        fail(sprintf('Plik %s ma nieoczekiwaną zawartość.', $file));
    }
}

$interactive = stream_isatty(STDIN);
$password = readPassword($role === 'admin' ? 'Nowe hasło admina: ' : 'Nowe hasło dla znajomych: ', $interactive);
if (strlen($password) < MIN_LENGTH) {
    fail(sprintf('Hasło musi mieć co najmniej %d znaków.', MIN_LENGTH));
}
if (readPassword('Powtórz hasło: ', $interactive) !== $password) {
    fail('Hasła się różnią, nic nie zmieniono.');
}

$data[PASSWORD_KEYS[$role]] = password_hash($password, PASSWORD_DEFAULT);
if ($role === 'admin') {
    unset($data['password']); // stare hasło zapisane jawnym tekstem
}

// Zapis do pliku tymczasowego i podmiana: przerwany zapis nie zostawi uszkodzonego auth.json.
$json = json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR) . PHP_EOL;
$temporary = $file . '.tmp';
if (file_put_contents($temporary, $json) === false) {
    fail(sprintf('Nie można zapisać %s.', $temporary));
}
if (is_file($file)) {
    $permissions = fileperms($file);
    if ($permissions !== false) {
        chmod($temporary, $permissions & 0777);
    }
}
if (!rename($temporary, $file)) {
    @unlink($temporary);
    fail(sprintf('Nie można podmienić %s.', $file));
}

fwrite(STDERR, sprintf(
    "Zapisano %s w %s.%s\n",
    $role === 'admin' ? 'hasło admina' : 'hasło dla znajomych',
    $file,
    $role === 'viewer' ? ' Wcześniej zapamiętane logowania znajomych przestały działać.' : '',
));
