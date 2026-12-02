<?php
declare(strict_types=1);

$secureCookie = isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
session_set_cookie_params([
    'httponly' => true,
    'secure' => $secureCookie,
    'samesite' => 'Lax',
]);
session_start();
cleanupTemporaryPdfs();

require_once __DIR__ . '/lib/helpers.php';
require_once __DIR__ . '/lib/ApplicationForm.php';
require_once __DIR__ . '/lib/ApplicationMailer.php';
require_once __DIR__ . '/lib/AdminSettings.php';

function readSettings(): array
{
    $path = __DIR__ . '/settings.json';
    $contents = file_get_contents($path);
    if ($contents === false) {
        throw new RuntimeException('Nie można odczytać settings.json.');
    }
    if (strncmp($contents, "\xEF\xBB\xBF", 3) === 0) {
        $contents = substr($contents, 3);
    }
    $settings = json_decode($contents, true);
    if (!is_array($settings) || json_last_error() !== JSON_ERROR_NONE) {
        throw new RuntimeException('Plik settings.json nie zawiera poprawnej konfiguracji JSON.');
    }
    return $settings;
}

function reserveMailAttempt(int $limitSeconds, string &$error): bool
{
    $ip = (string) ($_SERVER['REMOTE_ADDR'] ?? 'unknown');
    $path = rtrim(sys_get_temp_dir(), DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR .
        'zsd-license-' . hash('sha256', $ip) . '.lock';
    $handle = fopen($path, 'c+');
    if ($handle === false) {
        $error = 'Nie można zweryfikować limitu wysyłek. Spróbuj ponownie później.';
        return false;
    }

    if (!flock($handle, LOCK_EX)) {
        fclose($handle);
        $error = 'Nie można zweryfikować limitu wysyłek. Spróbuj ponownie później.';
        return false;
    }

    rewind($handle);
    $lastAttempt = (int) stream_get_contents($handle);
    $remaining = $limitSeconds - (time() - $lastAttempt);
    if ($lastAttempt > 0 && $remaining > 0) {
        flock($handle, LOCK_UN);
        fclose($handle);
        $error = 'Ze względów bezpieczeństwa kolejną wiadomość można wysłać za ' . $remaining . ' s.';
        return false;
    }

    rewind($handle);
    $timestamp = (string) time();
    if (!ftruncate($handle, 0) || fwrite($handle, $timestamp) !== strlen($timestamp) || !fflush($handle)) {
        flock($handle, LOCK_UN);
        fclose($handle);
        $error = 'Nie można zapisać limitu wysyłek. Spróbuj ponownie później.';
        return false;
    }
    flock($handle, LOCK_UN);
    fclose($handle);
    return true;
}

function cleanupTemporaryPdfs(): void
{
    $now = time();
    $activePath = (string) ($_SESSION['download_path'] ?? '');
    $expires = (int) ($_SESSION['download_expires'] ?? 0);
    if ($activePath !== '' && $expires > 0 && $expires <= $now && is_file($activePath)) {
        if (!unlink($activePath)) {
            error_log('Nie można usunąć wygasłego tymczasowego PDF wniosku.');
        }
        unset($_SESSION['download_path'], $_SESSION['download_token'], $_SESSION['download_expires'], $_SESSION['download_year']);
    }

    $files = glob(rtrim(sys_get_temp_dir(), DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . 'zsdlic-pdf-*');
    if ($files !== false) {
        foreach ($files as $file) {
            $modifiedAt = is_file($file) ? filemtime($file) : false;
            if ($modifiedAt !== false && $modifiedAt < $now - 1800 && !unlink($file)) {
                error_log('Nie można usunąć starego tymczasowego PDF wniosku.');
            }
        }
    }

    $lockFiles = glob(rtrim(sys_get_temp_dir(), DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . 'zsd-license-*.lock');
    if ($lockFiles !== false) {
        foreach ($lockFiles as $file) {
            $modifiedAt = is_file($file) ? filemtime($file) : false;
            if ($modifiedAt !== false && $modifiedAt < $now - 86400 && !unlink($file)) {
                error_log('Nie można usunąć starego pliku limitu wysyłek.');
            }
        }
    }
}

function normalizeCaptcha(string $value): string
{
    $value = strtr(mb_strtolower(trim($value), 'UTF-8'), [
        'ą' => 'a', 'ć' => 'c', 'ę' => 'e', 'ł' => 'l', 'ń' => 'n',
        'ó' => 'o', 'ś' => 's', 'ź' => 'z', 'ż' => 'z',
    ]);
    return $value;
}

$errors = [];
$settings = [];
$settingsError = '';
try {
    $settings = readSettings();
} catch (RuntimeException $exception) {
    $settingsError = $exception->getMessage();
}

if (AdminSettings::loginSettings($settings)['login_mode'] === 'login') {
    header('Location: login.php', true, 302);
    exit;
}

$configuredYear = $settings['license_year'] ?? 2027;
$licenseYear = filter_var($configuredYear, FILTER_VALIDATE_INT);
if ($licenseYear === false || $licenseYear < 2020 || $licenseYear > 2099) {
    $settingsError = 'Pole license_year w settings.json musi zawierać rok z zakresu 2020–2099.';
    $licenseYear = 2027;
}
$headerTexts = AdminSettings::headerTexts($settings);

$form = ApplicationForm::emptyForm();
$competitions = ApplicationForm::emptyCompetitions();
$categoryLabels = ApplicationForm::CATEGORY_LABELS;
$calendarLabels = ApplicationForm::CALENDAR_LABELS;
$selectedDisciplines = [];
$declarationChecked = false;
$privacyChecked = false;
$isPost = ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST';

$captchaQuestions = [
    ['Broń krótka w dynamice o kalibrze 9x19', 'pistolet'],
    ['Lubi dalszy dystans', 'karabin'],
    ['Wystrzeli dużo małych kulek', 'strzelba'],
    ['Ile nabojów mieści się w pełnym magazynku 5-strzałowego rewolweru? Podaj cyfrę', '5'],
    ['Strzał obok celu to…', 'miss'],
    ['Chronią uszy na strzelnicy', 'suchawki'],
    ['Chronią oczy na strzelnicy', 'okulary'],
    ['Papierowy cel, do którego się strzela', 'tarcza'],
];

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

if ($isPost) {
    if (!isset($_POST['csrf_token']) || !is_string($_POST['csrf_token']) ||
        !hash_equals((string) $_SESSION['csrf_token'], $_POST['csrf_token'])) {
        $errors[] = 'Sesja formularza wygasła. Odśwież stronę i spróbuj ponownie.';
        http_response_code(400);
    }
    if (!empty($_POST['website'])) {
        $errors[] = 'Nie udało się przyjąć formularza.';
        http_response_code(400);
    }

    $action = isset($_POST['action']) && is_string($_POST['action']) ? $_POST['action'] : '';
    if (!in_array($action, ['send', 'download'], true)) {
        $errors[] = 'Wybierz wysłanie lub pobranie wniosku.';
    }

    $parsed = ApplicationForm::parse($_POST, true);
    $errors = array_merge($errors, $parsed['errors']);
    $form = $parsed['form'];
    $selectedDisciplines = $parsed['disciplines'];
    $competitions = $parsed['competitions'];
    $validCompetitions = $parsed['valid'];
    $applicationDate = $parsed['date'];
    $declarationChecked = $parsed['declaration'];
    $privacyChecked = $parsed['privacy'];

    if ($action === 'send') {
        $captchaAnswer = isset($_POST['captcha']) && is_string($_POST['captcha']) ? $_POST['captcha'] : '';
        $captchaIndex = $_SESSION['captcha_index'] ?? null;
        unset($_SESSION['captcha_index']);
        if (!is_int($captchaIndex) || !isset($captchaQuestions[$captchaIndex]) ||
            normalizeCaptcha($captchaAnswer) !== $captchaQuestions[$captchaIndex][1]) {
            $errors[] = 'Nieprawidłowa odpowiedź na pytanie zabezpieczające.';
        }
    }

    if (empty($_POST['website']) && $errors === [] && $applicationDate !== null) {
        try {
            if ($settingsError !== '') {
                throw new RuntimeException($settingsError);
            }
            $pdf = ApplicationForm::buildPdf($form, $applicationDate, $validCompetitions, $licenseYear, $selectedDisciplines);

            if ($action === 'download') {
                header('Content-Type: application/pdf');
                header('Content-Disposition: attachment; filename="wniosek-licencja-' . $licenseYear . '.pdf"');
                header('Content-Length: ' . strlen($pdf));
                header('Cache-Control: no-store, private');
                header('X-Content-Type-Options: nosniff');
                echo $pdf;
                exit;
            }

            $recipients = ApplicationMailer::recipients($settings);
            $from = ApplicationMailer::senderEmail($settings);
            $limitSeconds = max(10, min(3600, (int) ($settings['rate_limit_seconds'] ?? 30)));
            $rateLimitError = '';
            if (!reserveMailAttempt($limitSeconds, $rateLimitError)) {
                throw new RuntimeException($rateLimitError);
            }

            $temporaryPdf = tempnam(sys_get_temp_dir(), 'zsdlic-pdf-');
            if ($temporaryPdf === false || file_put_contents($temporaryPdf, $pdf) !== strlen($pdf)) {
                if (is_string($temporaryPdf) && is_file($temporaryPdf)) {
                    unlink($temporaryPdf);
                }
                throw new RuntimeException('Nie można przygotować pliku PDF do pobrania.');
            }

            $sent = ApplicationMailer::sendWithPdf(
                $recipients,
                ApplicationForm::emailSubject($form, $licenseYear),
                ApplicationForm::buildEmailBody($form, $validCompetitions, $licenseYear),
                $from,
                'wniosek-licencja-' . $licenseYear . '.pdf',
                $pdf
            );
            if (!$sent) {
                unlink($temporaryPdf);
                error_log('Nie udało się wysłać wniosku licencyjnego przez PHP mail().');
                throw new RuntimeException('Serwer nie przyjął wiadomości e-mail. Sprawdź konfigurację poczty hostingu i spróbuj ponownie później.');
            }

            if (isset($_SESSION['download_path']) && is_file((string) $_SESSION['download_path'])) {
                unlink((string) $_SESSION['download_path']);
            }
            $_SESSION['download_token'] = bin2hex(random_bytes(24));
            $_SESSION['download_path'] = $temporaryPdf;
            $_SESSION['download_expires'] = time() + 900;
            $_SESSION['download_year'] = $licenseYear;
            session_regenerate_id(true);
            header('Location: index.php?sent=1', true, 303);
            exit;
        } catch (RuntimeException $exception) {
            error_log('Formularz licencyjny: ' . $exception->getMessage());
            $errors[] = $exception->getMessage();
        }
    }
}

$success = isset($_GET['sent']) && isset($_SESSION['download_token']) &&
    isset($_SESSION['download_expires']) && (int) $_SESSION['download_expires'] > time();
$downloadToken = $success ? (string) $_SESSION['download_token'] : '';
if (isset($_GET['sent']) && !$success) {
    unset($_SESSION['download_path'], $_SESSION['download_token'], $_SESSION['download_expires'], $_SESSION['download_year']);
}
$csrfToken = (string) $_SESSION['csrf_token'];
$captchaIndex = random_int(0, count($captchaQuestions) - 1);
$_SESSION['captcha_index'] = $captchaIndex;
$captchaQuestion = $captchaQuestions[$captchaIndex][0];
?>
<!doctype html>
<html lang="pl">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#1b1918">
    <title>Wniosek o przedłużenie licencji <?= h((string) $licenseYear) ?></title>
    <link rel="stylesheet" href="assets/style.css?v=<?= (int) filemtime(__DIR__ . '/assets/style.css') ?>">
</head>
<body>
<header class="site-header">
    <div class="header-inner">
        <a class="brand" href="index.php" aria-label="<?= h($headerTexts['brand_aria_label']) ?>">
            <span class="brand-mark" aria-hidden="true"><?= h($headerTexts['brand_mark']) ?></span>
            <span class="brand-copy"><strong><?= h($headerTexts['brand_title']) ?></strong><span><?= h($headerTexts['brand_subtitle']) ?></span></span>
        </a>
        <span class="header-label"><?= h($headerTexts['header_label']) ?> · <?= h((string) $licenseYear) ?></span>
    </div>
</header>

<main class="page-shell">
    <section class="intro">
        <p class="eyebrow"><span></span> WNIOSEK ONLINE</p>
        <h1>Przedłużenie licencji<br><em>zawodniczej</em></h1>
        <p class="intro-copy">Uzupełnij dane i starty w zawodach. Przygotowany wniosek PDF możesz pobrać lub przesłać na adresy zapisane w konfiguracji strony.</p>
        <div class="process-note">
            <span class="note-icon" aria-hidden="true">i</span>
            <p>Wygenerowany PDF nie zawiera odręcznego podpisu. Po pobraniu podpisz dokument, jeśli jest to wymagane przez klub.</p>
        </div>
    </section>

    <?php if ($settingsError !== ''): ?>
        <div class="alert alert-error" role="alert"><?= h($settingsError) ?></div>
    <?php endif; ?>
    <?php if ($errors !== []): ?>
        <div class="alert alert-error" role="alert">
            <strong>Formularz wymaga poprawy:</strong>
            <ul><?php foreach ($errors as $error): ?><li><?= h($error) ?></li><?php endforeach; ?></ul>
        </div>
    <?php endif; ?>

    <?php if ($success): ?>
        <section class="success-card" aria-live="polite">
            <div class="success-mark" aria-hidden="true">✓</div>
            <p class="eyebrow">GOTOWE</p>
            <h2>Wniosek został wysłany</h2>
            <p>Wiadomość dotycząca licencji <?= h((string) $licenseYear) ?> została przekazana do serwera pocztowego.</p>
            <a class="button button-primary" href="download.php?token=<?= h($downloadToken) ?>">Pobierz wypełniony PDF</a>
            <p class="small-note">Link do pobrania jest ważny przez 15 minut. Podpisz dokument, jeśli wymaga tego procedura klubu.</p>
        </section>
    <?php else: ?>
        <?php
        $formMode = 'public';
        $formAction = 'index.php';
        $identityLocked = false;
        $readOnly = false;
        $lookupContext = '';
        require __DIR__ . '/templates/form.php';
        ?>
    <?php endif; ?>
</main>
<?php require __DIR__ . '/templates/footer.php'; ?>
<script src="assets/app.js?v=<?= (int) filemtime(__DIR__ . '/assets/app.js') ?>" defer></script>
</body>
</html>
