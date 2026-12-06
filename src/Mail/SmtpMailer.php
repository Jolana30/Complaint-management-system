<?php

declare(strict_types=1);

namespace AmboCMS\Mail;

use RuntimeException;

/**
 * Sends email through an SMTP server, written for Gmail with an app password
 * (smtp.gmail.com, port 465). No outside library: Vercel's PHP runtime has no Composer
 * step in this project, and the part of SMTP we need is small.
 *
 * One connection is opened on the first send and reused for every later send in the
 * same request, because one case action can notify several people.
 */
final class SmtpMailer
{
    private bool $connected = false;

    /**
     * @param array{host: string, port: int, username: string, password: string, encryption: string, timeout?: int, helo?: string} $config
     *        encryption: 'ssl' (TLS from the start, port 465) or 'tls' (STARTTLS, port 587)
     */
    public function __construct(
        private readonly array $config,
        private readonly SmtpConnection $connection = new StreamSmtpConnection()
    ) {
    }

    public function __destruct()
    {
        $this->disconnect();
    }

    /**
     * @return array{ok: bool, status: string, message_id: ?string, error: ?string}
     */
    public function send(
        string $fromEmail,
        string $fromName,
        string $toEmail,
        string $toName,
        string $subject,
        string $htmlBody,
        string $textBody,
        string $replyTo = ''
    ): array {
        try {
            if (!self::isAddress($fromEmail)) {
                throw new RuntimeException('The sender address (MAIL_FROM_EMAIL) is not a valid email address.');
            }
            if (!self::isAddress($toEmail)) {
                return self::failed('The recipient\'s email address is not valid.');
            }
            $messageId = bin2hex(random_bytes(12)) . '@' . self::domainOf($fromEmail);
            $message = self::buildMessage($fromEmail, $fromName, $toEmail, $toName, $subject, $htmlBody, $textBody, $messageId, gmdate('D, d M Y H:i:s') . ' +0000', $replyTo);

            $this->connect();
            $this->command('MAIL FROM:<' . $fromEmail . '>', [250]);
            $this->command('RCPT TO:<' . $toEmail . '>', [250, 251]);
            $this->command('DATA', [354]);
            $this->connection->write(self::dotStuff($message) . "\r\n.\r\n");
            $this->expect([250]);

            return ['ok' => true, 'status' => 'sent', 'message_id' => '<' . $messageId . '>', 'error' => null];
        } catch (\Throwable $e) {
            // A broken conversation can't be reused: start fresh on the next send.
            $this->disconnect(polite: false);
            return self::failed($e->getMessage());
        }
    }

    public function disconnect(bool $polite = true): void
    {
        if ($this->connected && $polite) {
            try {
                $this->connection->write("QUIT\r\n");
            } catch (\Throwable) {
                // Closing anyway.
            }
        }
        if ($this->connected) {
            $this->connection->close();
        }
        $this->connected = false;
    }

    private function connect(): void
    {
        if ($this->connected) {
            // The server may have dropped an idle connection; RSET tells us cheaply.
            try {
                $this->command('RSET', [250]);
                return;
            } catch (\Throwable) {
                $this->disconnect(polite: false);
            }
        }

        $host = $this->config['host'];
        $port = (int) $this->config['port'];
        $implicit = strtolower($this->config['encryption']) === 'ssl';
        $timeout = (int) ($this->config['timeout'] ?? 10);
        $helo = $this->config['helo'] ?? 'localhost';

        $this->connection->open($host, $port, $implicit, $timeout);
        $this->connected = true;
        $this->expect([220]);
        $this->command('EHLO ' . $helo, [250]);
        if (!$implicit) {
            $this->command('STARTTLS', [220]);
            $this->connection->startTls();
            $this->command('EHLO ' . $helo, [250]);
        }

        $this->command('AUTH LOGIN', [334]);
        $this->command(base64_encode($this->config['username']), [334]);
        try {
            $this->command(base64_encode($this->config['password']), [235], hideSent: true);
        } catch (RuntimeException $e) {
            throw new RuntimeException('The mail server refused the sign-in. Check SMTP_USERNAME and the app password (SMTP_PASSWORD). '
                . 'If the Gmail password was changed, Google cancelled the app password: create a new one.');
        }
    }

    /**
     * @param int[] $okCodes
     */
    private function command(string $line, array $okCodes, bool $hideSent = false): string
    {
        $this->connection->write($line . "\r\n");
        return $this->expect($okCodes, $hideSent ? '(sign-in)' : strtok($line, ' '));
    }

