<?php
declare(strict_types=1);

function mailer_load_env_fallback(): array
{
    static $cache = null;
    if ($cache !== null) {
        return $cache;
    }

    $cache = [];
    $path = dirname(__DIR__, 2) . '/.env';
    if (!is_readable($path)) {
        return $cache;
    }

    $lines = file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    if ($lines === false) {
        return $cache;
    }

    foreach ($lines as $line) {
        $trimmed = trim($line);
        if ($trimmed === '' || str_starts_with($trimmed, '#') || !str_contains($trimmed, '=')) {
            continue;
        }
        [$key, $value] = explode('=', $trimmed, 2);
        $key = trim($key);
        $value = trim($value, " \t\n\r\0\x0B\"'");
        if ($key !== '') {
            $cache[$key] = $value;
        }
    }

    return $cache;
}

function mailer_env(string $key, string $default = ''): string
{
    $val = getenv($key);
    if ($val !== false && $val !== '') {
        return trim($val, " \t\n\r\0\x0B\"'");
    }
    if (isset($_ENV[$key]) && $_ENV[$key] !== '') {
        return trim((string) $_ENV[$key], " \t\n\r\0\x0B\"'");
    }
    $fallback = mailer_load_env_fallback();
    return $fallback[$key] ?? $default;
}

function mailer_sanitize_header(string $value): string
{
    return trim(str_replace(["\r", "\n", "\0"], '', $value));
}

function mailer_encode_header(string $value): string
{
    return '=?UTF-8?B?' . base64_encode(mailer_sanitize_header($value)) . '?=';
}

/**
 * Pošlje e-pošto prek SMTP (SSL 465 ali STARTTLS 587) brez zunanjih knjižnic.
 *
 * @return array{ok: bool, error: ?string}
 */
