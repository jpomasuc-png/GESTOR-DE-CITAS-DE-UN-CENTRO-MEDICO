<?php
declare(strict_types=1);

final class AuthController
{
    private const GENERIC_REQUEST_MESSAGE =
        'Si el correo corresponde a una cuenta activa, recibirás instrucciones para restablecer la contraseña.';

    private PDO $database;
    private Usuario $usuarioModel;

    public function __construct(PDO $database)
    {
        $this->database = $database;
        $this->usuarioModel = new Usuario($database);
    }

    public function login(array $payload): array
    {
        $email = strtolower(trim((string) ($payload['email'] ?? '')));
        $password = (string) ($payload['password'] ?? '');

        if ($email === '' || $password === '') {
            throw new InvalidArgumentException('Por favor, completa todos los campos.');
        }

        $user = $this->usuarioModel->findByEmail($email);
        if (!$user || !password_verify($password, (string) $user['password_hash'])) {
            throw new InvalidArgumentException('Correo o contraseña incorrectos.');
        }

        if ((int) $user['activo'] !== 1) {
            throw new InvalidArgumentException('Tu cuenta está inactiva. Contacta al administrador.');
        }

        AuthMiddleware::loginUser($user);

        $redirectMap = [
            'admin' => '../admin/dashboard.html',
            'medico' => '../medico/dashboard.html',
            'paciente' => '../paciente/dashboard.html',
        ];

        return [
            'message' => 'Inicio de sesión exitoso.',
            'user' => AuthMiddleware::currentUser(),
            'redirect' => $redirectMap[$user['rol']] ?? '../paciente/dashboard.html',
        ];
    }

    public function register(array $payload): array
    {
        $nombre = trim((string) ($payload['nombre'] ?? ''));
        $dni = trim((string) ($payload['dni'] ?? ''));
        $telefono = trim((string) ($payload['telefono'] ?? ''));
        $email = strtolower(trim((string) ($payload['email'] ?? '')));
        $password = (string) ($payload['password'] ?? '');

        if ($nombre === '' || $dni === '' || $email === '' || $password === '') {
            throw new InvalidArgumentException('Todos los campos obligatorios deben estar completos.');
        }

        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new InvalidArgumentException('Ingresa un correo electrónico válido.');
        }

        if (strlen($dni) < 6 || strlen($dni) > 20) {
            throw new InvalidArgumentException('El DNI debe tener entre 6 y 20 caracteres.');
        }

        if ($telefono !== '' && (strlen($telefono) < 6 || strlen($telefono) > 20)) {
            throw new InvalidArgumentException('El teléfono debe tener entre 6 y 20 caracteres.');
        }

        if (strlen($password) < 6) {
            throw new InvalidArgumentException('La contraseña debe tener al menos 6 caracteres.');
        }

        $passwordHash = password_hash($password, PASSWORD_DEFAULT);
        $this->usuarioModel->registerPaciente($nombre, $email, $passwordHash, $telefono, $dni);

