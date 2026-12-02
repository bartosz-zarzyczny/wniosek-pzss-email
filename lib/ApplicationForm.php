<?php
declare(strict_types=1);

require_once __DIR__ . '/PdfFiller.php';

/**
 * Wspólna logika wniosku: walidacja formularza, treść e-maila i generowanie PDF.
 * Używana przez formularz anonimowy (index.php) i formularz zalogowanego zawodnika.
 */
final class ApplicationForm
{
    public const CATEGORY_LABELS = ['pistol' => 'Pistolet', 'rifle' => 'Karabin', 'shotgun' => 'Strzelba'];
    public const CALENDAR_LABELS = ['PZSS' => 'PZSS', 'WZSS' => 'WZSS', 'MZSS' => 'MZSS', 'other' => 'Inny / brak'];
    public const PDF_ROWS = 8;

    private const LIMITS = [
        'first_name' => 50,
        'last_name' => 50,
        'patent' => 30,
        'license' => 30,
        'pesel' => 11,
        'phone' => 24,
        'application_place' => 60,
        'application_date' => 10,
    ];
    private const LABELS = [
        'first_name' => 'Imię',
        'last_name' => 'Nazwisko',
        'patent' => 'Numer patentu',
        'license' => 'Numer licencji',
        'pesel' => 'PESEL',
        'phone' => 'Numer telefonu',
        'application_place' => 'Miejscowość',
        'application_date' => 'Data wniosku',
    ];

    public static function cleanText($value, int $maxLength, string $label, array &$errors): string
    {
        if (!is_string($value)) {
            return '';
        }
        if (!preg_match('//u', $value)) {
            $errors[] = $label . ' zawiera nieprawidłowe znaki.';
            return '';
        }
        $value = preg_replace('/[\x00-\x1F\x7F]/u', ' ', trim($value));
        if (!is_string($value)) {
            return '';
        }
        preg_match_all('/./us', $value, $characters);
        if (count($characters[0]) > $maxLength) {
            $errors[] = $label . ' może mieć maksymalnie ' . $maxLength . ' znaków.';
        }
        return implode('', array_slice($characters[0], 0, $maxLength));
    }

    public static function textLength(string $value): int
    {
        preg_match_all('/./us', $value, $characters);
        return count($characters[0]);
    }