function smtp_send_mail(string $toEmail, string $subject, string $htmlBody, string $textBody): array
{
    $toEmail = mailer_sanitize_header($toEmail);
    if (filter_var($toEmail, FILTER_VALIDATE_EMAIL) === false) {
        return ['ok' => false, 'error' => 'Neveljaven prejemnikov e-poštni naslov.'];
    }

    $host = mailer_env('SMTP_HOST', 'smtp.gmail.com');
    $port = (int) mailer_env('SMTP_PORT', '465');
    $encryption = strtolower(mailer_env('SMTP_ENCRYPTION', $port === 465 ? 'ssl' : 'tls'));
    $username = mailer_env('SMTP_USER');
    $password = str_replace(' ', '', mailer_env('SMTP_PASSWORD'));
    $fromEmail = mailer_sanitize_header(mailer_env('SMTP_FROM', $username));
    $fromName = mailer_env('SMTP_FROM_NAME', 'TMG power');

    if ($host === '' || $port <= 0 || $username === '' || $password === '' || filter_var($fromEmail, FILTER_VALIDATE_EMAIL) === false) {
        return ['ok' => false, 'error' => 'SMTP nastavitve v .env niso popolne.'];
    }

    $context = stream_context_create([
        'ssl' => [
            'verify_peer' => true,
            'verify_peer_name' => true,
            'allow_self_signed' => false,
        ],
    ]);

    $transport = ($encryption === 'ssl') ? "ssl://{$host}:{$port}" : "tcp://{$host}:{$port}";
    $errno = 0;
    $errstr = '';
    $fp = @stream_socket_client($transport, $errno, $errstr, 15, STREAM_CLIENT_CONNECT, $context);
    if (!is_resource($fp)) {
        error_log("SMTP povezava spodletela ($transport): $errstr ($errno)");
        return ['ok' => false, 'error' => 'Povezava s poštnim strežnikom ni uspela.'];
    }

    stream_set_timeout($fp, 15);

    $readResponse = static function () use ($fp): string {
        $data = '';
        while (($line = fgets($fp, 515)) !== false) {
            $data .= $line;
            if (strlen($line) < 4 || $line[3] !== '-') {
                break;
            }
        }
        return $data;
    };

    $expect = static function (string $response, array $codes) use ($fp): bool {
        $code = (int) substr($response, 0, 3);
        if (!in_array($code, $codes, true)) {
            error_log('SMTP nepričakovan odgovor: ' . trim($response));
            @fclose($fp);
            return false;
        }
        return true;
    };

    $send = static function (string $cmd) use ($fp, $readResponse): string {
        fwrite($fp, $cmd . "\r\n");
        return $readResponse();
    };

    if (!$expect($readResponse(), [220])) {
        return ['ok' => false, 'error' => 'Poštni strežnik je zavrnil povezavo.'];
    }

    if (!$expect($send('EHLO localhost'), [250])) {
        return ['ok' => false, 'error' => 'Napaka pri SMTP EHLO.'];
    }

    if ($encryption === 'tls') {
        if (!$expect($send('STARTTLS'), [220])) {
            return ['ok' => false, 'error' => 'Strežnik ni sprejel STARTTLS.'];
        }
        $crypto = @stream_socket_enable_crypto(
            $fp,
            true,
            STREAM_CRYPTO_METHOD_TLSv1_2_CLIENT | STREAM_CRYPTO_METHOD_TLSv1_3_CLIENT
        );
        if ($crypto !== true) {
            @fclose($fp);
            error_log('SMTP STARTTLS šifriranje ni uspelo.');
            return ['ok' => false, 'error' => 'Vzpostavitev šifrirane povezave s poštnim strežnikom ni uspela.'];
        }
        if (!$expect($send('EHLO localhost'), [250])) {
            return ['ok' => false, 'error' => 'Napaka pri SMTP EHLO po STARTTLS.'];
        }
    }

    if (
        !$expect($send('AUTH LOGIN'), [334]) ||
        !$expect($send(base64_encode($username)), [334]) ||
        !$expect($send(base64_encode($password)), [235])
    ) {
        return ['ok' => false, 'error' => 'SMTP prijava ni uspela. Preverite SMTP_USER in SMTP_PASSWORD v .env.'];
    }

    if (!$expect($send("MAIL FROM:<{$fromEmail}>"), [250])) {
        return ['ok' => false, 'error' => 'Poštni strežnik je zavrnil pošiljatelja.'];
    }

    if (!$expect($send("RCPT TO:<{$toEmail}>"), [250, 251])) {
        return ['ok' => false, 'error' => 'Poštni strežnik je zavrnil prejemnika.'];
    }

    if (!$expect($send('DATA'), [354])) {
        return ['ok' => false, 'error' => 'Poštni strežnik ni pripravljen za sporočilo.'];
    }

    $boundary = 'bnd_' . bin2hex(random_bytes(12));
    $domain = substr(strrchr($fromEmail, '@') ?: '@localhost', 1);
    $messageId = '<' . bin2hex(random_bytes(16)) . '@' . $domain . '>';

    $headers = [
        'Date: ' . date(DATE_RFC2822),
        'Message-ID: ' . $messageId,
        'From: ' . mailer_encode_header($fromName) . " <{$fromEmail}>",
        "To: <{$toEmail}>",
        'Subject: ' . mailer_encode_header($subject),
        'MIME-Version: 1.0',
        "Content-Type: multipart/alternative; boundary=\"{$boundary}\"",
    ];

    $body = implode("\r\n", [
        "--{$boundary}",
        'Content-Type: text/plain; charset=UTF-8',
        'Content-Transfer-Encoding: base64',
        '',
        rtrim(chunk_split(base64_encode($textBody), 76, "\r\n")),
        "--{$boundary}",
        'Content-Type: text/html; charset=UTF-8',
        'Content-Transfer-Encoding: base64',
        '',
        rtrim(chunk_split(base64_encode($htmlBody), 76, "\r\n")),
        "--{$boundary}--",
    ]);

    fwrite($fp, implode("\r\n", $headers) . "\r\n\r\n" . $body . "\r\n.\r\n");
    if (!$expect($readResponse(), [250])) {
        return ['ok' => false, 'error' => 'Pošiljanje e-pošte ni uspelo.'];
    }

    @fwrite($fp, "QUIT\r\n");
    @fclose($fp);

    return ['ok' => true, 'error' => null];
}
