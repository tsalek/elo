<?php

/**
 * Generuje zawartość pliku auth.json z hashem hasła admina.
 *
 * Użycie:  php bin/hash-password.php > auth.json
 *          (hasło jest wczytywane z klawiatury bez wyświetlania albo ze standardowego wejścia)
 */

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

$interactive = function_exists('posix_isatty') ? posix_isatty(STDIN) : true;

if ($interactive) {
    fwrite(STDERR, 'Hasło admina: ');
    shell_exec('stty -echo 2>/dev/null');
}
$password = rtrim((string) fgets(STDIN), "\r\n");
if ($interactive) {
    shell_exec('stty echo 2>/dev/null');
    fwrite(STDERR, PHP_EOL);
}

if (strlen($password) < 8) {
    fwrite(STDERR, "Hasło musi mieć co najmniej 8 znaków.\n");
    exit(1);
}

echo json_encode(['password_hash' => password_hash($password, PASSWORD_DEFAULT)], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES), PHP_EOL;