    public static function validateDate(string $value, string $label, array &$errors): ?DateTimeImmutable
    {
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);
        $dateErrors = DateTimeImmutable::getLastErrors();
        if ($date === false || $date->format('Y-m-d') !== $value ||
            ($dateErrors !== false && ($dateErrors['warning_count'] > 0 || $dateErrors['error_count'] > 0))) {
            $errors[] = $label . ': podaj prawidłową datę.';
            return null;
        }
        return $date;
    }

    public static function defaultCompetition(): array
    {
        return [
            'name' => '',
            'date' => '',
            'location' => '',
            'categories' => [],
            'in_mzss' => true,
            'calendar' => '',
            'url' => '',
            'remarks' => '',
        ];
    }

    /** @return array<string,string> */
    public static function emptyForm(): array
    {
        return [
            'first_name' => '',
            'last_name' => '',
            'patent' => '',
            'license' => '',
            'pesel' => '',
            'phone' => '',
            'application_place' => '',
            'application_date' => date('Y-m-d'),
        ];
    }

    /** @return list<array<string,mixed>> */
    public static function emptyCompetitions(): array
    {
        return array_fill(0, self::PDF_ROWS, self::defaultCompetition());
    }

    private static function validUrl(string $url): bool
    {
        $urlParts = parse_url($url);
        return filter_var($url, FILTER_VALIDATE_URL) !== false &&
            is_array($urlParts) && isset($urlParts['scheme'], $urlParts['host']) &&
            in_array(strtolower($urlParts['scheme']), ['http', 'https'], true);
    }

    /**
     * Odczytuje i waliduje dane formularza.
     *
     * $full = true: pełna walidacja przed wysłaniem/pobraniem PDF.
     * $full = false: zapis wersji roboczej — sprawdzany jest tylko format, bez wymagalności pól.
     *
     * @param array<string,mixed> $post
     * @return array{form:array<string,string>,disciplines:list<string>,competitions:list<array<string,mixed>>,valid:list<array<string,mixed>>,date:?DateTimeImmutable,declaration:bool,privacy:bool,errors:list<string>}
     */
    public static function parse(array $post, bool $full): array
    {
        $errors = [];
        $form = self::emptyForm();
        $postedApplicant = isset($post['applicant']) && is_array($post['applicant']) ? $post['applicant'] : [];
        foreach (array_keys($form) as $key) {
            $form[$key] = self::cleanText($postedApplicant[$key] ?? '', self::LIMITS[$key], self::LABELS[$key], $errors);
        }

        $selected = [];
        $postedDisciplines = isset($post['disciplines']) && is_array($post['disciplines']) ? $post['disciplines'] : [];
        foreach ($postedDisciplines as $discipline) {
            if (!is_string($discipline) || !isset(self::CATEGORY_LABELS[$discipline]) ||
                in_array($discipline, $selected, true)) {
                $errors[] = 'Wybierz prawidłowe dyscypliny.';
                continue;
            }
            $selected[] = $discipline;
        }
        if (count($selected) > 3 || ($full && $selected === [])) {
            $errors[] = 'Wybierz od jednej do trzech dyscyplin.';
        }
        $allowedRows = ($full && $selected === []) ? 0 : self::PDF_ROWS;

        $postedCompetitions = isset($post['competitions']) && is_array($post['competitions'])
            ? $post['competitions'] : [];
        foreach ($postedCompetitions as $postedIndex => $postedRow) {
            if ((!is_int($postedIndex) || $postedIndex < 0 || $postedIndex >= $allowedRows) &&
                is_array($postedRow) && array_filter(
                    array_intersect_key($postedRow, array_flip(['name', 'date', 'location', 'category', 'calendar', 'url', 'remarks'])),
                    static fn ($value): bool => !is_string($value) || trim($value) !== ''
                ) !== []) {
                $errors[] = 'PDF zawiera maksymalnie 8 startów. Usuń nadmiarowe pozycje.';
                break;
            }
        }

        $competitions = self::emptyCompetitions();
        foreach ($competitions as $index => $default) {
            $row = isset($postedCompetitions[$index]) && is_array($postedCompetitions[$index])
                ? $postedCompetitions[$index] : [];
            $category = isset($row['category']) && is_string($row['category']) ? $row['category'] : '';
            $competitions[$index] = [
                'name' => self::cleanText($row['name'] ?? '', 80, 'Nazwa zawodów w starcie ' . ($index + 1), $errors),
                'date' => self::cleanText($row['date'] ?? '', 10, 'Data startu ' . ($index + 1), $errors),
                'location' => self::cleanText($row['location'] ?? '', 60, 'Miejsce w starcie ' . ($index + 1), $errors),
                'categories' => $category === '' ? [] : [$category],
                'in_mzss' => isset($row['in_mzss']) && (string) $row['in_mzss'] === '1',
                'calendar' => isset($row['calendar']) && is_string($row['calendar']) ? $row['calendar'] : '',
                'url' => self::cleanText($row['url'] ?? '', 250, 'Adres URL w starcie ' . ($index + 1), $errors),
                'remarks' => self::cleanText($row['remarks'] ?? '', 120, 'Uwagi w starcie ' . ($index + 1), $errors),
            ];
        }

        if ($full) {
            if ($form['first_name'] === '' || self::textLength($form['first_name']) > 50) {
                $errors[] = 'Podaj imię (maksymalnie 50 znaków).';
            }
            if ($form['last_name'] === '' || self::textLength($form['last_name']) > 50) {
                $errors[] = 'Podaj nazwisko (maksymalnie 50 znaków).';
            }
            if ($form['license'] === '' || self::textLength($form['license']) > 30) {
                $errors[] = 'Podaj numer posiadanej licencji (maksymalnie 30 znaków).';
            }
            if ($form['application_place'] === '' || self::textLength($form['application_place']) > 60) {
                $errors[] = 'Podaj miejscowość (maksymalnie 60 znaków).';
            }
        }
        if ($form['pesel'] !== '' && !preg_match('/^\d{11}$/', $form['pesel'])) {
            $errors[] = 'PESEL musi składać się z 11 cyfr.';
        }
        if ($form['phone'] !== '' && !preg_match('/^[0-9+()\s-]{6,24}$/', $form['phone'])) {
            $errors[] = 'Podaj prawidłowy numer telefonu.';
        }
        $applicationDate = null;
        if ($full || $form['application_date'] !== '') {
            $applicationDate = self::validateDate($form['application_date'], 'Data wniosku', $errors);
        }
        $declaration = !empty($post['declaration']);
        $privacy = !empty($post['privacy_consent']);
        if ($full && !$declaration) {
            $errors[] = 'Potwierdź prawdziwość danych i zapoznanie się z oświadczeniami we wniosku.';
        }
        if ($full && !$privacy) {
            $errors[] = 'Potwierdź zapoznanie się z informacją o przetwarzaniu danych we wniosku.';
        }

        $valid = [];
        foreach ($competitions as $index => $competition) {
            $hasData = $competition['name'] !== '' || $competition['date'] !== '' ||
                $competition['location'] !== '' || $competition['categories'] !== [] ||
                $competition['calendar'] !== '' || $competition['url'] !== '' || $competition['remarks'] !== '';
            if (!$hasData) {
                continue;
            }

            $rowNumber = $index + 1;
            $categoryOk = count($competition['categories']) === 1 &&
                in_array($competition['categories'][0], $selected, true);
            if ($full) {
                if ($competition['name'] === '') {
                    $errors[] = 'Start ' . $rowNumber . ': podaj nazwę zawodów.';
                }
                if ($competition['location'] === '') {
                    $errors[] = 'Start ' . $rowNumber . ': podaj miejsce zawodów.';
                }
                if (!$categoryOk) {
                    $errors[] = 'Start ' . $rowNumber . ': wybierz jedną z zaznaczonych dyscyplin.';
                }
                if (!isset(self::CALENDAR_LABELS[$competition['calendar']])) {
                    $errors[] = 'Start ' . $rowNumber . ': wybierz kalendarz zawodów.';
                }
            } else {
                if ($competition['categories'] !== [] && !$categoryOk) {
                    $errors[] = 'Start ' . $rowNumber . ': dyscyplina musi być jedną z zaznaczonych.';
                }
                if ($competition['calendar'] !== '' && !isset(self::CALENDAR_LABELS[$competition['calendar']])) {
                    $errors[] = 'Start ' . $rowNumber . ': nieprawidłowy kalendarz zawodów.';
                }
            }
            $date = null;
            if ($full || $competition['date'] !== '') {
                $date = self::validateDate($competition['date'], 'Data startu ' . $rowNumber, $errors);
            }
            if ($full ? (!$competition['in_mzss'] || $competition['url'] !== '') : $competition['url'] !== '') {
                if (!self::validUrl($competition['url'])) {
                    $errors[] = 'Start ' . $rowNumber . ': podaj prawidłowy adres URL do zawodów.';
                }
            }

            if ($date !== null && $competition['name'] !== '' && $competition['location'] !== '' && $categoryOk) {
                $competition['date_display'] = $date->format('d.m.Y');
                $valid[] = $competition;
            }
        }
        if ($full && $valid === []) {
            $errors[] = 'Dodaj co najmniej jeden start w zawodach.';
        }

        return [
            'form' => $form,
            'disciplines' => $selected,
            'competitions' => $competitions,
            'valid' => $valid,
            'date' => $applicationDate,
            'declaration' => $declaration,
            'privacy' => $privacy,
            'errors' => $errors,
        ];
    }

    /**
     * Dane do zapisu w bazie (bez PESEL — ten jest przechowywany osobno i szyfrowany).
     *
     * @param array<string,mixed> $parsed wynik parse()
     * @return array<string,mixed>
     */
    public static function toStored(array $parsed): array
    {
        $form = $parsed['form'];
        unset($form['pesel']);
        return [
            'form' => $form,
            'disciplines' => $parsed['disciplines'],
            'competitions' => $parsed['competitions'],
            'declaration' => (bool) $parsed['declaration'],
            'privacy' => (bool) $parsed['privacy'],
        ];
    }

    /**
     * Odtwarza stan formularza z zapisanych danych.
     *
     * @param array<string,mixed> $stored
     * @return array{form:array<string,string>,disciplines:list<string>,competitions:list<array<string,mixed>>,declaration:bool,privacy:bool}
     */
    public static function fromStored(array $stored, string $pesel = ''): array
    {
        $form = self::emptyForm();
        $storedForm = is_array($stored['form'] ?? null) ? $stored['form'] : [];
        foreach (array_keys($form) as $key) {
            if (is_string($storedForm[$key] ?? null)) {
                $form[$key] = $storedForm[$key];
            }
        }
        $form['pesel'] = $pesel;

        $disciplines = [];
        foreach (is_array($stored['disciplines'] ?? null) ? $stored['disciplines'] : [] as $discipline) {
            if (is_string($discipline) && isset(self::CATEGORY_LABELS[$discipline]) &&
                !in_array($discipline, $disciplines, true)) {
                $disciplines[] = $discipline;
            }
        }

        $competitions = self::emptyCompetitions();
        $storedCompetitions = is_array($stored['competitions'] ?? null) ? $stored['competitions'] : [];
        foreach ($competitions as $index => $default) {
            $row = is_array($storedCompetitions[$index] ?? null) ? $storedCompetitions[$index] : [];
            foreach (['name', 'date', 'location', 'calendar', 'url', 'remarks'] as $key) {
                if (is_string($row[$key] ?? null)) {
                    $competitions[$index][$key] = $row[$key];
                }
            }
            if (isset($row['in_mzss'])) {
                $competitions[$index]['in_mzss'] = (bool) $row['in_mzss'];
            }
            $categories = [];
            foreach (is_array($row['categories'] ?? null) ? $row['categories'] : [] as $category) {
                if (is_string($category) && isset(self::CATEGORY_LABELS[$category])) {
                    $categories[] = $category;
                }
            }
            $competitions[$index]['categories'] = $categories;
        }

        return [
            'form' => $form,
            'disciplines' => $disciplines,
            'competitions' => $competitions,
            'declaration' => !empty($stored['declaration']),
            'privacy' => !empty($stored['privacy']),
        ];
    }

    public static function buildPdf(array $form, DateTimeImmutable $applicationDate, array $validCompetitions, int $year, array $disciplines): string
    {
        $pdfCompetitions = [];
        foreach ($validCompetitions as $competition) {
            $pdfCompetitions[] = [
                'name' => $competition['name'],
                'date_display' => $competition['date_display'],
                'location' => $competition['location'],
                'categories' => $competition['categories'],
                'calendar' => $competition['calendar'],
                'remarks' => $competition['remarks'],
            ];
        }
        $applicant = $form;
        $applicant['application_date_display'] = $applicationDate->format('d.m.Y');
        return (new PdfFiller())->fill(
            __DIR__ . '/../wniosek-o-przedluzenie-licencji-zawodniczej.pdf',
            __DIR__ . '/../assets/SourceSans3-Regular.ttf',
            $applicant,
            $pdfCompetitions,
            $year,
            $disciplines
        );
    }

    public static function emailSubject(array $form, int $year): string
    {
        return 'Licencja ' . $year . ' – ' . $form['first_name'] . ' ' .
            strtr(strtoupper($form['last_name']), [
                'ą' => 'Ą', 'ć' => 'Ć', 'ę' => 'Ę', 'ł' => 'Ł', 'ń' => 'Ń',
                'ó' => 'Ó', 'ś' => 'Ś', 'ź' => 'Ź', 'ż' => 'Ż',
            ]);
    }

    public static function buildEmailBody(array $applicant, array $competitions, int $year): string
    {
        $name = $applicant['first_name'] . ' ' . $applicant['last_name'];
        $lines = [
            'Szanowni Państwo,',
            '',
            'w załączeniu przekazuję wniosek o przedłużenie ważności licencji zawodniczej na rok ' . $year . '.',
            '',
            'Dane zawodnika:',
            'Imię i nazwisko: ' . $name,
            'Numer licencji: ' . $applicant['license'],
            '',
            'Starty wykazane we wniosku:',
        ];
        if ($applicant['patent'] !== '') {
            array_splice($lines, 6, 0, ['Numer patentu: ' . $applicant['patent']]);
        }

        foreach ($competitions as $index => $competition) {
            $categories = implode(', ', array_map(static function (string $category): string {
                $labels = ['pistol' => 'pistolet', 'rifle' => 'karabin', 'shotgun' => 'strzelba'];
                return $labels[$category];
            }, $competition['categories']));
            $lines[] = ($index + 1) . '. ' . $competition['name'] . ' — ' .
                $competition['date_display'] . ', ' . $competition['location'] .
                ' (dyscypliny: ' . $categories . '; kalendarz: ' .
                ($competition['calendar'] === 'other' ? 'inny lub brak' : $competition['calendar']) .
                '; zawody w MZSS: ' .
                ($competition['in_mzss'] ? 'tak' : 'nie') . ')';
            if ($competition['url'] !== '') {
                $lines[] = '   Link do zawodów: ' . $competition['url'];
            }
            if ($competition['remarks'] !== '') {
                $lines[] = '   Uwagi: ' . $competition['remarks'];
            }
        }

        $lines[] = '';
        $lines[] = 'Uprzejmie proszę o weryfikację wniosku i dalsze procedowanie sprawy.';
        $lines[] = '';
        $lines[] = 'Z poważaniem,';
        $lines[] = $name;
        if ($applicant['phone'] !== '') {
            $lines[] = 'Telefon: ' . $applicant['phone'];
        }
        return implode("\r\n", $lines) . "\r\n";
    }
}
