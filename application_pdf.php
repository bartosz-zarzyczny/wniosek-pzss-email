<?php
declare(strict_types=1);

require_once __DIR__ . '/lib/athlete_bootstrap.php';

function pdfNotFound(): void
{
    http_response_code(404);
    header('Content-Type: text/plain; charset=UTF-8');
    echo 'Nie znaleziono dokumentu.';
    exit;
}

requireAthlete();
$id = (int) ($_GET['id'] ?? 0);
$version = (int) ($_GET['v'] ?? 0);
if ($pdo === null || $id <= 0 || $version <= 0) {
    pdfNotFound();
}
$application = ApplicationService::find($pdo, $id);
// Zawodnik widzi wyłącznie własne dokumenty.
if ($application === null || (int) $application['athlete_id'] !== (int) $athlete['id']) {
    pdfNotFound();
}
$pdf = ApplicationService::readPdf($pdo, $id, $version);
if ($pdf === null) {
    pdfNotFound();
}

header('Content-Type: application/pdf');
header('Content-Disposition: attachment; filename="wniosek-licencja-' . (int) $application['license_year'] . '-v' . $version . '.pdf"');
header('Content-Length: ' . strlen($pdf));
header('X-Content-Type-Options: nosniff');
echo $pdf;
