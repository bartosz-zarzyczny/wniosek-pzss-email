<?php
declare(strict_types=1);

require_once __DIR__ . '/Storage.php';

/** Szyfrowanie wrażliwych pól (PESEL) kluczem encryption_key z local.php (base64, 32 bajty). */
final class Crypto
{
    private static function key(): ?string
    {
        $encoded = Storage::config()['encryption_key'] ?? null;
        if (!is_string($encoded) || $encoded === '') {
            return null;
        }
        $key = base64_decode($encoded, true);
        return is_string($key) && strlen($key) === 32 ? $key : null;
    }

    public static function available(): bool
    {
        return self::key() !== null && function_exists('openssl_encrypt');
    }

    /** @return string|null null, gdy klucz nie jest skonfigurowany */
    public static function encrypt(string $plain): ?string
    {
        $key = self::key();
        if ($key === null || !function_exists('openssl_encrypt')) {
            return null;
        }
        $iv = random_bytes(12);
        $tag = '';
        $cipher = openssl_encrypt($plain, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $iv, $tag, '', 16);
        if (!is_string($cipher)) {
            return null;
        }
        return base64_encode($iv . $tag . $cipher);
    }

    public static function decrypt(?string $encoded): string
    {
        $key = self::key();
        if ($key === null || $encoded === null || $encoded === '' || !function_exists('openssl_decrypt')) {
            return '';
        }
        $raw = base64_decode($encoded, true);
        if (!is_string($raw) || strlen($raw) < 29) {
            return '';
        }
        $plain = openssl_decrypt(substr($raw, 28), 'aes-256-gcm', $key, OPENSSL_RAW_DATA, substr($raw, 0, 12), substr($raw, 12, 16));
        return is_string($plain) ? $plain : '';
    }
}
