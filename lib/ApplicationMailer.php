<?php
declare(strict_types=1);

/** Wysyłka wiadomości przez PHP mail() (tekst lub tekst z załącznikiem PDF). */
final class ApplicationMailer
{
    public static function senderEmail(array $settings): string
    {
        $configured = trim((string) ($settings['from_email'] ?? ''));
        if ($configured !== '') {
            if (filter_var($configured, FILTER_VALIDATE_EMAIL) === false) {
                throw new RuntimeException('Adres from_email w settings.json jest nieprawidłowy.');
            }
            return $configured;
        }

        $host = (string) ($_SERVER['HTTP_HOST'] ?? '');
        $host = preg_replace('/:\d+$/', '', $host);
        $host = trim((string) $host, '[]');
        $fallback = 'formularz@' . $host;
        if ($host === '' || filter_var($fallback, FILTER_VALIDATE_EMAIL) === false) {
            throw new RuntimeException('Uzupełnij poprawny adres nadawcy from_email w settings.json.');
        }
        return $fallback;
    }

    /** @return list<string> */
    public static function recipients(array $settings): array
    {
        $recipients = $settings['recipients'] ?? null;
        if (!is_array($recipients)) {
            throw new RuntimeException('Ustaw listę odbiorców w settings.json.');
        }
        foreach ($recipients as $address) {
            if (!is_string($address) || filter_var($address, FILTER_VALIDATE_EMAIL) === false) {
                throw new RuntimeException('Każdy adres w recipients w settings.json musi być prawidłowy.');
            }
        }
        $recipients = array_values(array_unique($recipients));
        if ($recipients === []) {
            throw new RuntimeException('W settings.json musi być co najmniej jeden adres w recipients.');
        }
        return $recipients;
    }

    public static function sendText(string $to, string $subject, string $body, string $from): bool
    {
        $headers = [
            'MIME-Version: 1.0',
            'Content-Type: text/plain; charset=UTF-8',
            'Content-Transfer-Encoding: quoted-printable',
            self::fromHeader($from),
            'Reply-To: ' . $from,
        ];
        return mail($to, self::encodeHeader($subject), quoted_printable_encode($body), implode("\r\n", $headers));
    }

    /** @param list<string> $recipients */
    public static function sendWithPdf(array $recipients, string $subject, string $body, string $from, string $attachmentName, string $pdf): bool
    {
        $boundary = '=_ZSD_' . bin2hex(random_bytes(16));
        $mimeBody = '--' . $boundary . "\r\n" .
            "Content-Type: text/plain; charset=UTF-8\r\n" .
            "Content-Transfer-Encoding: quoted-printable\r\n\r\n" .
            quoted_printable_encode($body) . "\r\n" .
            '--' . $boundary . "\r\n" .
            'Content-Type: application/pdf; name="' . $attachmentName . '"' . "\r\n" .
            "Content-Transfer-Encoding: base64\r\n" .
            'Content-Disposition: attachment; filename="' . $attachmentName . '"' . "\r\n\r\n" .
            chunk_split(base64_encode($pdf)) .
            '--' . $boundary . "--\r\n";
        $headers = [
            'MIME-Version: 1.0',
            'Content-Type: multipart/mixed; boundary="' . $boundary . '"',
            self::fromHeader($from),
            'Reply-To: ' . $from,
        ];
        $sent = true;
        foreach ($recipients as $recipient) {
            $sent = mail($recipient, self::encodeHeader($subject), $mimeBody, implode("\r\n", $headers)) && $sent;
        }
        return $sent;
    }

    private static function fromHeader(string $from): string
    {
        return 'From: ' . self::encodeHeader('Formularz wniosku licencyjnego') . ' <' . $from . '>';
    }

    private static function encodeHeader(string $value): string
    {
        return '=?UTF-8?B?' . base64_encode($value) . '?=';
    }
}
