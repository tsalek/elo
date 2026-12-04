<?php
/**
 * Wejście na stronę hasłem dla znajomych.
 *
 * @var string $csrfToken
 * @var string $currentUrl
 */
?>
<div class="container page-container">
    <div class="card gate-card mx-auto">
        <div class="card-body">
            <h2 class="h5">Wymagane logowanie</h2>
            <p class="small text-body-secondary">
                Podaj hasło. Dostęp zostanie zapamiętany na tym urządzeniu przez rok.
            </p>
            <form method="post">
                <?= csrf_field($csrfToken) ?>
                <input type="hidden" name="action" value="login">
                <input type="hidden" name="return_to" value="<?= e($currentUrl) ?>">
                <label for="site-password" class="form-label">Hasło</label>
                <input id="site-password" type="password" name="password" class="form-control mb-3"
                       autocomplete="current-password" required autofocus>
                <button type="submit" class="btn btn-primary w-100">Wejdź</button>
            </form>
        </div>
    </div>
</div>
