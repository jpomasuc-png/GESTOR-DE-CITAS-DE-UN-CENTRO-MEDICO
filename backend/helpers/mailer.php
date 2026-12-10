<?php
declare(strict_types=1);

/**
 * Lee la configuración SMTP desde .env.
 * Devuelve null si las variables SMTP no están configuradas (modo local).
 */
function optional_smtp_configuration(): ?array
{
    $host = trim((string) app_env('SMTP_HOST', ''));
    $user = trim((string) app_env('SMTP_USER', ''));
    $pass = trim((string) app_env('SMTP_PASSWORD', ''));
    $fromEmail = trim((string) app_env('SMTP_FROM_EMAIL', ''));

    if ($host === '' && $user === '' && $pass === '' && $fromEmail === '') {
        return null;
    }

    if ($host === '' || $user === '' || $pass === '' || $fromEmail === '') {
        throw new RuntimeException('La configuración SMTP en .env está incompleta.');
    }

    if (!filter_var($fromEmail, FILTER_VALIDATE_EMAIL)) {
        throw new RuntimeException('SMTP_FROM_EMAIL no es un correo válido.');
    }

    $encryption = strtolower(trim((string) app_env('SMTP_ENCRYPTION', 'tls')));
    if (!in_array($encryption, ['tls', 'ssl'], true)) {
        throw new RuntimeException('SMTP_ENCRYPTION debe ser tls o ssl.');
    }

    $port = filter_var(app_env('SMTP_PORT', '587'), FILTER_VALIDATE_INT, [
        'options' => ['min_range' => 1, 'max_range' => 65535],
    ]);
    if ($port === false) {
        throw new RuntimeException('SMTP_PORT no es válido.');
    }

    return [
        'host' => $host,
        'port' => $port,
        'username' => $user,
        'password' => $pass,
        'encryption' => $encryption,
        'from_email' => $fromEmail,
        'from_name' => trim((string) app_env('SMTP_FROM_NAME', 'Centro Salud')) ?: 'Centro Salud',
    ];
}

/**
 * Envía un correo usando PHPMailer (si está instalado) o cliente SMTP nativo en PHP.
 */
function send_smtp_email(
    array $smtp,
    string $toEmail,
    string $toName,
    string $subject,
    string $htmlBody,
    string $textBody
): void {
    if (class_exists('PHPMailer\\PHPMailer\\PHPMailer')) {
        $mailerClass = 'PHPMailer\\PHPMailer\\PHPMailer';
        $mailer = new $mailerClass(true);
        $mailer->isSMTP();
        $mailer->Host = $smtp['host'];
        $mailer->SMTPAuth = true;
        $mailer->Username = $smtp['username'];
        $mailer->Password = $smtp['password'];
        $mailer->Port = $smtp['port'];
        $mailer->SMTPSecure = $smtp['encryption'] === 'ssl' ? 'ssl' : 'tls';
        $mailer->CharSet = 'UTF-8';
        $mailer->setFrom($smtp['from_email'], $smtp['from_name']);
        $mailer->addAddress($toEmail, $toName);
        $mailer->isHTML(true);
        $mailer->Subject = $subject;
        $mailer->Body = $htmlBody;
        $mailer->AltBody = $textBody;
        $mailer->send();
        return;
    }

    send_smtp_email_native($smtp, $toEmail, $subject, $textBody);
}

function send_smtp_email_native(
    array $smtp,
    string $toEmail,
    string $subject,
    string $textBody
): void {
    $transport = $smtp['encryption'] === 'ssl'
        ? 'ssl://' . $smtp['host'] . ':' . $smtp['port']
        : 'tcp://' . $smtp['host'] . ':' . $smtp['port'];

    $socket = @stream_socket_client($transport, $errno, $errstr, 15);
    if (!$socket) {
        throw new RuntimeException("No se pudo conectar al servidor SMTP ({$errno}): {$errstr}");
    }

    stream_set_timeout($socket, 15);

    $read = static function () use ($socket): string {
        $response = '';
        while (($line = fgets($socket, 515)) !== false) {
            $response .= $line;
            if (isset($line[3]) && $line[3] === ' ') {
                break;
            }
        }
        return $response;
    };

    $cmd = static function (string $command, array $expectedCodes) use ($socket, $read): void {
        fwrite($socket, $command . "\r\n");
        $resp = $read();
        $code = (int) substr($resp, 0, 3);
        if (!in_array($code, $expectedCodes, true)) {
            throw new RuntimeException('Error SMTP: ' . trim($resp));
        }
    };

    try {
        $greeting = $read();
        if ((int) substr($greeting, 0, 3) !== 220) {
            throw new RuntimeException('Respuesta SMTP inesperada: ' . trim($greeting));
        }

        $cmd('EHLO localhost', [250]);

        if ($smtp['encryption'] === 'tls') {
            $cmd('STARTTLS', [220]);
            if (!stream_socket_enable_crypto($socket, true, STREAM_CRYPTO_METHOD_TLS_CLIENT)) {
                throw new RuntimeException('No se pudo iniciar cifrado TLS con el servidor SMTP.');
            }
            $cmd('EHLO localhost', [250]);
        }

        $cmd('AUTH LOGIN', [334]);
        $cmd(base64_encode($smtp['username']), [334]);
        $cmd(base64_encode($smtp['password']), [235]);

        $cmd('MAIL FROM:<' . $smtp['from_email'] . '>', [250]);
        $cmd('RCPT TO:<' . $toEmail . '>', [250, 251]);
        $cmd('DATA', [354]);

        $encodedSubject = '=?UTF-8?B?' . base64_encode($subject) . '?=';
        $fromHeader = '=?UTF-8?B?' . base64_encode($smtp['from_name']) . '?= <' . $smtp['from_email'] . '>';
        $normalizedBody = str_replace(["\r\n", "\r"], "\n", $textBody);
        $normalizedBody = str_replace("\n", "\r\n", $normalizedBody);
        $normalizedBody = preg_replace('/^\./m', '..', $normalizedBody) ?? $normalizedBody;

        $message = "From: {$fromHeader}\r\n"
            . "To: <{$toEmail}>\r\n"
            . "Subject: {$encodedSubject}\r\n"
            . "MIME-Version: 1.0\r\n"
            . "Content-Type: text/plain; charset=UTF-8\r\n"
            . "Content-Transfer-Encoding: 8bit\r\n\r\n"
            . $normalizedBody . "\r\n.";

        $cmd($message, [250]);
        $cmd('QUIT', [221, 250]);
    } finally {
        fclose($socket);
    }
}
