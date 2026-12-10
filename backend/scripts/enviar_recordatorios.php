<?php
declare(strict_types=1);

/**
 * Script CLI para enviar recordatorios de citas próximas (2 h y 24 h) por correo SMTP.
 * Uso: php backend/scripts/enviar_recordatorios.php
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Este script solo puede ejecutarse desde consola (CLI).');
}

require_once dirname(__DIR__) . '/config/database.php';
require_once dirname(__DIR__) . '/helpers/reminders.php';

try {
    $db = database_connection();
    $resultado = enviar_recordatorios_proximos($db);

    echo '[' . date('Y-m-d H:i:s') . '] ' . $resultado['message'] . PHP_EOL;
    echo "Pendientes detectados: {$resultado['total_pendientes']} | Enviados: {$resultado['enviados']} | Omitidos (sin email/preferencia): {$resultado['omitidos_sin_email']}" . PHP_EOL;

    foreach ($resultado['detalle'] as $item) {
        echo "  - Cita #{$item['id_cita']} -> {$item['email']} ({$item['ventana']}) [{$item['estado']}]" . PHP_EOL;
    }

    foreach ($resultado['errores'] as $error) {
        fwrite(STDERR, "  [ERROR] {$error}" . PHP_EOL);
    }

    exit($resultado['errores'] ? 1 : 0);
} catch (Throwable $exception) {
    fwrite(STDERR, '[ERROR] ' . $exception->getMessage() . PHP_EOL);
    exit(1);
}
