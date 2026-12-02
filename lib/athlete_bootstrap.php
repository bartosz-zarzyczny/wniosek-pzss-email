<?php
declare(strict_types=1);

/**
 * Wspólny start stron zawodnika: ustawienia, sesja zawodnika, połączenie z bazą.
 * Po załadowaniu dostępne są: $settings, $settingsError, $loginSettings, $headerTexts, $licenseYear,
 * $pdo, $dbError, $athlete (zalogowany zawodnik lub null) oraz $csrfToken.
 */

require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/AdminSettings.php';
require_once __DIR__ . '/StartLookup.php';
require_once __DIR__ . '/Schema.php';
require_once __DIR__ . '/AthleteSession.php';
require_once __DIR__ . '/AthleteAuth.php';
require_once __DIR__ . '/ApplicationForm.php';
require_once __DIR__ . '/ApplicationMailer.php';
require_once __DIR__ . '/ApplicationService.php';

header('Cache-Control: no-store, private');
header('X-Frame-Options: DENY');
header('X-Robots-Tag: noindex, nofollow');

$settings = [];
$settingsError = '';
try {
    $settings = AdminSettings::load(__DIR__ . '/../settings.json');
} catch (RuntimeException $exception) {
    $settingsError = $exception->getMessage();
}
$loginSettings = AdminSettings::loginSettings($settings);
$headerTexts = AdminSettings::headerTexts($settings);
$licenseYear = filter_var($settings['license_year'] ?? 2027, FILTER_VALIDATE_INT);
if ($licenseYear === false || $licenseYear < 2020 || $licenseYear > 2099) {
    $licenseYear = 2027;
}

AthleteSession::start($loginSettings);
$pdo = null;
$athlete = null;
$dbError = '';
try {
    $pdo = StartLookup::connect();
    Schema::ensure($pdo);
    $athlete = AthleteSession::current($pdo, $loginSettings);
} catch (Throwable $exception) {
    error_log('Strona zawodnika: ' . $exception->getMessage());
    $pdo = null;
    $dbError = 'Brak połączenia z bazą danych. Spróbuj ponownie później.';
}
$csrfToken = AthleteSession::csrf();

function requireAthlete(): void
{
    global $athlete;
    if ($athlete === null) {
        header('Location: login.php', true, 302);
        exit;
    }
}

function athleteName(array $athlete): string
{
    return trim($athlete['first_name'] . ' ' . $athlete['last_name']);
}

function formatMinutes(int $minutes): string
{
    if ($minutes % 1440 === 0) {
        $days = intdiv($minutes, 1440);
        return $days === 1 ? '1 dzień' : $days . ' dni';
    }
    if ($minutes % 60 === 0) {
        $hours = intdiv($minutes, 60);
        return $hours === 1 ? '1 godzinę' : $hours . ' godz.';
    }
    return $minutes . ' min';
}
