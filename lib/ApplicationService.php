<?php
declare(strict_types=1);

require_once __DIR__ . '/ApplicationForm.php';
require_once __DIR__ . '/Crypto.php';
require_once __DIR__ . '/Storage.php';

/**
 * Wnioski zawodników zapisane w bazie: stany, zapis wersji roboczej, wysyłka, odblokowanie, archiwum.
 *
 * Stany: draft → submitted → (unlock_requested) → unlocked → submitted …; archived z dowolnego stanu.
 * Edycja jest możliwa tylko w stanach draft i unlocked; zmiany stanu są wykonywane w transakcji.
 */
final class ApplicationService
{
    public const EDITABLE = ['draft', 'unlocked'];
    public const STATUS_LABELS = [
        'draft' => 'Wersja robocza',
        'sending' => 'Wysyłanie',
        'submitted' => 'Wysłany',
        'unlock_requested' => 'Prośba o odblokowanie',
        'unlocked' => 'Odblokowany do edycji',
        'archived' => 'Zarchiwizowany',
    ];
    public const EVENT_LABELS = [
        'created' => 'Utworzono wniosek',
        'saved' => 'Zapisano wersję roboczą',
        'submitted' => 'Wysłano wniosek',
        'unlock_requested' => 'Prośba o odblokowanie',
        'unlocked' => 'Odblokowano do edycji',
        'archived' => 'Zarchiwizowano',
        'restored' => 'Przywrócono z archiwum',
    ];

    /** @return array<string,mixed>|null */
    public static function find(PDO $pdo, int $id): ?array
    {
        $statement = $pdo->prepare(
            'SELECT a.*, t.first_name, t.last_name, t.email, t.license_number
             FROM applications a JOIN athletes t ON t.id = a.athlete_id WHERE a.id = :id'
        );
        $statement->execute(['id' => $id]);
        $row = $statement->fetch();
        return is_array($row) ? $row : null;
    }

    /** @return list<array<string,mixed>> */
    public static function listForAthlete(PDO $pdo, int $athleteId): array
    {
        $statement = $pdo->prepare('SELECT * FROM applications WHERE athlete_id = :a ORDER BY license_year DESC');
        $statement->execute(['a' => $athleteId]);
        return $statement->fetchAll();
    }

    /** Tworzy wniosek na dany rok, jeśli jeszcze nie istnieje. Zwraca jego identyfikator. */
    public static function create(PDO $pdo, int $athleteId, int $year, string $actor, string $actorName): int
    {
        $existing = $pdo->prepare('SELECT id FROM applications WHERE athlete_id = :a AND license_year = :y');
        $existing->execute(['a' => $athleteId, 'y' => $year]);
        $id = $existing->fetchColumn();
        if ($id !== false) {
            return (int) $id;
        }
        $now = date('Y-m-d H:i:s');
        try {
            $pdo->prepare(
                "INSERT INTO applications (athlete_id, license_year, status, created_at, updated_at)
                 VALUES (:a, :y, 'draft', :t, :t2)"
            )->execute(['a' => $athleteId, 'y' => $year, 't' => $now, 't2' => $now]);
        } catch (PDOException $exception) {
            // Równoległe utworzenie tego samego wniosku — klucz unikalny (zawodnik, rok).
            $existing->execute(['a' => $athleteId, 'y' => $year]);
            $id = $existing->fetchColumn();
            if ($id === false) {
                throw $exception;
            }
            return (int) $id;
        }
        $newId = (int) $pdo->lastInsertId();
        self::event($pdo, $newId, $actor, $actorName, 'created');
        return $newId;
    }

    public static function event(PDO $pdo, int $applicationId, string $actor, string $actorName, string $event, ?string $note = null): void
    {
        $pdo->prepare(
            'INSERT INTO application_events (application_id, actor, actor_name, event, note, created_at)
             VALUES (:a, :actor, :name, :event, :note, :t)'
        )->execute([
            'a' => $applicationId,
            'actor' => $actor,
            'name' => mb_substr($actorName, 0, 80, 'UTF-8'),
            'event' => $event,
            'note' => $note === null ? null : mb_substr($note, 0, 255, 'UTF-8'),
            't' => date('Y-m-d H:i:s'),
        ]);
    }

    /** @return list<array<string,mixed>> */
    public static function events(PDO $pdo, int $applicationId): array
    {
        $statement = $pdo->prepare('SELECT * FROM application_events WHERE application_id = :a ORDER BY id DESC');
        $statement->execute(['a' => $applicationId]);
        return $statement->fetchAll();
    }

