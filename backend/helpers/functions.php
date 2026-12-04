<?php
declare(strict_types=1);

function api_response(int $status, array $payload): void
{
    http_response_code($status);
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

function get_json_body(): array
{
    $rawBody = file_get_contents('php://input');
    if ($rawBody === false || trim($rawBody) === '') {
        return [];
    }
    if (strlen($rawBody) > 65536) {
        throw new InvalidArgumentException('La solicitud es demasiado grande.');
    }

    try {
        $payload = json_decode($rawBody, true, 512, JSON_THROW_ON_ERROR);
    } catch (JsonException $e) {
        throw new InvalidArgumentException('El cuerpo de la solicitud no es un JSON válido.');
    }

    if (!is_array($payload)) {
        throw new InvalidArgumentException('La solicitud no es válida.');
    }

    return $payload;
}

function drain_statement(PDOStatement $statement): void
{
    try {
        while ($statement->nextRowset()) {
        }
    } catch (PDOException $e) {
        // Ignorar si el driver no tiene más conjuntos de resultados.
    }
    $statement->closeCursor();
}

function db_error_message(PDOException $exception): string
{
    $sqlState = $exception->errorInfo[0] ?? $exception->getCode();
    $driverCode = (int) ($exception->errorInfo[1] ?? 0);
    $driverMessage = (string) ($exception->errorInfo[2] ?? $exception->getMessage());

    if ($sqlState === '45000') {
        return preg_replace('/^ERROR:\s*/i', '', trim($driverMessage)) ?: 'Operación no permitida.';
    }

    if ($driverCode === 1062) {
        if (stripos($driverMessage, 'email') !== false) {
            return 'Ya existe una cuenta registrada con ese correo electrónico.';
        }
        if (stripos($driverMessage, 'dni') !== false) {
            return 'Ya existe una cuenta registrada con ese DNI.';
        }
        if (stripos($driverMessage, 'uq_citas_reserva_activa') !== false) {
            return 'El médico ya tiene una cita reservada en esa fecha y hora.';
        }
        return 'El registro ya existe en el sistema.';
    }

    if ($driverCode === 4025) {
        if (stripos($driverMessage, 'chk_usuarios_dni') !== false) {
            return 'El DNI debe tener entre 6 y 20 caracteres.';
        }
        if (stripos($driverMessage, 'chk_usuarios_telefono') !== false) {
            return 'El teléfono debe tener entre 6 y 20 caracteres.';
        }
        if (stripos($driverMessage, 'chk_paciente_tipo_sangre') !== false) {
            return 'El tipo de sangre no es válido.';
        }
        if (stripos($driverMessage, 'chk_horario_rango') !== false) {
            return 'La hora de inicio debe ser menor que la hora de fin.';
        }
        return 'Uno de los datos ingresados no cumple las validaciones de la base de datos.';
    }

    return 'No se pudo completar la operación en la base de datos.';
}

function normalize_time(string $time): string
{
    $trimmed = trim($time);
    if (preg_match('/^\d{2}:\d{2}$/', $trimmed)) {
        return $trimmed . ':00';
    }
    return $trimmed;
}
