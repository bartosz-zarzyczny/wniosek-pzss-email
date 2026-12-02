<?php
declare(strict_types=1);

/** Lista dopuszczonych zawodników (imię, nazwisko, e-mail, numer licencji) edytowana w panelu administratora. */
final class AthleteRepository
{
    private const MAX_IMPORT_ROWS = 2000;
    private const MAX_IMPORT_BYTES = 1048576;

    /**
     * @param array<string,mixed> $values
     * @return array{first_name:string,last_name:string,email:string,license_number:string}
     */
    public static function validate(array $values): array
    {
        $clean = static function (mixed $value): string {
            if (!is_string($value) || !preg_match('//u', $value)) {
                return '';
            }
            return trim((string) preg_replace('/[\x00-\x1F\x7F]/u', ' ', $value));
        };
        $first = $clean($values['first_name'] ?? '');
        $last = $clean($values['last_name'] ?? '');
        $email = mb_strtolower($clean($values['email'] ?? ''), 'UTF-8');
        $license = $clean($values['license_number'] ?? '');

        if ($first === '' || mb_strlen($first, 'UTF-8') > 50) {
            throw new InvalidArgumentException('Imię jest wymagane (maksymalnie 50 znaków).');
        }
        if ($last === '' || mb_strlen($last, 'UTF-8') > 50) {
            throw new InvalidArgumentException('Nazwisko jest wymagane (maksymalnie 50 znaków).');
        }
        if ($email === '' || strlen($email) > 190 || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            throw new InvalidArgumentException('Podaj poprawny adres e-mail (maksymalnie 190 znaków).');
        }
        if ($license === '' || mb_strlen($license, 'UTF-8') > 30) {
            throw new InvalidArgumentException('Numer licencji jest wymagany (maksymalnie 30 znaków).');
        }
        return ['first_name' => $first, 'last_name' => $last, 'email' => $email, 'license_number' => $license];
    }

    /** @param array<string,mixed> $values */
    public static function create(PDO $pdo, array $values): int
    {
        $data = self::validate($values);
        try {
            $pdo->prepare(
                'INSERT INTO athletes (first_name, last_name, email, license_number, active, created_at)
                 VALUES (:f, :l, :e, :n, 1, :t)'
            )->execute(['f' => $data['first_name'], 'l' => $data['last_name'], 'e' => $data['email'],
                'n' => $data['license_number'], 't' => date('Y-m-d H:i:s')]);
        } catch (PDOException $exception) {
            if ((string) $exception->getCode() === '23000') {
                throw new InvalidArgumentException('Zawodnik z adresem ' . $data['email'] . ' już istnieje.');
            }
            throw $exception;
        }
        return (int) $pdo->lastInsertId();
    }

    /** @param array<string,mixed> $values */
    public static function update(PDO $pdo, int $id, array $values, bool $active): void
    {
        $data = self::validate($values);
        try {
            $pdo->prepare(
                'UPDATE athletes SET first_name = :f, last_name = :l, email = :e, license_number = :n, active = :a WHERE id = :id'
            )->execute(['f' => $data['first_name'], 'l' => $data['last_name'], 'e' => $data['email'],
                'n' => $data['license_number'], 'a' => $active ? 1 : 0, 'id' => $id]);
        } catch (PDOException $exception) {
            if ((string) $exception->getCode() === '23000') {
                throw new InvalidArgumentException('Inny zawodnik ma już adres ' . $data['email'] . '.');
            }
            throw $exception;
        }
    }

    /** Usuwa zawodnika tylko wtedy, gdy nie ma wniosków (dokumenty muszą zostać zachowane). */
    public static function delete(PDO $pdo, int $id): void
    {
        $count = $pdo->prepare('SELECT COUNT(*) FROM applications WHERE athlete_id = :id');
        $count->execute(['id' => $id]);
        if ((int) $count->fetchColumn() > 0) {
            throw new InvalidArgumentException('Zawodnik ma wnioski, których nie wolno usuwać. Dezaktywuj go zamiast usuwać.');
        }
        $pdo->prepare('DELETE FROM athletes WHERE id = :id')->execute(['id' => $id]);
    }

    /** @return list<array<string,mixed>> */
    public static function all(PDO $pdo, string $query = ''): array
    {
        $sql = 'SELECT a.*, (SELECT COUNT(*) FROM applications p WHERE p.athlete_id = a.id) AS application_count FROM athletes a';
        $params = [];
        if ($query !== '') {
            $sql .= ' WHERE a.last_name LIKE :q OR a.first_name LIKE :q2 OR a.email LIKE :q3 OR a.license_number LIKE :q4';
            $like = '%' . addcslashes($query, '%_\\') . '%';
            $params = ['q' => $like, 'q2' => $like, 'q3' => $like, 'q4' => $like];
        }
        $statement = $pdo->prepare($sql . ' ORDER BY a.last_name, a.first_name');
        $statement->execute($params);
        return $statement->fetchAll();
    }