    /** @return list<array<string,mixed>> */
    public static function files(PDO $pdo, int $applicationId): array
    {
        $statement = $pdo->prepare('SELECT * FROM application_files WHERE application_id = :a ORDER BY version DESC');
        $statement->execute(['a' => $applicationId]);
        return $statement->fetchAll();
    }

    /**
     * Stan formularza zapisany we wniosku (z odszyfrowanym PESEL).
     *
     * @param array<string,mixed> $application
     * @return array{form:array<string,string>,disciplines:list<string>,competitions:list<array<string,mixed>>,declaration:bool,privacy:bool}
     */
    public static function formState(array $application, array $athlete): array
    {
        $stored = json_decode((string) ($application['data_json'] ?? ''), true);
        $state = ApplicationForm::fromStored(is_array($stored) ? $stored : [], Crypto::decrypt($application['pesel_enc'] ?? null));
        $state['form']['first_name'] = (string) $athlete['first_name'];
        $state['form']['last_name'] = (string) $athlete['last_name'];
        $state['form']['license'] = (string) $athlete['license_number'];
        return $state;
    }

    /**
     * Blokuje wiersz wniosku i zwraca jego stan. Wymaga otwartej transakcji.
     *
     * @return array<string,mixed>
     */
    private static function lockRow(PDO $pdo, int $id): array
    {
        $statement = $pdo->prepare('SELECT * FROM applications WHERE id = :id FOR UPDATE');
        $statement->execute(['id' => $id]);
        $row = $statement->fetch();
        if (!is_array($row)) {
            throw new RuntimeException('Nie znaleziono wniosku.');
        }
        return $row;
    }

    /**
     * @param array<string,mixed> $parsed wynik ApplicationForm::parse()
     */
    private static function writeData(PDO $pdo, int $id, array $parsed): void
    {
        $pesel = (string) $parsed['form']['pesel'];
        $encrypted = $pesel !== '' ? Crypto::encrypt($pesel) : null;
        $pdo->prepare('UPDATE applications SET data_json = :d, pesel_enc = :p, updated_at = :t WHERE id = :id')
            ->execute([
                'd' => json_encode(ApplicationForm::toStored($parsed), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR),
                'p' => $encrypted,
                't' => date('Y-m-d H:i:s'),
                'id' => $id,
            ]);
    }

    /** @param array<string,mixed> $parsed wynik ApplicationForm::parse() (tryb roboczy) */
    public static function saveDraft(PDO $pdo, int $id, array $parsed, string $actorName): void
    {
        $pdo->beginTransaction();
        try {
            $row = self::lockRow($pdo, $id);
            if (!in_array($row['status'], self::EDITABLE, true)) {
                throw new RuntimeException('Wniosek jest zablokowany do edycji.');
            }
            self::writeData($pdo, $id, $parsed);
            self::event($pdo, $id, 'athlete', $actorName, 'saved');
            $pdo->commit();
        } catch (Throwable $exception) {
            $pdo->rollBack();
            throw $exception;
        }
    }

