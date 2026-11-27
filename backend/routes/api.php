<?php
declare(strict_types=1);

use PHPMailer\PHPMailer\Exception as MailException;

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: no-referrer');

function api_response(int $status, array $payload): void
{
    http_response_code($status);
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    api_response(405, ['message' => 'Método no permitido.']);
}

$action = $_GET['action'] ?? '';
if (!in_array($action, ['password-reset-request', 'password-reset-confirm'], true)) {
    api_response(404, ['message' => 'La operación solicitada no existe.']);
}

$rawBody = file_get_contents('php://input');
if ($rawBody === false || strlen($rawBody) > 16384) {
    api_response(400, ['message' => 'La solicitud no es válida.']);
}

try {
    $payload = json_decode($rawBody, true, 512, JSON_THROW_ON_ERROR);
} catch (JsonException $exception) {
    api_response(400, ['message' => 'La solicitud no es válida.']);
}

if (!is_array($payload)) {
    api_response(400, ['message' => 'La solicitud no es válida.']);
}

try {
    require_once dirname(__DIR__) . '/config/database.php';
    require_once dirname(__DIR__) . '/controllers/AuthController.php';
    $controller = new AuthController(database_connection());

    if ($action === 'password-reset-request') {
        if (!isset($payload['email']) || !is_string($payload['email'])) {
            api_response(400, ['message' => 'Ingresa un correo electrónico válido.']);
        }
        api_response(200, $controller->requestPasswordReset($payload['email']));
    }

    if (!isset($payload['token'], $payload['password'])
        || !is_string($payload['token'])
        || !is_string($payload['password'])) {
        api_response(400, ['message' => 'El enlace o la contraseña no son válidos.']);
    }

    $controller->confirmPasswordReset($payload['token'], $payload['password']);
    api_response(200, ['message' => 'La contraseña se restableció correctamente.']);
} catch (InvalidArgumentException $exception) {
    api_response(400, ['message' => $exception->getMessage()]);
} catch (PDOException $exception) {
    error_log('Password recovery database error: ' . $exception->getMessage());
    api_response(500, ['message' => 'No se pudo completar la solicitud. Inténtalo más tarde.']);
} catch (MailException $exception) {
    error_log('Password recovery mail error: ' . $exception->getMessage());
    api_response(503, ['message' => 'No se pudo enviar el correo. Inténtalo más tarde.']);
} catch (RuntimeException $exception) {
    error_log('Password recovery configuration error: ' . $exception->getMessage());
    api_response(503, ['message' => 'El servicio no está disponible. Inténtalo más tarde.']);
}