    /**
     * Wczytuje CSV (imię, nazwisko, e-mail, nr licencji; separator ; lub ,; nagłówek opcjonalny).
     *
     * @return array{rows:list<array<string,string>>,errors:list<string>}
     */
    public static function parseCsv(string $contents): array
    {
        if (strlen($contents) > self::MAX_IMPORT_BYTES) {
            throw new InvalidArgumentException('Plik CSV jest zbyt duży (maksymalnie 1 MB).');
        }
        if (strncmp($contents, "\xEF\xBB\xBF", 3) === 0) {
            $contents = substr($contents, 3);
        }
        if (!preg_match('//u', $contents)) {
            $contents = self::decodeWindows1250($contents);
        }
        $lines = preg_split('/\R/u', $contents) ?: [];
        $lines = array_values(array_filter($lines, static fn (string $line): bool => trim($line) !== ''));
        if ($lines === []) {
            throw new InvalidArgumentException('Plik CSV jest pusty.');
        }
        $delimiter = substr_count($lines[0], ';') >= substr_count($lines[0], ',') ? ';' : ',';

        $rows = [];
        $errors = [];
        foreach ($lines as $number => $line) {
            $cells = array_map('trim', str_getcsv($line, $delimiter, '"', ''));
            if (count($cells) < 4) {
                $errors[] = 'Wiersz ' . ($number + 1) . ': wymagane są 4 kolumny (imię, nazwisko, e-mail, numer licencji).';
                continue;
            }
            // Pierwszy wiersz bez poprawnego adresu e-mail traktujemy jako nagłówek.
            if ($number === 0 && filter_var($cells[2], FILTER_VALIDATE_EMAIL) === false) {
                continue;
            }
            try {
                $rows[] = self::validate([
                    'first_name' => $cells[0], 'last_name' => $cells[1], 'email' => $cells[2], 'license_number' => $cells[3],
                ]);
            } catch (InvalidArgumentException $exception) {
                $errors[] = 'Wiersz ' . ($number + 1) . ': ' . $exception->getMessage();
            }
            if (count($rows) > self::MAX_IMPORT_ROWS) {
                throw new InvalidArgumentException('Plik zawiera zbyt wiele wierszy (maksymalnie ' . self::MAX_IMPORT_ROWS . ').');
            }
        }
        return ['rows' => $rows, 'errors' => $errors];
    }

    /** Zamienia polskie znaki z Windows-1250 (domyślne kodowanie CSV z Excela) na UTF-8; mbstring nie obsługuje tej strony kodowej. */
    private static function decodeWindows1250(string $contents): string
    {
        // Bajt Windows-1250 (hex) => znak UTF-8.
        $bytes = [
            'B9' => 'ą', 'A5' => 'Ą', 'E6' => 'ć', 'C6' => 'Ć', 'EA' => 'ę', 'CA' => 'Ę',
            'B3' => 'ł', 'A3' => 'Ł', 'F1' => 'ń', 'D1' => 'Ń', 'F3' => 'ó', 'D3' => 'Ó',
            '9C' => 'ś', '8C' => 'Ś', '9F' => 'ź', '8F' => 'Ź', 'BF' => 'ż', 'AF' => 'Ż',
        ];
        $result = '';
        $length = strlen($contents);
        for ($i = 0; $i < $length; $i++) {
            $byte = ord($contents[$i]);
            if ($byte < 0x80) {
                $result .= $contents[$i];
            } else {
                // Pozostałe bajty spoza ASCII (inne znaki specjalne) zastępujemy znakiem zapytania.
                $result .= $bytes[strtoupper(dechex($byte))] ?? '?';
            }
        }
        return $result;
    }

    /**
     * Dodaje nowych zawodników i aktualizuje istniejących (po adresie e-mail).
     *
     * @param list<array<string,string>> $rows
     * @return array{added:int,updated:int}
     */
    public static function import(PDO $pdo, array $rows): array
    {
        $added = 0;
        $updated = 0;
        $find = $pdo->prepare('SELECT id FROM athletes WHERE email = :e');
        $pdo->beginTransaction();
        try {
            foreach ($rows as $row) {
                $find->execute(['e' => $row['email']]);
                $id = $find->fetchColumn();
                if ($id === false) {
                    self::create($pdo, $row);
                    $added++;
                } else {
                    $pdo->prepare('UPDATE athletes SET first_name = :f, last_name = :l, license_number = :n WHERE id = :id')
                        ->execute(['f' => $row['first_name'], 'l' => $row['last_name'], 'n' => $row['license_number'], 'id' => $id]);
                    $updated++;
                }
            }
            $pdo->commit();
        } catch (Throwable $exception) {
            $pdo->rollBack();
            throw $exception;
        }
        return ['added' => $added, 'updated' => $updated];
    }

    /** @param list<array<string,mixed>> $athletes */
    public static function toCsv(array $athletes): string
    {
        $handle = fopen('php://temp', 'r+');
        fwrite($handle, "\xEF\xBB\xBF");
        fputcsv($handle, ['Imię', 'Nazwisko', 'E-mail', 'Numer licencji', 'Aktywny'], ';', '"', '');
        foreach ($athletes as $athlete) {
            fputcsv($handle, [$athlete['first_name'], $athlete['last_name'], $athlete['email'],
                $athlete['license_number'], (int) $athlete['active'] === 1 ? 'tak' : 'nie'], ';', '"', '');
        }
        rewind($handle);
        $csv = (string) stream_get_contents($handle);
        fclose($handle);
        return $csv;
    }
}
