<?php
declare(strict_types=1);

/**
 * Generuje link logujący dla zawodnika bez wysyłania e-maila (testy lokalne, awaria poczty).
 *
 * Użycie: php tools/login_link.php adres@email.pl [adres_bazowy]
 * Przykład: php tools/login_link.php jan@example.com http://localhost:8000
 *
 * Link jest jednorazowy i ma ważność z ustawień panelu (login_link_ttl_minutes).
 * Poprzednie niewykorzystane linki tego zawodnika zostają unieważnione.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit;
}

require_once __DIR__ . '/../lib/StartLookup.php';
require_once __DIR__ . '/../lib/Schema.php';
require_once __DIR__ . '/../lib/AdminSettings.php';
require_once __DIR__ . '/../lib/AthleteAuth.php';

$email = $argv[1] ?? '';
if ($email === '' || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
    fwrite(STDERR, "Użycie: php tools/login_link.php adres@email.pl [adres_bazowy]\n");
    exit(1);
}

try {
    $settings = AdminSettings::load(__DIR__ . '/../settings.json');
} catch (RuntimeException) {
    $settings = [];
}
$login = AdminSettings::loginSettings($settings);
$base = isset($argv[2]) ? rtrim($argv[2], '/') : (string) ($settings['base_url'] ?? '');
if ($base === '' || !AdminSettings::isValidCalendarUrl($base)) {
    fwrite(STDERR, "Podaj adres bazowy jako drugi argument (np. http://localhost:8000) albo ustaw base_url w panelu.\n");
    exit(1);
}

$pdo = StartLookup::connect();
Schema::ensure($pdo);
$athlete = AthleteAuth::findActiveByEmail($pdo, $email);
if ($athlete === null) {
    fwrite(STDERR, "Brak aktywnego zawodnika z tym adresem. Dodaj go w panelu (zakładka Zawodnicy).\n");
    exit(1);
}

$token = AthleteAuth::issueToken($pdo, (int) $athlete['id'], $login['login_link_ttl_minutes']);
echo $base . '/login.php?token=' . $token . "\n";
fwrite(STDERR, 'Ważny ' . $login['login_link_ttl_minutes'] . " min, jednorazowy.\n");
