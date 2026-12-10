<?php
declare(strict_types=1);

final class CitaController
{
    private PDO $db;
    private Cita $citaModel;
    private Medico $medicoModel;
    private Paciente $pacienteModel;
    private Usuario $usuarioModel;

    public function __construct(PDO $db)
    {
        $this->db = $db;
        $this->citaModel = new Cita($db);
        $this->medicoModel = new Medico($db);
        $this->pacienteModel = new Paciente($db);
        $this->usuarioModel = new Usuario($db);
    }

    public function especialidades(): array
    {
        AuthMiddleware::requireAuth();
        return ['especialidades' => $this->medicoModel->listEspecialidades()];
    }

    public function medicos(): array
    {
        AuthMiddleware::requireAuth();
        $idEsp = isset($_GET['id_especialidad']) && $_GET['id_especialidad'] !== ''
            ? (int) $_GET['id_especialidad']
            : null;
        return ['medicos' => $this->medicoModel->listMedicos($idEsp, true)];
    }

    public function horariosDisponibles(): array
    {
        AuthMiddleware::requireAuth();
        $idMedico = (int) ($_GET['id_medico'] ?? 0);
        $fecha = trim((string) ($_GET['fecha'] ?? ''));

        if ($idMedico <= 0 || $fecha === '') {
            throw new InvalidArgumentException('Selecciona un médico y una fecha.');
        }

        return [
            'horarios' => $this->citaModel->getHorariosDisponibles($idMedico, $fecha),
        ];
    }

    public function listarPaciente(): array
    {
        $user = AuthMiddleware::requireAuth('paciente');
        return ['citas' => $this->citaModel->listByPaciente((int) $user['id_paciente'])];
    }

    public function crear(array $payload): array
    {
        $user = AuthMiddleware::requireAuth('paciente');
        $idMedico = (int) ($payload['id_medico'] ?? 0);
        $fecha = trim((string) ($payload['fecha'] ?? ''));
        $hora = trim((string) ($payload['hora'] ?? ''));
        $motivo = trim((string) ($payload['motivo'] ?? ''));

        if ($idMedico <= 0 || $fecha === '' || $hora === '' || $motivo === '') {
            throw new InvalidArgumentException('Completa médico, fecha, hora y motivo de consulta.');
        }

        $this->citaModel->registrar((int) $user['id_paciente'], $idMedico, $fecha, $hora, $motivo);
        return ['message' => 'Cita reservada exitosamente.'];
    }

    public function cancelar(array $payload): array
    {
        $user = AuthMiddleware::requireAuth();
        $idCita = (int) ($payload['id_cita'] ?? 0);
        $motivo = isset($payload['motivo']) ? trim((string) $payload['motivo']) : 'Cancelada por el usuario';

        if ($idCita <= 0) {
            throw new InvalidArgumentException('Cita no válida.');
        }

        $this->citaModel->cancelar($idCita, (int) $user['id_usuario'], $motivo);
        return ['message' => 'Cita cancelada correctamente.'];
    }

    public function reprogramar(array $payload): array
    {
        $user = AuthMiddleware::requireAuth();
        $idCita = (int) ($payload['id_cita'] ?? 0);
        $nuevaFecha = trim((string) ($payload['fecha'] ?? ''));
        $nuevaHora = trim((string) ($payload['hora'] ?? ''));
        $motivo = isset($payload['motivo']) ? trim((string) $payload['motivo']) : 'Reprogramada por el usuario';

        if ($idCita <= 0 || $nuevaFecha === '' || $nuevaHora === '') {
            throw new InvalidArgumentException('Debes indicar la nueva fecha y hora.');
        }

        $this->citaModel->reprogramar($idCita, $nuevaFecha, $nuevaHora, (int) $user['id_usuario'], $motivo);
        return ['message' => 'Cita reprogramada correctamente.'];
    }

    public function atender(array $payload): array
    {
        $user = AuthMiddleware::requireAuth('medico');
        $idCita = (int) ($payload['id_cita'] ?? 0);
        $estado = trim((string) ($payload['estado'] ?? ''));
        $notas = isset($payload['notas_medico']) ? (string) $payload['notas_medico'] : null;

        if ($idCita <= 0 || !in_array($estado, ['en_curso', 'completada'], true)) {
            throw new InvalidArgumentException('Datos de atención no válidos.');
        }

        $this->citaModel->atender($idCita, (int) $user['id_medico'], $notas, $estado);
        return [
            'message' => $estado === 'en_curso' ? 'Consulta iniciada.' : 'Consulta marcada como completada.',
        ];
    }

    // ─────────────────────────────────────────────────────────────
    // Endpoints de Administrador
    // ─────────────────────────────────────────────────────────────

    public function adminDashboard(): array
    {
        AuthMiddleware::requireAuth('admin');
        return $this->citaModel->getDashboardAdmin();
    }

