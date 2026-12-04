<?php

declare(strict_types=1);

/**
 * Funkcje pomocnicze dla szablonów w templates/.
 */

/** Escapuje wartość do tekstu i atrybutów HTML. */
function e(string|int|float|null $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML5, 'UTF-8');
}

/** JSON bezpieczny do osadzenia w <script type="application/json">. */
function json_for_html(mixed $data): string
{
    return json_encode(
        $data,
        JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR,
    );
}

/**
 * Link względny z parametrami zapytania, np. url(['player' => 3]) => "?player=3".
 *
 * @param array<string, scalar|null> $params
 */
function url(array $params = []): string
{
    $query = http_build_query(array_filter($params, static fn (mixed $v): bool => $v !== null));

    return $query === '' ? './' : '?' . $query;
}

/** Ścieżka do pliku w public_html z wersją do odświeżania cache przeglądarki. */
function asset(string $path): string
{
    $mtime = @filemtime(APP_ROOT . '/public_html/' . $path);

    return $mtime === false ? $path : $path . '?v=' . $mtime;
}

function csrf_field(string $token): string
{
    return '<input type="hidden" name="_csrf" value="' . e($token) . '">';
}

/** „+14” albo „−14” (ze znakiem minus, nie dywizem). */
function format_delta(int $delta): string
{
    return ($delta < 0 ? '−' : '+') . abs($delta);
}

function format_datetime(DateTimeImmutable $date): string
{
    return $date->format('d.m.Y H:i');
}

function format_date(DateTimeImmutable $date): string
{
    return $date->format('d.m.Y');
}

function format_percent(float $value): string
{
    return number_format($value, 1, ',', '') . '%';
}