    /**
     * Zgłasza wniosek: zapisuje dane i PDF (nowa wersja), opcjonalnie wywołuje $send() (wysyłka e-mail),
     * po powodzeniu blokuje edycję. Bez $send wniosek jest tylko zgłoszony do zatwierdzenia w panelu.
     * Przy błędzie wysyłki poprzedni stan zostaje przywrócony, a plik usunięty.
     *
     * @param array<string,mixed> $parsed wynik ApplicationForm::parse() (pełna walidacja)
     * @param (callable(string):bool)|null $send przyjmuje treść PDF, zwraca powodzenie wysyłki e-mail; null = bez e-maila
     */
    public static function submit(PDO $pdo, int $id, array $parsed, string $pdf, string $actorName, ?callable $send): void
    {
        $pdo->beginTransaction();
        try {
            $row = self::lockRow($pdo, $id);
            if (!in_array($row['status'], self::EDITABLE, true)) {
                throw new RuntimeException('Wniosek jest zablokowany do edycji.');
            }
            $pdo->prepare("UPDATE applications SET status = 'sending', previous_status = :p WHERE id = :id")
                ->execute(['p' => $row['status'], 'id' => $id]);
            $pdo->commit();
        } catch (Throwable $exception) {
            $pdo->rollBack();
            throw $exception;
        }

        $previous = (string) $row['status'];
        $version = (int) $row['current_version'] + 1;
        $relative = null;
        try {
            self::writeData($pdo, $id, $parsed);
            $relative = self::storePdf($pdo, $id, (int) $row['license_year'], $version, $pdf);
            if ($send !== null && !$send($pdf)) {
                throw new RuntimeException('Serwer nie przyjął wiadomości e-mail. Sprawdź konfigurację poczty hostingu i spróbuj ponownie później.');
            }
        } catch (Throwable $exception) {
            if ($relative !== null) {
                $pdo->prepare('DELETE FROM application_files WHERE application_id = :a AND version = :v')
                    ->execute(['a' => $id, 'v' => $version]);
                @unlink(Storage::root() . '/' . $relative);
            }
            $pdo->prepare("UPDATE applications SET status = :s WHERE id = :id AND status = 'sending'")
                ->execute(['s' => $previous, 'id' => $id]);
            throw $exception;
        }

        $now = date('Y-m-d H:i:s');
        $pdo->prepare(
            "UPDATE applications SET status = 'submitted', current_version = :v, submitted_at = :t,
                emailed_at = :e, unlock_requested_at = NULL, unlock_note = NULL, updated_at = :t2 WHERE id = :id"
        )->execute(['v' => $version, 't' => $now, 'e' => $send !== null ? $now : null, 't2' => $now, 'id' => $id]);
        self::event($pdo, $id, 'athlete', $actorName, 'submitted',
            'Wersja ' . $version . ($send !== null ? ', wysłano e-mailem' : ', do zatwierdzenia (bez e-maila)'));
    }

    private static function storePdf(PDO $pdo, int $id, int $year, int $version, string $pdf): string
    {
        $dir = Storage::dir('applications/' . $year);
        $name = $id . '-v' . $version . '-' . bin2hex(random_bytes(8)) . '.pdf';
        if (file_put_contents($dir . '/' . $name, $pdf, LOCK_EX) !== strlen($pdf)) {
            throw new RuntimeException('Nie można zapisać pliku PDF wniosku.');
        }
        $relative = 'applications/' . $year . '/' . $name;
        $pdo->prepare(
            'INSERT INTO application_files (application_id, version, file_path, sha256, size, created_at)
             VALUES (:a, :v, :p, :h, :s, :t)'
        )->execute([
            'a' => $id,
            'v' => $version,
            'p' => $relative,
            'h' => hash('sha256', $pdf),
            's' => strlen($pdf),
            't' => date('Y-m-d H:i:s'),
        ]);
        return $relative;
    }

    /** Zwraca treść PDF danej wersji albo null. */
    public static function readPdf(PDO $pdo, int $applicationId, int $version): ?string
    {
        $statement = $pdo->prepare('SELECT file_path FROM application_files WHERE application_id = :a AND version = :v');
        $statement->execute(['a' => $applicationId, 'v' => $version]);
        $path = $statement->fetchColumn();
        if (!is_string($path) || !preg_match('#^applications/\d{4}/\d+-v\d+-[0-9a-f]{16}\.pdf$#', $path)) {
            return null;
        }
        $full = Storage::root() . '/' . $path;
        $contents = is_file($full) ? file_get_contents($full) : false;
        return is_string($contents) ? $contents : null;
    }

    public static function requestUnlock(PDO $pdo, int $id, string $note, string $actorName): void
    {
        $pdo->beginTransaction();
        try {
            $row = self::lockRow($pdo, $id);
            if ($row['status'] !== 'submitted') {
                throw new RuntimeException('Prośbę o odblokowanie można złożyć tylko dla wysłanego wniosku.');
            }
            $now = date('Y-m-d H:i:s');
            $pdo->prepare(
                "UPDATE applications SET status = 'unlock_requested', unlock_requested_at = :t,
                    unlock_note = :n, updated_at = :t2 WHERE id = :id"
            )->execute(['t' => $now, 'n' => $note === '' ? null : mb_substr($note, 0, 255, 'UTF-8'), 't2' => $now, 'id' => $id]);
            self::event($pdo, $id, 'athlete', $actorName, 'unlock_requested', $note === '' ? null : $note);
            $pdo->commit();
        } catch (Throwable $exception) {
            $pdo->rollBack();
            throw $exception;
        }
    }

