<?php
declare(strict_types=1);

use PHPMailer\PHPMailer\Exception as MailException;
use PHPMailer\PHPMailer\PHPMailer;

final class AuthController
{
    private const GENERIC_REQUEST_MESSAGE =
        'Si el correo corresponde a una cuenta activa, recibirás instrucciones para restablecer la contraseña.';

    private PDO $database;

    public function __construct(PDO $database)
    {
        $this->database = $database;
    }

    public function requestPasswordReset(string $email): array
    {
        $email = strtolower(trim($email));
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new InvalidArgumentException('Ingresa un correo electrónico válido.');
        }

        $smtp = $this->smtpConfiguration();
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

        try {
            $this->sendResetEmail($smtp, $account, $token);
        } catch (MailException $exception) {
            error_log('Password reset email delivery failed: ' . $exception->getMessage());
            $statement = $this->database->prepare(
                'DELETE FROM password_reset_tokens WHERE token_hash = ?'
            );
            $statement->execute([$tokenHash]);
        }

        return ['message' => self::GENERIC_REQUEST_MESSAGE];
    }

    public function confirmPasswordReset(string $token, string $password): void
    {
        if (!preg_match('/\A[a-f0-9]{64}\z/', $token)) {
            throw new InvalidArgumentException('El enlace de recuperación no es válido o ya venció.');
        }

        if (strlen($password) < 12 || strlen($password) > 72) {
            throw new InvalidArgumentException('La contraseña debe tener entre 12 y 72 bytes.');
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
            while ($statement->nextRowset()) {
            }
            $statement->closeCursor();

            $statement = $this->database->prepare(
                'UPDATE password_reset_tokens SET usado_en = NOW()
                 WHERE id_token = ? AND usado_en IS NULL'
            );
            $statement->execute([$reset['id_token']]);

            if ($statement->rowCount() !== 1) {
                throw new RuntimeException('No se pudo consumir el token de recuperación.');
            }

            $this->database->commit();
        } catch (PDOException $exception) {
            if ($this->database->inTransaction()) {
                $this->database->rollBack();
            }
            throw $exception;
        } catch (InvalidArgumentException $exception) {
            if ($this->database->inTransaction()) {
                $this->database->rollBack();
            }
            throw $exception;
        } catch (RuntimeException $exception) {
            if ($this->database->inTransaction()) {
                $this->database->rollBack();
            }
            throw $exception;
        }
    }

    private function smtpConfiguration(): array
    {
        $keys = [
            'SMTP_HOST',
            'SMTP_PORT',
            'SMTP_USER',
            'SMTP_PASSWORD',
            'SMTP_ENCRYPTION',
            'SMTP_FROM_EMAIL',
            'SMTP_FROM_NAME',
            'APP_BASE_URL',
        ];
        $configuration = [];

        foreach ($keys as $key) {
            $value = app_env($key);
            if ($value === null || trim($value) === '') {
                throw new RuntimeException('La configuración SMTP no está completa.');
            }
            $configuration[$key] = $value;
        }

        if (!filter_var($configuration['SMTP_FROM_EMAIL'], FILTER_VALIDATE_EMAIL)
            || !filter_var($configuration['APP_BASE_URL'], FILTER_VALIDATE_URL)) {
            throw new RuntimeException('La configuración SMTP o la URL de la aplicación no es válida.');
        }

        if (!in_array($configuration['SMTP_ENCRYPTION'], ['tls', 'ssl'], true)) {
            throw new RuntimeException('SMTP_ENCRYPTION debe ser tls o ssl.');
        }

        $port = filter_var($configuration['SMTP_PORT'], FILTER_VALIDATE_INT, [
            'options' => ['min_range' => 1, 'max_range' => 65535],
        ]);
        if ($port === false) {
            throw new RuntimeException('SMTP_PORT no es válido.');
        }

        return [
            'host' => $configuration['SMTP_HOST'],
            'port' => $port,
            'username' => $configuration['SMTP_USER'],
            'password' => $configuration['SMTP_PASSWORD'],
            'encryption' => $configuration['SMTP_ENCRYPTION'],
            'from_email' => $configuration['SMTP_FROM_EMAIL'],
            'from_name' => $configuration['SMTP_FROM_NAME'],
            'base_url' => rtrim($configuration['APP_BASE_URL'], '/'),
        ];
    }

    private function sendResetEmail(array $smtp, array $account, string $token): void
    {
        $url = $smtp['base_url']
            . '/frontend/views/auth/reset-password.html?token='
            . rawurlencode($token);

        $mailer = new PHPMailer(true);
        $mailer->isSMTP();
        $mailer->Host = $smtp['host'];
        $mailer->SMTPAuth = true;
        $mailer->Username = $smtp['username'];
        $mailer->Password = $smtp['password'];
        $mailer->Port = $smtp['port'];
        $mailer->SMTPSecure = $smtp['encryption'] === 'ssl'
            ? PHPMailer::ENCRYPTION_SMTPS
            : PHPMailer::ENCRYPTION_STARTTLS;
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
    }
}