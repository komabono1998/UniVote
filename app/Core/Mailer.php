<?php

declare(strict_types=1);

namespace App\Core;

use SensitiveParameter;

/**
 * A small SMTP client for plain-text mail. One connection is reused for a batch.
 * Error messages carry server replies only, never message bodies or the password.
 */
final class Mailer
{
    private const TIMEOUT = 15;

    /** @var resource|null */
    private $socket = null;

    public function __construct(#[SensitiveParameter] private array $settings)
    {
    }

    public static function isConfigured(array $settings): bool
    {
        return $settings['host'] !== '' && $settings['from_address'] !== '';
    }

    /** Connects and signs in. Called by send() when needed. */
    public function connect(): void
    {
        if ($this->socket !== null) {
            return;
        }

        ['host' => $host, 'port' => $port, 'encryption' => $encryption, 'username' => $username] = $this->settings;
        $local = in_array($host, ['localhost', '127.0.0.1', '::1'], true);
        if (!in_array($encryption, ['tls', 'ssl', 'none'], true) || ($encryption === 'none' && !$local)) {
            throw new MailException("Mail encryption must be 'tls' or 'ssl'.");
        }

        $ssl = ['peer_name' => $host];
        if (($this->settings['cafile'] ?? '') !== '') {
            $ssl['cafile'] = $this->settings['cafile'];
        }
        $socket = @stream_socket_client(
            ($encryption === 'ssl' ? 'ssl' : 'tcp') . "://{$host}:{$port}",
            $errno,
            $error,
            self::TIMEOUT,
            STREAM_CLIENT_CONNECT,
            stream_context_create(['ssl' => $ssl])
        );
        if ($socket === false) {
            throw new MailException("Could not connect to {$host}:{$port}. {$error}");
        }
        stream_set_timeout($socket, self::TIMEOUT);
        $this->socket = $socket;

        try {
            $this->expect(220);
            $features = $this->command('EHLO univote.local', 250);

            if ($encryption === 'tls') {
                $this->command('STARTTLS', 220);
                if (@stream_socket_enable_crypto($this->socket, true, STREAM_CRYPTO_METHOD_TLS_CLIENT) !== true) {
                    throw new MailException('The secure connection failed. Check the host name and certificate.');
                }
                $features = $this->command('EHLO univote.local', 250);
            }

            if ($username !== '') {
                $this->signIn($features, $username, $this->settings['password']);
            }
        } catch (MailException $e) {
            $this->drop();
            throw $e;
        }
    }

    public function send(string $to, string $subject, #[SensitiveParameter] string $body): void
    {
        $from = $this->settings['from_address'];
        // Validation also keeps line breaks out of the SMTP commands and headers.
        if (!filter_var($to, FILTER_VALIDATE_EMAIL) || !filter_var($from, FILTER_VALIDATE_EMAIL)) {
            throw new MailException('Invalid email address.');
        }

        $this->connect();
        $this->command("MAIL FROM:<{$from}>", 250);
        $this->command("RCPT TO:<{$to}>", 250);
        $this->command('DATA', 354);

        $headers = [
            'Date: ' . date(DATE_RFC2822),
            'From: ' . $this->encode($this->settings['from_name']) . " <{$from}>",
            "To: <{$to}>",
            'Subject: ' . $this->encode($subject),
            'Message-ID: <' . bin2hex(random_bytes(16)) . '@' . substr(strrchr($from, '@'), 1) . '>',
            'MIME-Version: 1.0',
            'Content-Type: text/plain; charset=UTF-8',
            'Content-Transfer-Encoding: base64',
        ];
        // Base64 lines never start with a dot, so no dot-stuffing is needed.
        $this->command(implode("\r\n", $headers) . "\r\n\r\n" . chunk_split(base64_encode($body)) . '.', 250);
    }

    /** Clears a rejected message so the next can be sent. Returns false if the connection is gone. */
    public function reset(): bool
    {
        if ($this->socket === null) {
            return false;
        }
        try {
            $this->command('RSET', 250);

            return true;
        } catch (MailException) {
            $this->drop();

            return false;
        }
    }

    public function close(): void
    {
        if ($this->socket !== null) {
            @fwrite($this->socket, "QUIT\r\n");
            $this->drop();
        }
    }

    private function signIn(string $features, string $username, #[SensitiveParameter] string $password): void
    {
        if (preg_match('/AUTH[ =].*PLAIN/i', $features)) {
            $this->command('AUTH PLAIN ' . base64_encode("\0{$username}\0{$password}"), 235);
        } else {
            $this->command('AUTH LOGIN', 334);
            $this->command(base64_encode($username), 334);
            $this->command(base64_encode($password), 235);
        }
    }

    private function command(#[SensitiveParameter] string $line, int $expected): string
    {
        if (@fwrite($this->socket, $line . "\r\n") === false) {
            throw new MailException('The connection to the mail server was lost.');
        }

        return $this->expect($expected);
    }

    /** Reads one reply, which may span several lines, and checks its code. */
    private function expect(int $code): string
    {
        $reply = '';
        do {
            $line = fgets($this->socket, 1024);
            if ($line === false) {
                throw new MailException('The mail server stopped responding.');
            }
            $reply .= $line;
        } while (isset($line[3]) && $line[3] === '-');

        if ((int) $reply !== $code) {
            throw new MailException('The mail server replied: ' . trim($reply));
        }

        return $reply;
    }

    private function encode(string $header): string
    {
        $header = str_replace(["\r", "\n"], ' ', $header);

        return preg_match('/^[A-Za-z0-9 .-]*$/', $header)
            ? $header
            : mb_encode_mimeheader($header, 'UTF-8', 'B', "\r\n");
    }

    private function drop(): void
    {
        fclose($this->socket);
        $this->socket = null;
    }
}
