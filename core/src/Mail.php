<?php

declare(strict_types=1);

namespace Core;

/**
 * Sends email. One call: Mail::send($to, $subject, $html, replyTo: $email).
 *
 * Settings (config 'mail', from .env):
 *   driver       brevo (Brevo HTTP API, needs BREVO_API_KEY), mail (PHP's mail()), or log (write to
 *                storage/logs/mail.log, send nothing). Default: log.
 *   from         sender address, e.g. bookings@example.com; from_name is optional.
 *   redirect_to  outside production, EVERY message goes to this one address instead of its real
 *                recipients. Outside production with no redirect_to, nothing is sent (it is logged).
 *
 * Returns true when the message was handed over (or logged), false on failure (details in php-error.log).
 */
final class Mail
{
    private const BREVO_URL = 'https://api.brevo.com/v3/smtp/email';

    /** @param string|list<string> $to */
    public static function send(string|array $to, string $subject, string $html, ?string $text = null, ?string $replyTo = null): bool
    {
        $to = array_values(array_filter(array_map('trim', (array) $to), static fn (string $a): bool => self::isEmail($a)));
        if ($to === []) {
            error_log('Mail: no valid recipient for "' . $subject . '"');
            return false;
        }
        $subject = self::oneLine($subject);
        $replyTo = $replyTo !== null && self::isEmail(trim($replyTo)) ? trim($replyTo) : null;
        $text ??= self::textFromHtml($html);

        $driver = (string) Config::get('mail.driver', 'log');
        if (!Config::isProduction()) {
            $redirect = trim((string) Config::get('mail.redirect_to', ''));
            if (self::isEmail($redirect)) {
                $subject = '[' . Config::get('app.env') . ' → ' . implode(', ', $to) . '] ' . $subject;
                $to = [$redirect];
            } else {
                $driver = 'log';
            }
        }

        $from = trim((string) Config::get('mail.from', ''));
        if ($driver !== 'log' && !self::isEmail($from)) {
            error_log('Mail: MAIL_FROM is not set to a valid address; nothing sent');
            return false;
        }
        $fromName = self::oneLine((string) Config::get('mail.from_name', ''));

        return match ($driver) {
            'brevo' => self::viaBrevo($to, $subject, $html, $text, $from, $fromName, $replyTo),
            'mail' => self::viaMail($to, $subject, $html, $from, $fromName, $replyTo),
            'log' => self::toLog($to, $subject, $text, $replyTo),
            default => self::fail('unknown MAIL_DRIVER "' . $driver . '"'),
        };
    }

    public static function isEmail(string $address): bool
    {
        return $address !== '' && strlen($address) <= 254 && filter_var($address, FILTER_VALIDATE_EMAIL) !== false;
    }

    /** @param list<string> $to */
    private static function viaBrevo(array $to, string $subject, string $html, string $text, string $from, string $fromName, ?string $replyTo): bool
    {
        $key = (string) Config::get('mail.brevo_key', '');
        if ($key === '') {
            return self::fail('MAIL_DRIVER is brevo but BREVO_API_KEY is empty');
        }
        $payload = [
            'sender' => array_filter(['email' => $from, 'name' => $fromName]),
            'to' => array_map(static fn (string $a): array => ['email' => $a], $to),
            'subject' => $subject,
            'htmlContent' => $html,
            'textContent' => $text,
        ];
        if ($replyTo !== null) {
            $payload['replyTo'] = ['email' => $replyTo];
        }
        $curl = curl_init(self::BREVO_URL);
        curl_setopt_array($curl, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => json_encode($payload, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
            CURLOPT_HTTPHEADER => ['accept: application/json', 'content-type: application/json', 'api-key: ' . $key],
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 15,
        ]);
        $body = curl_exec($curl);
        $status = (int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
        $error = curl_error($curl);
        curl_close($curl);
        if ($status >= 200 && $status < 300) {
            return true;
        }
        return self::fail('Brevo answered ' . $status . ' ' . ($error !== '' ? $error : substr((string) $body, 0, 300)));
    }

    /** @param list<string> $to */
    private static function viaMail(array $to, string $subject, string $html, string $from, string $fromName, ?string $replyTo): bool
    {
        $headers = [
            'From' => $fromName !== '' ? '"' . str_replace('"', '', $fromName) . '" <' . $from . '>' : $from,
            'MIME-Version' => '1.0',
            'Content-Type' => 'text/html; charset=UTF-8',
        ];
        if ($replyTo !== null) {
            $headers['Reply-To'] = $replyTo;
        }
        $encodedSubject = '=?UTF-8?B?' . base64_encode($subject) . '?=';
        return mail(implode(', ', $to), $encodedSubject, $html, $headers) ?: self::fail('mail() returned false');
    }

    /** @param list<string> $to */
    private static function toLog(array $to, string $subject, string $text, ?string $replyTo): bool
    {
        $entry = '[' . date('Y-m-d H:i:s') . '] To: ' . implode(', ', $to)
            . ($replyTo !== null ? ' | Reply-To: ' . $replyTo : '') . "\nSubject: " . $subject . "\n\n" . $text . "\n\n";
        return file_put_contents(BASE_PATH . '/storage/logs/mail.log', $entry, FILE_APPEND | LOCK_EX) !== false;
    }

    private static function fail(string $why): bool
    {
        error_log('Mail: ' . $why);
        return false;
    }

    private static function oneLine(string $value): string
    {
        return trim(preg_replace('/[\r\n\t]+/', ' ', $value) ?? '');
    }

    private static function textFromHtml(string $html): string
    {
        $text = preg_replace(['~<(br|/p|/tr|/h[1-6]|/div|/address)\b[^>]*>~i', '~<(td|th)\b[^>]*>~i'], ["\n", ' '], $html) ?? '';
        $text = html_entity_decode(strip_tags($text), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        return trim(preg_replace(["/[ \t]+/", "/\n\s*\n\s*\n+/"], [' ', "\n\n"], $text) ?? '');
    }
}
