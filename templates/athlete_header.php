<?php
/* Zmienne: $pageTitle, $headerTexts, $licenseYear, $athlete (może być null), $csrfToken. */
?>
<!doctype html>
<html lang="pl">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#1b1918">
    <meta name="robots" content="noindex, nofollow">
    <title><?= h($pageTitle) ?></title>
    <link rel="stylesheet" href="assets/style.css?v=<?= (int) filemtime(__DIR__ . '/../assets/style.css') ?>">
</head>
<body>
<header class="site-header">
    <div class="header-inner">
        <a class="brand" href="applications.php" aria-label="<?= h($headerTexts['brand_aria_label']) ?>">
            <span class="brand-mark" aria-hidden="true"><?= h($headerTexts['brand_mark']) ?></span>
            <span class="brand-copy"><strong><?= h($headerTexts['brand_title']) ?></strong><span><?= h($headerTexts['brand_subtitle']) ?></span></span>
        </a>
        <?php if ($athlete !== null): ?>
            <form method="post" action="applications.php" class="admin-logout">
                <input type="hidden" name="csrf_token" value="<?= h($csrfToken) ?>">
                <span class="header-label"><?= h(athleteName($athlete)) ?></span>
                <button class="button button-secondary" type="submit" name="action" value="logout">Wyloguj</button>
            </form>
        <?php else: ?>
            <span class="header-label"><?= h($headerTexts['header_label']) ?> · <?= h((string) $licenseYear) ?></span>
        <?php endif; ?>
    </div>
</header>
<?php if ($athlete !== null): ?>
    <?php $sessionHours = (int) $loginSettings['login_session_hours']; ?>
    <div class="session-bar" role="status">
        <div class="session-bar-inner">
            <span>Zalogowany jako <strong><?= h(athleteName($athlete)) ?></strong> (<?= h((string) $athlete['email']) ?>).</span>
            <span>Sesja wygasa po <?= (int) $sessionHours ?> godz. bezczynności (najwcześniej o <?= h(date('H:i', time() + $sessionHours * 3600)) ?>) — zapisz wersję roboczą, zanim odejdziesz od formularza.</span>
        </div>
    </div>
<?php else: ?>
    <div class="session-bar" role="note">
        <div class="session-bar-inner">
            <span>Logowanie bez hasła: wyślemy na Twój e-mail jednorazowy link ważny <?= h(formatMinutes((int) $loginSettings['login_link_ttl_minutes'])) ?>. Po wejściu zostaniesz zalogowany(-a) na <?= (int) $loginSettings['login_session_hours'] ?> godz. bezczynności.</span>
        </div>
    </div>
<?php endif; ?>