    /**
     * Read one reply (it may run over several lines) and check its code.
     *
     * @param int[] $okCodes
     */
    private function expect(array $okCodes, string $after = ''): string
    {
        $reply = '';
        for ($i = 0; $i < 100; $i++) {
            $line = $this->connection->readLine();
            if ($line === '') {
                throw new RuntimeException('The mail server closed the connection.');
            }
            $reply .= $line . "\n";
            if (strlen($line) < 4 || $line[3] === ' ') {
                break;
            }
        }
        $code = (int) substr($reply, 0, 3);
        if (!in_array($code, $okCodes, true)) {
            $where = $after !== '' ? " after {$after}" : '';
            throw new RuntimeException("The mail server answered{$where}: " . trim(preg_replace('/\s+/', ' ', $reply) ?? $reply));
        }
        return $reply;
    }

    /**
     * The full message: headers, then the text and HTML versions of the same email.
     * Every value placed in a header is stripped of line breaks, so nothing typed into a
     * name or subject can add a header of its own.
     */
    public static function buildMessage(
        string $fromEmail,
        string $fromName,
        string $toEmail,
        string $toName,
        string $subject,
        string $htmlBody,
        string $textBody,
        string $messageId,
        string $date,
        string $replyTo = ''
    ): string {
        $boundary = '=_ambo_' . bin2hex(random_bytes(8));
        $headers = [
            'Date: ' . $date,
            'From: ' . self::mailbox($fromEmail, $fromName),
            'To: ' . self::mailbox($toEmail, $toName),
            'Subject: ' . self::encodeHeader(self::oneLine($subject)),
            'Message-ID: <' . self::oneLine($messageId) . '>',
            'MIME-Version: 1.0',
            // Automatic notices: out-of-office replies should not answer them.
            'Auto-Submitted: auto-generated',
            'Content-Type: multipart/alternative; boundary="' . $boundary . '"',
        ];
        if ($replyTo !== '' && self::isAddress($replyTo)) {
            $headers[] = 'Reply-To: ' . self::oneLine($replyTo);
        }

        $part = static fn (string $type, string $content): string => '--' . $boundary . "\r\n"
            . 'Content-Type: ' . $type . '; charset=UTF-8' . "\r\n"
            . 'Content-Transfer-Encoding: base64' . "\r\n\r\n"
            . rtrim(chunk_split(base64_encode($content), 76, "\r\n")) . "\r\n";

        return implode("\r\n", $headers) . "\r\n\r\n"
            . $part('text/plain', $textBody)
            . $part('text/html', $htmlBody)
            . '--' . $boundary . '--';
    }

    public static function isAddress(string $email): bool
    {
        return $email === self::oneLine($email) && filter_var($email, FILTER_VALIDATE_EMAIL) !== false;
    }

    private static function mailbox(string $email, string $name): string
    {
        $name = self::oneLine($name);
        $email = self::oneLine($email);
        if ($name === '') {
            return $email;
        }
        if (preg_match('/^[\x20-\x7E]*$/', $name) === 1) {
            return '"' . addcslashes($name, '"\\') . '" <' . $email . '>';
        }
        return self::encodeHeader($name) . ' <' . $email . '>';
    }

    /** Plain ASCII stays as it is; anything else (Amharic, Afaan Oromo letters, emoji) is encoded. */
    public static function encodeHeader(string $value): string
    {
        if (preg_match('/^[\x20-\x7E]*$/', $value) === 1) {
            return $value;
        }
        $chars = preg_split('//u', $value, -1, PREG_SPLIT_NO_EMPTY) ?: str_split($value);
        $words = [];
        $chunk = '';
        foreach ($chars as $c) {
            // 45 bytes of text make 60 characters of base64: each encoded word stays under 76.
            if (strlen($chunk . $c) > 45) {
                $words[] = '=?UTF-8?B?' . base64_encode($chunk) . '?=';
                $chunk = '';
            }
            $chunk .= $c;
        }
        if ($chunk !== '') {
            $words[] = '=?UTF-8?B?' . base64_encode($chunk) . '?=';
        }
        return implode("\r\n ", $words);
    }

    private static function oneLine(string $value): string
    {
        return trim(str_replace(["\r", "\n", "\0"], ' ', $value));
    }

    private static function dotStuff(string $message): string
    {
        return preg_replace('/^\./m', '..', $message) ?? $message;
    }

    private static function domainOf(string $email): string
    {
        $at = strrpos($email, '@');
        return $at === false ? 'localhost' : substr($email, $at + 1);
    }

    /**
     * @return array{ok: bool, status: string, message_id: ?string, error: ?string}
     */
    private static function failed(string $why): array
    {
        return ['ok' => false, 'status' => 'failed', 'message_id' => null, 'error' => $why];
    }
}
