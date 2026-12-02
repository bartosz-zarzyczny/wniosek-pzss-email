<?php
declare(strict_types=1);

require_once __DIR__ . '/lib/athlete_bootstrap.php';

$errors = [];
$notice = '';
$linkSent = false;
$confirmToken = '';
$tokenProblem = false;

if ($dbError !== '') {
    $errors[] = $dbError;
}

if ($pdo !== null && $athlete !== null) {
    header('Location: applications.php', true, 302);
    exit;
}

if ($pdo !== null) {
    $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
    $ip = (string) ($_SERVER['REMOTE_ADDR'] ?? 'unknown');

    if ($method === 'GET' && isset($_GET['token'])) {
        // Strona pośrednia: sam link z e-maila niczego nie zużywa (skanery poczty tylko otwierają adres).
        $candidate = is_string($_GET['token']) ? $_GET['token'] : '';
        if (AthleteAuth::tokenIsValid($pdo, $candidate)) {
            $confirmToken = $candidate;
        } else {
            $tokenProblem = true;
            $errors[] = 'Link logujący jest nieprawidłowy, wygasł lub został już użyty. Poproś o nowy link.';
        }
    } elseif ($method === 'POST') {
        $action = is_string($_POST['action'] ?? null) ? $_POST['action'] : '';
        if ($action === 'confirm_login') {
            $found = AthleteAuth::consumeToken($pdo, is_string($_POST['token'] ?? null) ? $_POST['token'] : '');
            if ($found === null) {
                $errors[] = 'Link logujący jest nieprawidłowy, wygasł lub został już użyty. Poproś o nowy link.';
            } else {
                AthleteSession::login((int) $found['id']);
                header('Location: applications.php', true, 303);
                exit;
            }
        } elseif ($action === 'request_link') {
            if (!AthleteSession::verifyCsrf($_POST['csrf_token'] ?? null)) {
                $errors[] = 'Sesja wygasła. Odśwież stronę i spróbuj ponownie.';
            } elseif (!empty($_POST['website'])) {
                $errors[] = 'Nie udało się przyjąć formularza.';
            } else {
                $email = is_string($_POST['email'] ?? null) ? trim($_POST['email']) : '';
                if ($email === '' || strlen($email) > 190 || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
                    $errors[] = 'Podaj poprawny adres e-mail.';
                } elseif (AthleteAuth::registerRequestAndCheckLimit($pdo, $ip, $email, $loginSettings['login_links_per_hour'])) {
                    $errors[] = 'Zbyt wiele próśb o link. Spróbuj ponownie za godzinę albo skorzystaj z już wysłanego linku.';
                } else {
                    $linkSent = true;
                    $found = AthleteAuth::findActiveByEmail($pdo, $email);
                    if ($found !== null) {
                        try {
                            $ttl = $loginSettings['login_link_ttl_minutes'];
                            $token = AthleteAuth::issueToken($pdo, (int) $found['id'], $ttl);
                            $link = AdminSettings::baseUrl($settings) . '/login.php?token=' . $token;
                            $body = "Dzień dobry,\r\n\r\n" .
                                "aby zalogować się do wniosków licencyjnych, otwórz poniższy link:\r\n\r\n" .
                                $link . "\r\n\r\n" .
                                'Link jest jednorazowy i ważny przez ' . formatMinutes($ttl) . ". " .
                                "Jeśli to nie Ty o niego prosiłeś(-aś), zignoruj tę wiadomość.\r\n";
                            if (!ApplicationMailer::sendText(
                                (string) $found['email'],
                                'Logowanie do wniosku licencyjnego',
                                $body,
                                ApplicationMailer::senderEmail($settings)
                            )) {
                                error_log('Nie udało się wysłać linku logującego przez PHP mail().');
                            }
                        } catch (Throwable $exception) {
                            error_log('Link logujący: ' . $exception->getMessage());
                        }
                    }
                }
            }
        }
    }
}

$pageTitle = 'Logowanie — wniosek licencyjny';
require __DIR__ . '/templates/athlete_header.php';
?>
<main class="page-shell admin-shell">
    <?php if ($errors !== []): ?>
        <div class="alert alert-error" role="alert"><?php foreach ($errors as $error): ?><div><?= h($error) ?></div><?php endforeach; ?></div>
    <?php endif; ?>

    <?php if ($confirmToken !== ''): ?>
        <section class="admin-card">
            <h1>Potwierdź logowanie</h1>
            <p>Kliknij przycisk, aby wejść do swoich wniosków.</p>
            <form method="post" action="login.php" class="admin-form">
                <input type="hidden" name="action" value="confirm_login">
                <input type="hidden" name="token" value="<?= h($confirmToken) ?>">
                <button class="button button-primary" type="submit">Zaloguj się</button>
            </form>
        </section>
    <?php elseif ($linkSent): ?>
        <section class="admin-card">
            <h1>Sprawdź skrzynkę</h1>
            <p>Jeśli podany adres e-mail znajduje się na liście zawodników, wysłaliśmy na niego link do logowania (ważny <?= h(formatMinutes($loginSettings['login_link_ttl_minutes'])) ?>). Sprawdź także folder spam.</p>
        </section>
    <?php elseif ($pdo !== null): ?>
        <section class="admin-card">
            <h1>Logowanie</h1>
            <p><?= $tokenProblem ? 'Wpisz adres e-mail, aby otrzymać nowy link.' : 'Podaj adres e-mail zapisany na liście zawodników — wyślemy na niego jednorazowy link do logowania.' ?></p>
            <form method="post" action="login.php" class="admin-form">
                <input type="hidden" name="csrf_token" value="<?= h($csrfToken) ?>">
                <input type="hidden" name="action" value="request_link">
                <div class="honeypot" aria-hidden="true">
                    <label for="website">Nie wypełniaj tego pola</label>
                    <input id="website" name="website" tabindex="-1" autocomplete="off">
                </div>
                <label class="field"><span>Adres e-mail</span>
                    <input type="email" name="email" required maxlength="190" autocomplete="email" autofocus>
                </label>
                <button class="button button-primary" type="submit">Wyślij link logujący</button>
            </form>
        </section>
    <?php endif; ?>
</main>
<?php require __DIR__ . '/templates/footer.php'; ?>
</body>
</html>
