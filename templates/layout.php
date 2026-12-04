<?php
/**
 * @var string $title
 * @var string $content
 * @var string $theme
 * @var bool $isAdmin
 * @var bool $isGate strona z hasłem dla znajomych: bez nazwy, ikony i nagłówka
 * @var string $csrfToken
 * @var string $currentUrl
 * @var list<array{type: string, message: string}> $flashes
 */
?>
<!DOCTYPE html>
<html lang="pl" data-bs-theme="<?= e($theme) ?>">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title><?= e($title) ?></title>
    <link rel="stylesheet"
          href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css"
          integrity="sha384-QWTKZyjpPEjISv5WaRU9OFeRpok6YctnYmDr5pNlyT2bRjXh0JMhjY6hW+ALEwIH"
          crossorigin="anonymous">
    <link rel="stylesheet" href="<?= e(asset('assets/style.css')) ?>">
    <?php if (!$isGate): ?>
        <link rel="icon" type="image/png" href="assets/images/favicon.png">
        <script defer
                src="https://cdn.jsdelivr.net/npm/chart.js@4.6.2/dist/chart.umd.min.js"
                integrity="sha384-wFIO1nJgUOP2XDesMi2Xqyej8+jLnzOfBrJbdvz7Pp+UI88xOiL08fKFupi2KqR0"
                crossorigin="anonymous"></script>
    <?php endif; ?>
    <script defer src="<?= e(asset('assets/app.js')) ?>"></script>
</head>
<body>
<header class="container page-container pt-4">
    <div class="d-flex flex-wrap align-items-center gap-2 mb-3">
        <?php if (!$isGate): ?>
            <h1 class="h2 mb-0 me-auto"><a href="./" class="link-body-emphasis text-decoration-none">Ranking Bilardowy (Elo)</a></h1>

            <?php if ($isAdmin): ?>
                <form method="post" class="m-0">
                    <?= csrf_field($csrfToken) ?>
                    <input type="hidden" name="action" value="logout">
                    <button type="submit" class="btn btn-secondary">Wyloguj</button>
                </form>
            <?php else: ?>
                <form method="post" class="d-flex gap-2 m-0">
                    <?= csrf_field($csrfToken) ?>
                    <input type="hidden" name="action" value="login">
                    <input type="hidden" name="return_to" value="<?= e($currentUrl) ?>">
                    <label for="admin-password" class="visually-hidden">Hasło admina</label>
                    <input id="admin-password" type="password" name="password" class="form-control"
                           placeholder="Hasło admina" autocomplete="current-password" required>
                    <button type="submit" class="btn btn-primary">Zaloguj</button>
                </form>
            <?php endif; ?>
        <?php endif; ?>

        <button type="button" class="btn btn-outline-secondary js-theme-toggle<?= $isGate ? ' ms-auto' : '' ?>"
                aria-label="Przełącz jasny / ciemny motyw" title="Przełącz jasny / ciemny motyw">🌙/☀️</button>
    </div>

    <?php foreach ($flashes as $flash): ?>
        <div class="alert alert-<?= e($flash['type']) ?>" role="<?= $flash['type'] === 'danger' ? 'alert' : 'status' ?>">
            <?= e($flash['message']) ?>
        </div>
    <?php endforeach; ?>
</header>

<main>
    <?= $content ?>
</main>
</body>
</html>