    public function adminCitas(): array
    {
        AuthMiddleware::requireAuth('admin');
        $estado = isset($_GET['estado']) ? trim((string) $_GET['estado']) : null;
        return ['citas' => $this->citaModel->listAdmin($estado)];
    }

    public function adminCambiarEstado(array $payload): array
    {
        $user = AuthMiddleware::requireAuth('admin');
        $idCita = (int) ($payload['id_cita'] ?? 0);
        $nuevoEstado = trim((string) ($payload['estado'] ?? ''));
        $motivo = isset($payload['motivo']) ? trim((string) $payload['motivo']) : 'Actualización administrativa';
        $observacion = isset($payload['observacion']) ? trim((string) $payload['observacion']) : null;

        $validos = ['programada', 'confirmada', 'en_curso', 'completada', 'cancelada', 'reprogramada', 'no_asistio'];
        if ($idCita <= 0 || !in_array($nuevoEstado, $validos, true)) {
            throw new InvalidArgumentException('Cita o estado no válido.');
        }

        $this->citaModel->adminCambiarEstado($idCita, $nuevoEstado, (int) $user['id_usuario'], $motivo, $observacion);
        return ['message' => 'Estado de la cita actualizado correctamente.'];
    }

    public function adminPacientes(): array
    {
        AuthMiddleware::requireAuth('admin');
        return ['pacientes' => $this->pacienteModel->listAllAdmin()];
    }

    public function adminMedicos(): array
    {
        AuthMiddleware::requireAuth('admin');
        return [
            'medicos' => $this->medicoModel->listMedicosAdmin(),
            'especialidades' => $this->medicoModel->listEspecialidades(),
        ];
    }

    public function adminCrearMedico(array $payload): array
    {
        AuthMiddleware::requireAuth('admin');

        $nombre = trim((string) ($payload['nombre'] ?? ''));
        $email = strtolower(trim((string) ($payload['email'] ?? '')));
        $dni = trim((string) ($payload['dni'] ?? ''));
        $telefono = trim((string) ($payload['telefono'] ?? ''));
        $idEspecialidad = (int) ($payload['id_especialidad'] ?? 0);
        $consultorio = trim((string) ($payload['consultorio'] ?? 'Consultorio 101'));
        $duracion = (int) ($payload['duracion_consulta_min'] ?? 30);
        $password = trim((string) ($payload['password'] ?? 'password'));
        $horaInicio = trim((string) ($payload['hora_inicio'] ?? '08:00'));
        $horaFin = trim((string) ($payload['hora_fin'] ?? '16:00'));
        $dias = is_array($payload['dias'] ?? null) ? $payload['dias'] : [2, 3, 4, 5, 6];

        if ($nombre === '' || $email === '' || $dni === '' || $idEspecialidad <= 0 || $consultorio === '') {
            throw new InvalidArgumentException('Completa nombre, correo, DNI, especialidad y consultorio.');
        }

        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new InvalidArgumentException('Ingresa un correo electrónico válido.');
        }

        if (strlen($dni) < 6 || strlen($dni) > 20) {
            throw new InvalidArgumentException('El DNI debe tener entre 6 y 20 caracteres.');
        }

        if (strlen($password) < 6) {
            throw new InvalidArgumentException('La contraseña inicial debe tener al menos 6 caracteres.');
        }

        $passwordHash = password_hash($password, PASSWORD_DEFAULT);
        $idMedico = $this->medicoModel->registerMedico(
            $nombre,
            $email,
            $passwordHash,
            $telefono,
            $dni,
            $idEspecialidad,
            $consultorio,
            $duracion > 0 ? $duracion : 30,
            $dias,
            $horaInicio,
            $horaFin
        );

        return [
            'message' => 'Médico registrado correctamente.',
            'id_medico' => $idMedico,
        ];
    }

    public function adminCambiarEstadoUsuario(array $payload): array
    {
        AuthMiddleware::requireAuth('admin');
        $idUsuario = (int) ($payload['id_usuario'] ?? 0);
        $activo = isset($payload['activo']) ? (int) $payload['activo'] : -1;

        if ($idUsuario <= 0 || !in_array($activo, [0, 1], true)) {
            throw new InvalidArgumentException('Datos de usuario o estado no válidos.');
        }

        $this->usuarioModel->cambiarEstado($idUsuario, $activo);
        return [
            'message' => $activo === 1 ? 'Usuario activado correctamente.' : 'Usuario desactivado correctamente.',
        ];
    }

    public function adminReportes(): array
    {
        AuthMiddleware::requireAuth('admin');
        $fechaInicio = isset($_GET['fecha_inicio']) ? trim((string) $_GET['fecha_inicio']) : null;
        $fechaFin = isset($_GET['fecha_fin']) ? trim((string) $_GET['fecha_fin']) : null;
        return $this->citaModel->getReportesAdmin($fechaInicio, $fechaFin);
    }

    public function adminEnviarRecordatorios(): array
    {
        AuthMiddleware::requireAuth('admin');
        return enviar_recordatorios_proximos($this->db);
    }
}
