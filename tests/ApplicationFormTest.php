<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit;
}

require_once __DIR__ . '/../lib/ApplicationForm.php';
require_once __DIR__ . '/../lib/Crypto.php';

function expectForm(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

$complete = [
    'applicant' => [
        'first_name' => 'Jan', 'last_name' => 'Kowalski', 'license' => 'L-1', 'pesel' => '44051401359',
        'phone' => '123456789', 'patent' => 'P-1', 'application_place' => 'Lublin', 'application_date' => '2026-12-02',
    ],
    'disciplines' => ['pistol'],
    'declaration' => '1',
    'privacy_consent' => '1',
    'competitions' => [
        0 => ['name' => 'Zawody', 'date' => '2027-05-01', 'location' => 'Lublin', 'category' => 'pistol',
            'calendar' => 'MZSS', 'in_mzss' => '1'],
    ],
];

$full = ApplicationForm::parse($complete, true);
expectForm($full['errors'] === [], 'Kompletny formularz nie powinien mieć błędów: ' . implode('; ', $full['errors']));
expectForm(count($full['valid']) === 1 && $full['valid'][0]['date_display'] === '01.05.2027', 'Poprawny start powinien trafić do listy.');

// Pełna walidacja wymaga kompletności, zapis roboczy nie.
$partial = ['applicant' => ['first_name' => 'Jan'], 'competitions' => [0 => ['name' => 'Start bez daty']]];
expectForm(ApplicationForm::parse($partial, true)['errors'] !== [], 'Niekompletny wniosek nie może przejść pełnej walidacji.');
expectForm(ApplicationForm::parse($partial, false)['errors'] === [], 'Wersja robocza nie powinna wymagać kompletności.');

// Format jest sprawdzany także w wersji roboczej.
$badFormat = $partial;
$badFormat['applicant']['pesel'] = '123';
$badFormat['competitions'][0]['date'] = '2027-13-45';
$badFormatErrors = ApplicationForm::parse($badFormat, false)['errors'];
expectForm(count($badFormatErrors) === 2, 'Zły PESEL i data powinny być odrzucone także w wersji roboczej.');

// Nadmiarowy wiersz (indeks >= 8) jest odrzucany.
$overflow = $complete;
$overflow['competitions'][8] = ['name' => 'Za dużo'];
expectForm(ApplicationForm::parse($overflow, false)['errors'] !== [], 'Dziewiąty start powinien być odrzucony.');

// Zapis i odtworzenie stanu formularza (PESEL przechowywany osobno).
$stored = ApplicationForm::toStored($full);
expectForm(!array_key_exists('pesel', $stored['form']), 'PESEL nie może trafić do data_json.');
$json = json_decode((string) json_encode($stored), true);
$restored = ApplicationForm::fromStored($json, '44051401359');
expectForm($restored['form']['first_name'] === 'Jan' && $restored['form']['pesel'] === '44051401359', 'Dane osobowe powinny wrócić do formularza.');
expectForm($restored['disciplines'] === ['pistol'] && $restored['competitions'][0]['name'] === 'Zawody', 'Starty i dyscypliny powinny wrócić do formularza.');
expectForm(count($restored['competitions']) === 8 && $restored['declaration'] === true, 'Formularz powinien mieć 8 wierszy i zachować oświadczenia.');

expectForm(ApplicationForm::fromStored(['form' => 'x', 'competitions' => 'y'])['competitions'][3]['name'] === '', 'Uszkodzone dane nie mogą przerwać odczytu.');

// Szyfrowanie PESEL.
Storage::useConfig([]);
expectForm(Crypto::encrypt('44051401359') === null, 'Bez klucza PESEL nie może być szyfrowany ani zapisywany.');
Storage::useConfig(['encryption_key' => base64_encode(random_bytes(32))]);
$cipher = Crypto::encrypt('44051401359');
expectForm(is_string($cipher) && !str_contains($cipher, '44051401359'), 'Szyfrogram nie może zawierać jawnego PESEL.');
expectForm(Crypto::decrypt($cipher) === '44051401359', 'Odszyfrowanie powinno zwrócić PESEL.');
expectForm(Crypto::decrypt('uszkodzone') === '', 'Uszkodzony szyfrogram powinien dać pusty wynik.');
Storage::useConfig(['encryption_key' => base64_encode(random_bytes(32))]);
expectForm(Crypto::decrypt($cipher) === '', 'Inny klucz nie może odszyfrować danych.');

echo "ApplicationFormTest: OK\n";
