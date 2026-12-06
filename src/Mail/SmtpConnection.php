<?php

declare(strict_types=1);

namespace AmboCMS\Mail;

/**
 * One line-based conversation with an SMTP server. Split out so tests can play the
 * server's side without a network.
 */
interface SmtpConnection
{
    /** Connect. $implicitTls: TLS from the first byte (port 465); otherwise plain until STARTTLS. */
    public function open(string $host, int $port, bool $implicitTls, int $timeoutSeconds): void;

    /** Switch an open plain connection to TLS (after the server accepted STARTTLS). */
    public function startTls(): void;

    /** Send raw bytes exactly as given (lines must already end in CRLF). */
    public function write(string $data): void;

    /** One line from the server without its line ending, or '' when the server closed. */
    public function readLine(): string;

    public function close(): void;
}
