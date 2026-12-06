<?php

declare(strict_types=1);

namespace AmboCMS\Mail;

use RuntimeException;

/**
 * The real SMTP connection: a PHP stream, with TLS certificate checks always on.
 */
final class StreamSmtpConnection implements SmtpConnection
{
    /** @var resource|null */
    private $stream = null;

    private string $host = '';

    public function open(string $host, int $port, bool $implicitTls, int $timeoutSeconds): void
    {
        $this->host = $host;
        $context = stream_context_create(['ssl' => [
            'verify_peer' => true,
            'verify_peer_name' => true,
            'peer_name' => $host,
        ]]);
        $target = ($implicitTls ? 'ssl://' : 'tcp://') . $host . ':' . $port;
        $errno = 0;
        $errstr = '';
        $stream = @stream_socket_client($target, $errno, $errstr, $timeoutSeconds, STREAM_CLIENT_CONNECT, $context);
        if ($stream === false) {
            throw new RuntimeException("Could not connect to the mail server {$host}:{$port} ({$errstr}).");
        }
        stream_set_timeout($stream, $timeoutSeconds);
        $this->stream = $stream;
    }

    public function startTls(): void
    {
        $this->requireOpen();
        stream_context_set_option($this->stream, 'ssl', 'peer_name', $this->host);
        $ok = @stream_socket_enable_crypto($this->stream, true, STREAM_CRYPTO_METHOD_TLSv1_2_CLIENT | STREAM_CRYPTO_METHOD_TLSv1_3_CLIENT);
        if ($ok !== true) {
            throw new RuntimeException('The mail server did not accept a secure (TLS) connection.');
        }
    }

    public function write(string $data): void
    {
        $this->requireOpen();
        $left = $data;
        while ($left !== '') {
            $n = @fwrite($this->stream, $left);
            if ($n === false || $n === 0) {
                throw new RuntimeException('The connection to the mail server was lost while sending.');
            }
            $left = substr($left, $n);
        }
    }

    public function readLine(): string
    {
        $this->requireOpen();
        $line = fgets($this->stream, 2048);
        if ($line === false) {
            $meta = stream_get_meta_data($this->stream);
            if (!empty($meta['timed_out'])) {
                throw new RuntimeException('The mail server took too long to answer.');
            }
            return '';
        }
        return rtrim($line, "\r\n");
    }

    public function close(): void
    {
        if (is_resource($this->stream)) {
            @fclose($this->stream);
        }
        $this->stream = null;
    }

    private function requireOpen(): void
    {
        if (!is_resource($this->stream)) {
            throw new RuntimeException('Not connected to the mail server.');
        }
    }
}
