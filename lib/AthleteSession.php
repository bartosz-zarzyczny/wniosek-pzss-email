<?php
declare(strict_types=1);

require_once __DIR__ . '/Storage.php';

/**
 * Sesja zawodnika. Używa osobnej nazwy sesji i własnego katalogu, aby jej czas życia
 * (kilka godzin) nie był skracany przez sprzątanie sesji innych stron aplikacji.
 */
final class AthleteSession
{
    public const NAME = 'zsd_athlete';

    /** @param array{login_session_hours:int} $loginSettings */
    public static function start(array $loginSettings): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            return;
        }
        $lifetime = max(1, (int) $loginSettings['login_session_hours']) * 3600;
        session_name(self::NAME);
        try {
            session_save_path(Storage::dir('sessions'));
        } catch (RuntimeException) {
            // Brak możliwości zapisu — zostaje domyślny katalog sesji.
        }
        ini_set('session.gc_maxlifetime', (string) $lifetime);
        session_set_cookie_params([
            'lifetime' => 0,
            'httponly' => true,
            'secure' => isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
            'samesite' => 'Lax',
        ]);
        session_start();
        if (empty($_SESSION['csrf_token'])) {
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        }
    }

    /**
     * Zwraca zalogowanego, aktywnego zawodnika albo null (sesja wygasa po bezczynności).
     *
     * @param array{login_session_hours:int} $loginSettings
     * @return array<string,mixed>|null
     */
    public static function current(PDO $pdo, array $loginSettings): ?array
    {
        $id = (int) ($_SESSION['athlete_id'] ?? 0);
        if ($id <= 0) {
            return null;
        }
        $seen = (int) ($_SESSION['athlete_seen'] ?? 0);
        if ($seen < time() - (int) $loginSettings['login_session_hours'] * 3600) {
            self::logout();
            return null;
        }
        $statement = $pdo->prepare('SELECT * FROM athletes WHERE id = :id AND active = 1');
        $statement->execute(['id' => $id]);
        $athlete = $statement->fetch();
        if (!is_array($athlete)) {
            self::logout();
            return null;
        }
        $_SESSION['athlete_seen'] = time();
        return $athlete;
    }

    public static function login(int $athleteId): void
    {
        session_regenerate_id(true);
        $_SESSION['athlete_id'] = $athleteId;
        $_SESSION['athlete_seen'] = time();
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }

    public static function logout(): void
    {
        unset($_SESSION['athlete_id'], $_SESSION['athlete_seen']);
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_regenerate_id(true);
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        }
    }

    public static function csrf(): string
    {
        return (string) ($_SESSION['csrf_token'] ?? '');
    }

    public static function verifyCsrf(mixed $token): bool
    {
        return is_string($token) && $token !== '' && hash_equals(self::csrf(), $token);
    }
}
