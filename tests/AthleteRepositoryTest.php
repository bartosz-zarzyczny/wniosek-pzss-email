<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit;
}

require_once __DIR__ . '/../lib/AthleteRepository.php';

function expectAthlete(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

$valid = AthleteRepository::validate([
    'first_name' => ' Jan ', 'last_name' => 'Kowalski', 'email' => ' Jan@Example.COM ', 'license_number' => 'L-1',
]);
expectAthlete($valid['email'] === 'jan@example.com' && $valid['first_name'] === 'Jan', 'Dane zawodnika powinny być przycięte, a e-mail zapisany małymi literami.');

foreach ([
    ['first_name' => '', 'last_name' => 'K', 'email' => 'a@b.pl', 'license_number' => '1'],
    ['first_name' => 'J', 'last_name' => 'K', 'email' => 'zly', 'license_number' => '1'],
    ['first_name' => 'J', 'last_name' => 'K', 'email' => 'a@b.pl', 'license_number' => ''],
] as $invalid) {
    $rejected = false;
    try {
        AthleteRepository::validate($invalid);
    } catch (InvalidArgumentException) {
        $rejected = true;
    }
    expectAthlete($rejected, 'Niepoprawne dane zawodnika powinny zostać odrzucone.');
}

$csv = "Imię;Nazwisko;E-mail;Licencja\r\nJan;Kowalski;jan@example.com;L-1\r\nAnna;Nowak;anna@example.com;L-2\r\nBłąd;Brak;zly-adres;L-3\r\n;;;\r\nTylko;Trzy;kolumny\r\n";
$parsed = AthleteRepository::parseCsv($csv);
expectAthlete(count($parsed['rows']) === 2, 'Powinny zostać wczytane dwa poprawne wiersze (nagłówek pominięty).');
expectAthlete(count($parsed['errors']) === 3, 'Trzy błędne wiersze powinny zostać zgłoszone, a nie zignowane po cichu.');

$comma = AthleteRepository::parseCsv("\xEF\xBB\xBFJan,Kowalski,jan@example.com,L-1\n");
expectAthlete(count($comma['rows']) === 1 && $comma['rows'][0]['last_name'] === 'Kowalski', 'Separator przecinek, BOM i brak nagłówka powinny być obsłużone.');

// Bajty Windows-1250: Ł=A3, Ż=AF, ó=F3, ł=B3, ć=E6.
$windows = AthleteRepository::parseCsv("\xA3ukasz;\xAF\xF3\xB3\xE6;luk@example.com;L-9\n");
expectAthlete($windows['rows'][0]['first_name'] === 'Łukasz' && $windows['rows'][0]['last_name'] === 'Żółć', 'Plik w kodowaniu Windows-1250 powinien zostać poprawnie odczytany.');

$exported = AthleteRepository::toCsv([['first_name' => 'Jan', 'last_name' => 'K', 'email' => 'jan@example.com', 'license_number' => 'L-1', 'active' => 1]]);
expectAthlete(str_contains($exported, 'jan@example.com') && str_contains($exported, 'tak'), 'Eksport CSV powinien zawierać dane zawodnika.');

echo "AthleteRepositoryTest: OK\n";
