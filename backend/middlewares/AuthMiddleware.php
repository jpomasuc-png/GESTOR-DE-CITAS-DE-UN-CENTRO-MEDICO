<?php
declare(strict_types=1);

final class AuthMiddleware
{
    public static function startSession(): void
    {
        if (session_status() === PHP_SESSION_NONE) {
            session_set_cookie_params([
                'path' => '/',
                'httponly' => true,
                'samesite' => 'Lax',
            ]);
            session_start();
        }
    }

    public static function loginUser(array $user): void
    {
        self::startSession();
        session_regenerate_id(true);
        $_SESSION['user'] = [
            'id_usuario' => (int) $user['id_usuario'],
            'nombre' => (string) $user['nombre'],
            'email' => (string) $user['email'],
            'rol' => (string) $user['rol'],
            'id_paciente' => isset($user['id_paciente']) ? (int) $user['id_paciente'] : null,
            'id_medico' => isset($user['id_medico']) ? (int) $user['id_medico'] : null,
        ];
    }

    public static function updateSessionUser(array $fields): void
    {
        self::startSession();
        if (!isset($_SESSION['user']) || !is_array($_SESSION['user'])) {
            return;
        }
        foreach ($fields as $key => $value) {
            if (array_key_exists($key, $_SESSION['user'])) {
                $_SESSION['user'][$key] = $value;
            }
        }
    }

    public static function logout(): void
    {
        self::startSession();
        $_SESSION = [];
        if (ini_get('session.use_cookies')) {
            $params = session_get_cookie_params();
            setcookie(session_name(), '', time() - 42000, $params['path'], $params['domain'], $params['secure'], $params['httponly']);
        }
        session_destroy();
    }

    public static function currentUser(): ?array
    {
        self::startSession();
        if (!isset($_SESSION['user']) || !is_array($_SESSION['user'])) {
            return null;
        }
        return $_SESSION['user'];
    }

    public static function requireAuth(?string $role = null): array
    {
        $user = self::currentUser();
        if ($user === null) {
            api_response(401, ['message' => 'Debes iniciar sesión para continuar.']);
        }

        if ($role !== null && $user['rol'] !== $role) {
            api_response(403, ['message' => 'No tienes permisos para realizar esta acción.']);
        }

        return $user;
    }
}
