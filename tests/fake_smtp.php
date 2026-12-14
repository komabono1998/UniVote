<?php

// A tiny SMTP server for tests. Saves each message as a JSON file and delivers nothing.
// Rejects recipients containing "bounce".
// Usage: php tests/fake_smtp.php <port> <output-dir> [none|tls|ssl] [certificate.pem]

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    exit('Run this from the command line.');
}

[, $port, $dir, $mode, $cert] = $argv + [3 => 'none', 4 => ''];
$context = stream_context_create(['ssl' => ['local_cert' => $cert]]);
$server = stream_socket_server("tcp://127.0.0.1:{$port}", $errno, $error, STREAM_SERVER_BIND | STREAM_SERVER_LISTEN, $context);
if ($server === false) {
    exit("{$error}\n");
}

while (true) {
    $client = @stream_socket_accept($server, 60);
    if ($client === false) {
        exit; // idle for a minute: the test is over
    }
    if ($mode === 'ssl' && @stream_socket_enable_crypto($client, true, STREAM_CRYPTO_METHOD_TLS_SERVER) !== true) {
        fclose($client);
        continue;
    }

    $reply = fn (string $line) => @fwrite($client, $line . "\r\n");
    $secure = $mode === 'ssl';
    $auth = null;
    $to = '';
    $reply('220 fake');

    while (($line = fgets($client)) !== false) {
        $line = rtrim($line, "\r\n");
        $verb = strtoupper(strtok($line, ' :'));

        if ($verb === 'EHLO') {
            $reply("250-fake\r\n250 AUTH PLAIN");
        } elseif ($verb === 'STARTTLS' && $mode === 'tls') {
            $reply('220 go');
            if (@stream_socket_enable_crypto($client, true, STREAM_CRYPTO_METHOD_TLS_SERVER) !== true) {
                break;
            }
            $secure = true;
        } elseif ($verb === 'AUTH') {
            $auth = base64_decode(substr($line, strlen('AUTH PLAIN ')));
            $reply($auth === "\0tester\0test-secret" ? '235 ok' : '535 bad login');
        } elseif ($verb === 'RCPT') {
            $to = trim(substr($line, strpos($line, ':') + 1), '<> ');
            $reply(str_contains($to, 'bounce') ? '550 no such user' : '250 ok');
        } elseif ($verb === 'DATA') {
            $reply('354 send');
            $data = '';
            while (($chunk = fgets($client)) !== false && rtrim($chunk, "\r\n") !== '.') {
                $data .= $chunk;
            }
            [$headers, $body] = explode("\r\n\r\n", $data, 2);
            file_put_contents($dir . '/' . hrtime(true) . '.json', json_encode([
                'to' => $to, 'headers' => $headers, 'body' => base64_decode($body), 'secure' => $secure,
            ]));
            $reply('250 queued');
        } elseif ($verb === 'QUIT') {
            $reply('221 bye');
            break;
        } else {
            $reply('250 ok');
        }
    }
    fclose($client);
}
