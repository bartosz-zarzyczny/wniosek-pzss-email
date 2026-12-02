<?php
declare(strict_types=1);

session_set_cookie_params([
    'httponly' => true,
    'secure' => isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
    'samesite' => 'Strict',
]);
session_start();

require_once __DIR__ . '/lib/StartLookup.php';
require_once __DIR__ . '/lib/Schema.php';
require_once __DIR__ . '/lib/ApplicationService.php';

function adminPdfFail(int $status, string $message): void
{
    http_response_code($status);
    header('Content-Type: text/plain; charset=UTF-8');
    echo $message;
    exit;
}

if (empty($_SESSION['admin_id'])) {
    adminPdfFail(401, 'Zaloguj się w panelu administracyjnym.');
}
$id = (int) ($_GET['id'] ?? 0);
$version = (int) ($_GET['v'] ?? 0);
if ($id <= 0 || $version <= 0) {
    adminPdfFail(404, 'Nie znaleziono dokumentu.');
}

try {
    $pdo = StartLookup::connect();
    Schema::ensure($pdo);
    $exists = $pdo->prepare('SELECT 1 FROM admin_users WHERE id = :id');
    $exists->execute(['id' => (int) $_SESSION['admin_id']]);
    if (!$exists->fetchColumn()) {
        adminPdfFail(401, 'Zaloguj się w panelu administracyjnym.');
    }
    $application = ApplicationService::find($pdo, $id);
    $pdf = $application === null ? null : ApplicationService::readPdf($pdo, $id, $version);
} catch (Throwable $exception) {
    error_log('Pobranie PDF (admin): ' . $exception->getMessage());
    adminPdfFail(500, 'Błąd serwera.');
}
if ($pdf === null) {
    adminPdfFail(404, 'Nie znaleziono dokumentu.');
}

header('Content-Type: application/pdf');
header('Content-Disposition: attachment; filename="wniosek-' . (int) $application['license_year'] . '-' .
    preg_replace('/[^A-Za-z0-9_-]+/', '', (string) $application['license_number']) . '-v' . $version . '.pdf"');
header('Content-Length: ' . strlen($pdf));
header('Cache-Control: no-store, private');
header('X-Content-Type-Options: nosniff');
echo $pdf;
