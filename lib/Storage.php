<?php
declare(strict_types=1);

/** Katalogi z danymi aplikacji (PDF wniosków, sesje zawodników) oraz konfiguracja z local.php. */
final class Storage
{
    /** @var array<string,mixed>|null konfiguracja podmieniona w testach */
    private static ?array $override = null;

    /** @param array<string,mixed>|null $config */
    public static function useConfig(?array $config): void
    {
        self::$override = $config;
    }

    /** @return array<string,mixed> */
    public static function config(): array
    {
        if (self::$override !== null) {
            return self::$override;
        }
        $path = __DIR__ . '/../local.php';
        $config = is_file($path) ? require $path : null;
        return is_array($config) ? $config : [];
    }

    public static function root(): string
    {
        $configured = self::config()['storage_dir'] ?? null;
        $root = is_string($configured) && $configured !== '' ? $configured : __DIR__ . '/../storage';
        return rtrim($root, '/\\');
    }

    /** Zwraca katalog (tworzy go razem z blokadą dostępu HTTP). */
    public static function dir(string $sub = ''): string
    {
        $root = self::root();
        foreach ([$root, $sub === '' ? null : $root . '/' . $sub] as $dir) {
            if ($dir === null) {
                continue;
            }
            if (!is_dir($dir) && !mkdir($dir, 0750, true) && !is_dir($dir)) {
                throw new RuntimeException('Nie można utworzyć katalogu danych aplikacji.');
            }
        }
        $deny = $root . '/.htaccess';
        if (!is_file($deny)) {
            file_put_contents(
                $deny,
                "<IfModule mod_authz_core.c>\n    Require all denied\n</IfModule>\n" .
                "<IfModule !mod_authz_core.c>\n    Deny from all\n</IfModule>\n"
            );
        }
        return $sub === '' ? $root : $root . '/' . $sub;
    }
}
