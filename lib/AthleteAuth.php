<?php
declare(strict_types=1);

/** Logowanie zawodników jednorazowym linkiem wysyłanym e-mailem. */
final class AthleteAuth
{
    /** Limit zapytań z jednego adresu IP to wielokrotność limitu na e-mail (wspólne łącze klubu). */
    private const IP_LIMIT_FACTOR = 5;

    public static function normalizeEmail(string $email): string
    {
        return mb_strtolower(trim($email), 'UTF-8');
    }

    /** @return array<string,mixed>|null */
    public static function findActiveByEmail(PDO $pdo, string $email): ?array
    {
        $statement = $pdo->prepare('SELECT * FROM athletes WHERE email = :e AND active = 1');
        $statement->execute(['e' => self::normalizeEmail($email)]);
        $athlete = $statement->fetch();
        return is_array($athlete) ? $athlete : null;
    }

    /** Zapisuje próbę i zwraca true, gdy limit godzinny został przekroczony (dotyczy także nieistniejących adresów). */
    public static function registerRequestAndCheckLimit(PDO $pdo, string $ip, string $email, int $perHour): bool
    {
        $ipHash = hash('sha256', $ip);
        $emailHash = hash('sha256', self::normalizeEmail($email));
        $pdo->prepare('DELETE FROM link_requests WHERE requested_at < :before')
            ->execute(['before' => date('Y-m-d H:i:s', time() - 86400)]);
        $since = date('Y-m-d H:i:s', time() - 3600);
        $byEmail = $pdo->prepare('SELECT COUNT(*) FROM link_requests WHERE email_hash = :h AND requested_at >= :s');
        $byEmail->execute(['h' => $emailHash, 's' => $since]);
        $byIp = $pdo->prepare('SELECT COUNT(*) FROM link_requests WHERE ip_hash = :h AND requested_at >= :s');
        $byIp->execute(['h' => $ipHash, 's' => $since]);
        $limited = (int) $byEmail->fetchColumn() >= $perHour ||
            (int) $byIp->fetchColumn() >= $perHour * self::IP_LIMIT_FACTOR;
        if (!$limited) {
            $pdo->prepare('INSERT INTO link_requests (ip_hash, email_hash, requested_at) VALUES (:i, :e, :t)')
                ->execute(['i' => $ipHash, 'e' => $emailHash, 't' => date('Y-m-d H:i:s')]);
        }
        return $limited;
    }

    /** Tworzy token (zapisuje tylko jego skrót) i unieważnia wcześniejsze niewykorzystane. Zwraca token jawny. */
    public static function issueToken(PDO $pdo, int $athleteId, int $ttlMinutes): string
    {
        $now = date('Y-m-d H:i:s');
        $pdo->prepare('UPDATE login_tokens SET used_at = :t WHERE athlete_id = :a AND used_at IS NULL')
            ->execute(['t' => $now, 'a' => $athleteId]);
        $pdo->prepare('DELETE FROM login_tokens WHERE expires_at < :before')
            ->execute(['before' => date('Y-m-d H:i:s', time() - 7 * 86400)]);
        $token = bin2hex(random_bytes(32));
        $pdo->prepare(
            'INSERT INTO login_tokens (athlete_id, token_hash, expires_at, created_at) VALUES (:a, :h, :e, :c)'
        )->execute([
            'a' => $athleteId,
            'h' => hash('sha256', $token),
            'e' => date('Y-m-d H:i:s', time() + $ttlMinutes * 60),
            'c' => $now,
        ]);
        return $token;
    }

    /**
     * Zużywa token jednorazowo. Zwraca zawodnika albo null.
     *
     * @return array<string,mixed>|null
     */
    public static function consumeToken(PDO $pdo, string $token): ?array
    {
        if (!preg_match('/^[0-9a-f]{64}$/', $token)) {
            return null;
        }
        $now = date('Y-m-d H:i:s');
        $claim = $pdo->prepare(
            'UPDATE login_tokens SET used_at = :now WHERE token_hash = :h AND used_at IS NULL AND expires_at > :now2'
        );
        $claim->execute(['now' => $now, 'h' => hash('sha256', $token), 'now2' => $now]);
        if ($claim->rowCount() !== 1) {
            return null;
        }
        $statement = $pdo->prepare(
            'SELECT a.* FROM athletes a JOIN login_tokens t ON t.athlete_id = a.id
             WHERE t.token_hash = :h AND a.active = 1'
        );
        $statement->execute(['h' => hash('sha256', $token)]);
        $athlete = $statement->fetch();
        if (!is_array($athlete)) {
            return null;
        }
        $pdo->prepare('UPDATE athletes SET last_login_at = :t WHERE id = :id')
            ->execute(['t' => $now, 'id' => $athlete['id']]);
        return $athlete;
    }

    /** Sprawdza, czy token jest jeszcze ważny, bez jego zużywania (do strony potwierdzenia). */
    public static function tokenIsValid(PDO $pdo, string $token): bool
    {
        if (!preg_match('/^[0-9a-f]{64}$/', $token)) {
            return false;
        }
        $statement = $pdo->prepare(
            'SELECT 1 FROM login_tokens WHERE token_hash = :h AND used_at IS NULL AND expires_at > :now'
        );
        $statement->execute(['h' => hash('sha256', $token), 'now' => date('Y-m-d H:i:s')]);
        return (bool) $statement->fetchColumn();
    }
}