        return ['message' => 'Cuenta creada correctamente. Ya puedes iniciar sesión.'];
    }

    public function logout(): array
    {
        AuthMiddleware::logout();
        return ['message' => 'Sesión cerrada correctamente.'];
    }

    public function me(): array
    {
        $sessionUser = AuthMiddleware::requireAuth();
        $freshUser = $this->usuarioModel->findById((int) $sessionUser['id_usuario']);
        if (!$freshUser || (int) $freshUser['activo'] !== 1) {
            AuthMiddleware::logout();
            api_response(401, ['message' => 'Tu sesión ya no es válida.']);
        }

        AuthMiddleware::updateSessionUser([
            'nombre' => (string) $freshUser['nombre'],
            'email' => (string) $freshUser['email'],
            'rol' => (string) $freshUser['rol'],
            'id_paciente' => isset($freshUser['id_paciente']) ? (int) $freshUser['id_paciente'] : null,
            'id_medico' => isset($freshUser['id_medico']) ? (int) $freshUser['id_medico'] : null,
        ]);

        return ['user' => AuthMiddleware::currentUser()];
    }

    public function requestPasswordReset(string $email): array
    {
        $email = strtolower(trim($email));
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new InvalidArgumentException('Ingresa un correo electrónico válido.');
        }

        $smtp = $this->optionalSmtpConfiguration();
        $baseUrl = rtrim((string) app_env('APP_BASE_URL', 'http://localhost/sistema-gestion-citas'), '/');

        $this->database->beginTransaction();

        try {
            $statement = $this->database->prepare(
                'SELECT id_usuario, nombre, email
                 FROM usuarios
                 WHERE email = ? AND activo = 1
                 FOR UPDATE'
            );
            $statement->execute([$email]);
            $account = $statement->fetch();

            if (!$account) {
                $this->database->commit();
                return ['message' => self::GENERIC_REQUEST_MESSAGE];
            }

            $statement = $this->database->prepare(
                'SELECT COUNT(*)
                 FROM password_reset_tokens
                 WHERE id_usuario = ?
                   AND creado_en >= DATE_SUB(NOW(), INTERVAL 60 SECOND)'
            );
            $statement->execute([$account['id_usuario']]);

            if ((int) $statement->fetchColumn() > 0) {
                $this->database->commit();
                return ['message' => self::GENERIC_REQUEST_MESSAGE];
            }

            $token = bin2hex(random_bytes(32));
            $tokenHash = hash('sha256', $token);

            $statement = $this->database->prepare(
                'DELETE FROM password_reset_tokens WHERE id_usuario = ?'
            );
            $statement->execute([$account['id_usuario']]);

            $statement = $this->database->prepare(
                'INSERT INTO password_reset_tokens (id_usuario, token_hash, expira_en)
                 VALUES (?, ?, DATE_ADD(NOW(), INTERVAL 1 HOUR))'
            );
            $statement->execute([$account['id_usuario'], $tokenHash]);
            $this->database->commit();
        } catch (PDOException $exception) {
            if ($this->database->inTransaction()) {
                $this->database->rollBack();
            }
            throw $exception;
        } catch (Exception $exception) {
            if ($this->database->inTransaction()) {
                $this->database->rollBack();
            }
            throw new RuntimeException('No se pudo crear el token de recuperación.', 0, $exception);
        }

        $resetUrl = $baseUrl
            . '/frontend/views/auth/reset-password.html?token='
            . rawurlencode($token);

        if ($smtp === null) {
            return [
                'message' => 'Token generado en la base de datos (modo local sin SMTP). Usa este enlace para restablecer tu contraseña:',
                'reset_url' => $resetUrl,
            ];
        }

        try {
            $this->sendResetEmail($smtp, $account, $resetUrl);
        } catch (Throwable $exception) {
            error_log('Password reset email delivery failed: ' . $exception->getMessage());
            $statement = $this->database->prepare(
                'DELETE FROM password_reset_tokens WHERE token_hash = ?'
            );
            $statement->execute([$tokenHash]);
            throw new RuntimeException('No se pudo enviar el correo SMTP. Revisa tus datos en .env.', 0, $exception);
        }

        return ['message' => self::GENERIC_REQUEST_MESSAGE];
    }

    public function confirmPasswordReset(string $token, string $password): void
    {
        if (!preg_match('/\A[a-f0-9]{64}\z/', $token)) {
            throw new InvalidArgumentException('El enlace de recuperación no es válido o ya venció.');
        }

        if (strlen($password) < 6 || strlen($password) > 72) {
            throw new InvalidArgumentException('La contraseña debe tener entre 6 y 72 caracteres.');
        }

        $passwordHash = password_hash($password, PASSWORD_DEFAULT);
        if ($passwordHash === false) {
            throw new RuntimeException('No se pudo generar el hash de la contraseña.');
        }

        $this->database->beginTransaction();
        try {
            $statement = $this->database->prepare(
                'SELECT t.id_token, u.email
                 FROM password_reset_tokens t
                 INNER JOIN usuarios u ON u.id_usuario = t.id_usuario
                 WHERE t.token_hash = ?
                   AND t.usado_en IS NULL
                   AND t.expira_en > NOW()
                   AND u.activo = 1
                 FOR UPDATE'
            );
            $statement->execute([hash('sha256', $token)]);
            $reset = $statement->fetch();

            if (!$reset) {
                throw new InvalidArgumentException(
                    'El enlace de recuperación no es válido o ya venció.'
                );
            }

            $statement = $this->database->prepare('CALL sp_actualizar_password(?, ?)');
            $statement->execute([$reset['email'], $passwordHash]);
            drain_statement($statement);

            $statement = $this->database->prepare(
                'UPDATE password_reset_tokens SET usado_en = NOW()
                 WHERE id_token = ? AND usado_en IS NULL'
            );
            $statement->execute([$reset['id_token']]);

            if ($statement->rowCount() !== 1) {
                throw new RuntimeException('No se pudo consumir el token de recuperación.');
            }

            $this->database->commit();
        } catch (Throwable $exception) {
            if ($this->database->inTransaction()) {
                $this->database->rollBack();
            }
            throw $exception;
        }
    }

    private function optionalSmtpConfiguration(): ?array
    {
        $host = trim((string) app_env('SMTP_HOST', ''));
        $user = trim((string) app_env('SMTP_USER', ''));
        $pass = trim((string) app_env('SMTP_PASSWORD', ''));
        $fromEmail = trim((string) app_env('SMTP_FROM_EMAIL', ''));

        // Si SMTP no esta configurado en .env, se usa el modo local sin envio de correo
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

    private function sendResetEmail(array $smtp, array $account, string $url): void
    {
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
            $mailer->addAddress($account['email'], $account['nombre']);
            $mailer->isHTML(true);
            $mailer->Subject = 'Restablece tu contraseña';
            $safeName = htmlspecialchars($account['nombre'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
            $safeUrl = htmlspecialchars($url, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
            $mailer->Body = '<p>Hola ' . $safeName . '.</p>'
                . '<p>Usa el siguiente enlace para elegir una nueva contraseña. '
                . 'El enlace vence en una hora y solo puede utilizarse una vez.</p>'
                . '<p><a href="' . $safeUrl . '">Restablecer contraseña</a></p>';
            $mailer->AltBody = "Restablece tu contraseña con este enlace (vence en una hora):\n" . $url;
            $mailer->send();
            return;
        }

        $this->sendResetEmailNativeSmtp($smtp, $account, $url);
    }

    private function sendResetEmailNativeSmtp(array $smtp, array $account, string $url): void
    {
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
            $cmd('RCPT TO:<' . $account['email'] . '>', [250, 251]);
            $cmd('DATA', [354]);

            $subject = '=?UTF-8?B?' . base64_encode('Restablece tu contraseña') . '?=';
            $fromHeader = '=?UTF-8?B?' . base64_encode($smtp['from_name']) . '?= <' . $smtp['from_email'] . '>';
            $body = "Hola {$account['nombre']},\r\n\r\n"
                . "Usa el siguiente enlace para elegir una nueva contraseña (vence en 1 hora y es de un solo uso):\r\n"
                . "{$url}\r\n";

            $message = "From: {$fromHeader}\r\n"
                . "To: <{$account['email']}>\r\n"
                . "Subject: {$subject}\r\n"
                . "MIME-Version: 1.0\r\n"
                . "Content-Type: text/plain; charset=UTF-8\r\n"
                . "Content-Transfer-Encoding: 8bit\r\n\r\n"
                . $body . "\r\n.";

            $cmd($message, [250]);
            $cmd('QUIT', [221, 250]);
        } finally {
            fclose($socket);
        }
    }
}
