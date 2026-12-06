<?php

declare(strict_types=1);

namespace AmboCMS\Notifications;

use AmboCMS\Config\Env;
use AmboCMS\Http\HttpClientInterface;
use AmboCMS\Mail\SmtpMailer;

/**
 * Sends the system's emails.
 *
 * MAIL_DRIVER picks how:
 *   gmail (or smtp)  a dedicated Gmail account with an app password, over SMTP. In use now:
 *                    the team has no domain of its own (decided 7 Dec 2026).
 *   brevo            Brevo's HTTP API. Use it once the university gives us an address on a
 *                    domain we can authenticate (e.g. cms@ambou.edu.et).
 *   log              send nothing; every email is recorded as 'simulated'.
 *
 * Missing settings never pass silently on the live site: in demo mode the email is
 * recorded as 'simulated', anywhere else as 'failed' with the reason.
 */
final class EmailChannel
{
    private ?SmtpMailer $smtp;

    public function __construct(private readonly HttpClientInterface $http, ?SmtpMailer $smtp = null)
    {
        $this->smtp = $smtp;
    }

    public static function driver(): string
    {
        $driver = strtolower(trim(Env::get('MAIL_DRIVER')));
        if ($driver === 'gmail') {
            return 'smtp';
        }
        if (in_array($driver, ['smtp', 'brevo', 'log'], true)) {
            return $driver;
        }
        // Not set: use whichever service has its secret filled in.
        if (Env::get('SMTP_PASSWORD') !== '') {
            return 'smtp';
        }
        return 'brevo';
    }

    /**
     * @return array{ok: bool, status: string, message_id: ?string, error: ?string}
     */
    public function send(string $toEmail, string $toName, string $subject, string $htmlBody, string $textBody = ''): array
    {
        $text = $textBody !== '' ? $textBody : self::htmlToText($htmlBody);

        return match (self::driver()) {
            'log' => self::simulated(),
            'smtp' => $this->sendSmtp($toEmail, $toName, $subject, $htmlBody, $text),
            default => $this->sendBrevo($toEmail, $toName, $subject, $htmlBody, $text),
        };
    }

    /**
     * @return array{ok: bool, status: string, message_id: ?string, error: ?string}
     */
    private function sendSmtp(string $toEmail, string $toName, string $subject, string $html, string $text): array
    {
        // Google shows app passwords in groups of four ("abcd efgh ijkl mnop"); the spaces aren't part of it.
        $password = str_replace(' ', '', Env::get('SMTP_PASSWORD'));
        $username = Env::get('SMTP_USERNAME', Env::get('MAIL_FROM_EMAIL'));
        if ($password === '' || $username === '') {
            return self::notConfigured('SMTP_USERNAME and SMTP_PASSWORD (the Gmail app password) are not set.');
        }

        if ($this->smtp === null) {
            $port = (int) Env::get('SMTP_PORT', '465');
            $this->smtp = new SmtpMailer([
                'host' => Env::get('SMTP_HOST', 'smtp.gmail.com'),
                'port' => $port,
                'username' => $username,
                'password' => $password,
                'encryption' => strtolower(Env::get('SMTP_ENCRYPTION', $port === 465 ? 'ssl' : 'tls')),
                'timeout' => 10,
                'helo' => (string) (parse_url(Env::get('APP_URL', 'https://ambo-cms.vercel.app'), PHP_URL_HOST) ?: 'localhost'),
            ]);
        }

        // Gmail sends only as the account that signed in, so that is the default sender.
        $from = Env::get('MAIL_FROM_EMAIL', $username);
        return $this->smtp->send($from, self::fromName(), $toEmail, $toName, $subject, $html, $text, Env::get('MAIL_REPLY_TO'));
    }

    /**
     * @return array{ok: bool, status: string, message_id: ?string, error: ?string}
     */
    private function sendBrevo(string $toEmail, string $toName, string $subject, string $html, string $text): array
    {
        $apiKey = Env::get('BREVO_API_KEY');
        if ($apiKey === '') {
            return self::notConfigured('BREVO_API_KEY is not set.');
        }
        $fromEmail = Env::get('MAIL_FROM_EMAIL');
        if ($fromEmail === '') {
            return self::notConfigured('MAIL_FROM_EMAIL is not set.');
        }

        $payload = [
            'sender' => ['name' => self::fromName(), 'email' => $fromEmail],
            'to' => [['email' => $toEmail, 'name' => $toName]],
            'subject' => $subject,
            'htmlContent' => $html,
            'textContent' => $text,
        ];

        $res = $this->http->request('POST', 'https://api.brevo.com/v3/smtp/email', [
            'api-key' => $apiKey,
            'Content-Type' => 'application/json',
            'Accept' => 'application/json',
        ], json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR), 5);

        $decoded = json_decode($res['body'], true);
        if ($res['status'] >= 200 && $res['status'] < 300) {
            return [
                'ok' => true,
                'status' => 'sent',
                'message_id' => is_array($decoded) ? (string) ($decoded['messageId'] ?? '') : '',
                'error' => null,
            ];
        }

        return [
            'ok' => false,
            'status' => 'failed',
            'message_id' => null,
            'error' => $res['error'] ?: (is_array($decoded) ? (string) ($decoded['message'] ?? $res['body']) : $res['body']),
        ];
    }

    private static function fromName(): string
    {
        return Env::get('MAIL_FROM_NAME', 'Ambo University Complaints');
    }

    /**
     * @return array{ok: bool, status: string, message_id: ?string, error: ?string}
     */
    private static function notConfigured(string $why): array
    {
        if (Env::isDemo()) {
            return self::simulated();
        }
        return ['ok' => false, 'status' => 'failed', 'message_id' => null, 'error' => 'Email is not set up: ' . $why];
    }

    /**
     * @return array{ok: bool, status: string, message_id: ?string, error: ?string}
     */
    private static function simulated(): array
    {
        return ['ok' => true, 'status' => 'simulated', 'message_id' => 'mail-sim-' . bin2hex(random_bytes(4)), 'error' => null];
    }

    private static function htmlToText(string $html): string
    {
        $text = preg_replace(['/<br\s*\/?>/i', '/<\/(p|div|h[1-6]|li|tr)>/i'], ["\n", "\n\n"], $html) ?? $html;
        $text = html_entity_decode(strip_tags($text), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        return trim(preg_replace("/\n{3,}/", "\n\n", preg_replace('/[ \t]+/', ' ', $text) ?? $text) ?? $text);
    }
}