    public static function unlock(PDO $pdo, int $id, string $adminName): void
    {
        $pdo->beginTransaction();
        try {
            $row = self::lockRow($pdo, $id);
            if (in_array($row['status'], ['draft', 'unlocked'], true)) {
                throw new RuntimeException('Wniosek jest już dostępny do edycji.');
            }
            if ($row['status'] === 'archived') {
                throw new RuntimeException('Najpierw przywróć wniosek z archiwum.');
            }
            $now = date('Y-m-d H:i:s');
            $pdo->prepare(
                "UPDATE applications SET status = 'unlocked', unlocked_at = :t, unlock_requested_at = NULL,
                    unlock_note = NULL, updated_at = :t2 WHERE id = :id"
            )->execute(['t' => $now, 't2' => $now, 'id' => $id]);
            self::event($pdo, $id, 'admin', $adminName, 'unlocked');
            $pdo->commit();
        } catch (Throwable $exception) {
            $pdo->rollBack();
            throw $exception;
        }
    }

    public static function archive(PDO $pdo, int $id, string $adminName): void
    {
        $pdo->beginTransaction();
        try {
            $row = self::lockRow($pdo, $id);
            if ($row['status'] === 'archived') {
                throw new RuntimeException('Wniosek jest już zarchiwizowany.');
            }
            if ($row['status'] === 'sending') {
                throw new RuntimeException('Wniosek jest właśnie wysyłany. Spróbuj za chwilę.');
            }
            $now = date('Y-m-d H:i:s');
            $pdo->prepare(
                "UPDATE applications SET status = 'archived', previous_status = :p, archived_at = :t, updated_at = :t2 WHERE id = :id"
            )->execute(['p' => $row['status'], 't' => $now, 't2' => $now, 'id' => $id]);
            self::event($pdo, $id, 'admin', $adminName, 'archived');
            $pdo->commit();
        } catch (Throwable $exception) {
            $pdo->rollBack();
            throw $exception;
        }
    }

    public static function restore(PDO $pdo, int $id, string $adminName): void
    {
        $pdo->beginTransaction();
        try {
            $row = self::lockRow($pdo, $id);
            if ($row['status'] !== 'archived') {
                throw new RuntimeException('Wniosek nie jest zarchiwizowany.');
            }
            $target = is_string($row['previous_status']) && isset(self::STATUS_LABELS[$row['previous_status']]) &&
                !in_array($row['previous_status'], ['archived', 'sending'], true)
                ? $row['previous_status'] : 'draft';
            $now = date('Y-m-d H:i:s');
            $pdo->prepare(
                'UPDATE applications SET status = :s, archived_at = NULL, updated_at = :t WHERE id = :id'
            )->execute(['s' => $target, 't' => $now, 'id' => $id]);
            self::event($pdo, $id, 'admin', $adminName, 'restored');
            $pdo->commit();
        } catch (Throwable $exception) {
            $pdo->rollBack();
            throw $exception;
        }
    }

    /**
     * Lista wniosków dla panelu administratora.
     *
     * @return list<array<string,mixed>>
     */
    public static function listAll(PDO $pdo, ?int $year, string $status, string $query): array
    {
        $where = [];
        $params = [];
        if ($year !== null) {
            $where[] = 'a.license_year = :y';
            $params['y'] = $year;
        }
        if ($status === 'active') {
            $where[] = "a.status <> 'archived'";
        } elseif ($status !== '' && isset(self::STATUS_LABELS[$status])) {
            $where[] = 'a.status = :s';
            $params['s'] = $status;
        }
        if ($query !== '') {
            $where[] = '(t.last_name LIKE :q OR t.first_name LIKE :q2 OR t.license_number LIKE :q3 OR t.email LIKE :q4)';
            $like = '%' . addcslashes($query, '%_\\') . '%';
            $params += ['q' => $like, 'q2' => $like, 'q3' => $like, 'q4' => $like];
        }
        $sql = 'SELECT a.id, a.license_year, a.status, a.current_version, a.submitted_at, a.emailed_at, a.unlock_requested_at,
                    a.unlock_note, a.updated_at, t.first_name, t.last_name, t.email, t.license_number
                FROM applications a JOIN athletes t ON t.id = a.athlete_id' .
            ($where === [] ? '' : ' WHERE ' . implode(' AND ', $where)) .
            " ORDER BY (a.status = 'unlock_requested') DESC, a.license_year DESC, t.last_name, t.first_name";
        $statement = $pdo->prepare($sql);
        $statement->execute($params);
        return $statement->fetchAll();
    }

    /** @return list<int> */
    public static function years(PDO $pdo): array
    {
        return array_map('intval', $pdo->query('SELECT DISTINCT license_year FROM applications ORDER BY license_year DESC')->fetchAll(PDO::FETCH_COLUMN));
    }
}
