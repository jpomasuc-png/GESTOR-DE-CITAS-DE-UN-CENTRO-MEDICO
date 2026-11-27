<?php
declare(strict_types=1);

use Dotenv\Dotenv;
use Dotenv\Exception\InvalidFileException;

require_once dirname(__DIR__, 2) . '/vendor/autoload.php';

try {
    Dotenv::createImmutable(dirname(__DIR__, 2))->safeLoad();
} catch (InvalidFileException $exception) {
    error_log('Environment configuration file parse error: ' . $exception->getMessage());
    throw new RuntimeException('La configuración local no es válida.', 0, $exception);
}

function app_env(string $key): ?string
{
    if (array_key_exists($key, $_ENV)) {
        return (string) $_ENV[$key];
    }

    if (array_key_exists($key, $_SERVER)) {
        return (string) $_SERVER[$key];
    }

    $value = getenv($key);
    return $value === false ? null : $value;
}

function database_connection(): PDO
{
    $required = ['DB_HOST', 'DB_PORT', 'DB_NAME', 'DB_USER', 'DB_PASSWORD'];
    $configuration = [];
    foreach ($required as $key) {
        $value = app_env($key);
        if ($value === null) {
            throw new RuntimeException('Falta configurar la conexion a la base de datos.');
        }
        $configuration[$key] = $value;
    }

    $dsn = sprintf(
        'mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4',
        $configuration['DB_HOST'],
        $configuration['DB_PORT'],
        $configuration['DB_NAME']
    );

    return new PDO($dsn, $configuration['DB_USER'], $configuration['DB_PASSWORD'], [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);
}