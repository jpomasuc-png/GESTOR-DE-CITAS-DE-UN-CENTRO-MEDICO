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
        return optional_smtp_configuration();
    }

    private function sendResetEmail(array $smtp, array $account, string $url): void
    {
        $safeName = htmlspecialchars($account['nombre'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $safeUrl = htmlspecialchars($url, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $htmlBody = '<p>Hola ' . $safeName . '.</p>'
            . '<p>Usa el siguiente enlace para elegir una nueva contraseña. '
            . 'El enlace vence en una hora y solo puede utilizarse una vez.</p>'
            . '<p><a href="' . $safeUrl . '">Restablecer contraseña</a></p>';
        $textBody = "Hola {$account['nombre']},\n\n"
            . "Usa el siguiente enlace para elegir una nueva contraseña (vence en 1 hora y es de un solo uso):\n"
            . "{$url}\n";

        send_smtp_email(
            $smtp,
            (string) $account['email'],
            (string) $account['nombre'],
            'Restablece tu contraseña',
            $htmlBody,
            $textBody
        );
    }
}
