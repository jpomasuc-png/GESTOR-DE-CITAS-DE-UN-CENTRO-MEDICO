<?php
declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: no-referrer');

require_once dirname(__DIR__) . '/config/database.php';
require_once dirname(__DIR__) . '/helpers/functions.php';
require_once dirname(__DIR__) . '/helpers/mailer.php';
require_once dirname(__DIR__) . '/helpers/reminders.php';
require_once dirname(__DIR__) . '/middlewares/AuthMiddleware.php';
require_once dirname(__DIR__) . '/models/Usuario.php';
require_once dirname(__DIR__) . '/models/Paciente.php';
require_once dirname(__DIR__) . '/models/Medico.php';
require_once dirname(__DIR__) . '/models/Cita.php';
require_once dirname(__DIR__) . '/controllers/AuthController.php';
require_once dirname(__DIR__) . '/controllers/PacienteController.php';
require_once dirname(__DIR__) . '/controllers/MedicoController.php';
require_once dirname(__DIR__) . '/controllers/CitaController.php';

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$action = trim((string) ($_GET['action'] ?? ''));

if ($action === '') {
    api_response(400, ['message' => 'No se especificó la operación solicitada.']);
}

try {
    $db = database_connection();
    $auth = new AuthController($db);
    $paciente = new PacienteController($db);
    $medico = new MedicoController($db);
    $cita = new CitaController($db);

    if ($method === 'GET') {
        switch ($action) {
            case 'me':
                api_response(200, $auth->me());
            case 'especialidades':
                api_response(200, $cita->especialidades());
            case 'medicos':
                api_response(200, $cita->medicos());
            case 'horarios-disponibles':
                api_response(200, $cita->horariosDisponibles());

            // Paciente
            case 'paciente-dashboard':
                api_response(200, $paciente->dashboard());
            case 'paciente-citas':
                api_response(200, $cita->listarPaciente());
            case 'paciente-perfil':
                api_response(200, $paciente->perfil());
            case 'paciente-notificaciones':
                api_response(200, $paciente->notificaciones());

            // Médico
            case 'medico-dashboard':
                api_response(200, $medico->dashboard());
            case 'medico-agenda':
                api_response(200, $medico->agenda());
            case 'medico-citas':
                api_response(200, $medico->citas());
            case 'medico-pacientes':
                api_response(200, $medico->pacientes());
            case 'medico-perfil':
                api_response(200, $medico->perfil());

            // Admin
            case 'admin-dashboard':
                api_response(200, $cita->adminDashboard());
            case 'admin-citas':
                api_response(200, $cita->adminCitas());
            case 'admin-pacientes':
                api_response(200, $cita->adminPacientes());
            case 'admin-medicos':
                api_response(200, $cita->adminMedicos());
            case 'admin-reportes':
                api_response(200, $cita->adminReportes());

            default:
                api_response(404, ['message' => 'La operación solicitada no existe.']);
        }
    }

    if ($method === 'POST') {
        $payload = get_json_body();

        switch ($action) {
            // Autenticación y recuperación
            case 'login':
                api_response(200, $auth->login($payload));
            case 'register':
                api_response(201, $auth->register($payload));
            case 'logout':
                api_response(200, $auth->logout());
            case 'password-reset-request':
                if (!isset($payload['email']) || !is_string($payload['email'])) {
                    api_response(400, ['message' => 'Ingresa un correo electrónico válido.']);
                }
                api_response(200, $auth->requestPasswordReset($payload['email']));
            case 'password-reset-confirm':
                if (!isset($payload['token'], $payload['password'])
                    || !is_string($payload['token'])
                    || !is_string($payload['password'])) {
                    api_response(400, ['message' => 'El enlace o la contraseña no son válidos.']);
                }
                $auth->confirmPasswordReset($payload['token'], $payload['password']);
                api_response(200, ['message' => 'La contraseña se restableció correctamente.']);

            // Paciente
            case 'paciente-perfil-actualizar':
                api_response(200, $paciente->actualizarPerfil($payload));
            case 'paciente-notificaciones-preferencias':
                api_response(200, $paciente->actualizarPreferencias($payload));

            // Citas (compartidas por roles autorizados)
            case 'cita-crear':
                api_response(201, $cita->crear($payload));
            case 'cita-cancelar':
                api_response(200, $cita->cancelar($payload));
            case 'cita-reprogramar':
                api_response(200, $cita->reprogramar($payload));
            case 'cita-atender':
                api_response(200, $cita->atender($payload));

            // Médico
            case 'medico-perfil-actualizar':
                api_response(200, $medico->actualizarPerfil($payload));
            case 'medico-horario-guardar':
                api_response(200, $medico->guardarHorario($payload));
            case 'medico-bloquear-fecha':
                api_response(201, $medico->bloquearFecha($payload));
            case 'medico-eliminar-excepcion':
                api_response(200, $medico->eliminarExcepcion($payload));

            // Admin
            case 'admin-cita-estado':
                api_response(200, $cita->adminCambiarEstado($payload));
            case 'admin-usuario-estado':
                api_response(200, $cita->adminCambiarEstadoUsuario($payload));
            case 'admin-medico-crear':
                api_response(201, $cita->adminCrearMedico($payload));
            case 'admin-enviar-recordatorios':
                api_response(200, $cita->adminEnviarRecordatorios());

            default:
                api_response(404, ['message' => 'La operación solicitada no existe.']);
        }
    }

    api_response(405, ['message' => 'Método no permitido.']);
} catch (InvalidArgumentException $exception) {
    api_response(400, ['message' => $exception->getMessage()]);
} catch (PDOException $exception) {
    error_log('Database error [' . $action . ']: ' . $exception->getMessage());
    $sqlState = $exception->errorInfo[0] ?? '';
    $driverCode = (int) ($exception->errorInfo[1] ?? 0);
    $status = ($sqlState === '45000' || $driverCode === 1062 || $driverCode === 4025) ? 400 : 500;
    api_response($status, ['message' => db_error_message($exception)]);
} catch (RuntimeException $exception) {
    error_log('Runtime error [' . $action . ']: ' . $exception->getMessage());
    api_response(503, ['message' => $exception->getMessage()]);
} catch (Throwable $exception) {
    error_log('Unexpected error [' . $action . ']: ' . $exception->getMessage());
    api_response(500, ['message' => 'Ocurrió un error inesperado. Inténtalo más tarde.']);
}
