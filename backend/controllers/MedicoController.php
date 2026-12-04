<?php
declare(strict_types=1);

final class MedicoController
{
    private Medico $medicoModel;
    private Cita $citaModel;

    public function __construct(PDO $db)
    {
        $this->medicoModel = new Medico($db);
        $this->citaModel = new Cita($db);
    }

    public function dashboard(): array
    {
        $user = AuthMiddleware::requireAuth('medico');
        $idMedico = (int) $user['id_medico'];

        return [
            'user' => $user,
            'perfil' => $this->medicoModel->getPerfil($idMedico),
            'metricas' => $this->medicoModel->getDashboardMetrics($idMedico),
            'agenda_hoy' => $this->citaModel->listByMedico($idMedico, true),
        ];
    }

    public function agenda(): array
    {
        $user = AuthMiddleware::requireAuth('medico');
        return [
            'citas' => $this->citaModel->listByMedico((int) $user['id_medico'], true),
        ];
    }

    public function citas(): array
    {
        $user = AuthMiddleware::requireAuth('medico');
        return [
            'citas' => $this->citaModel->listByMedico((int) $user['id_medico'], false),
        ];
    }

    public function pacientes(): array
    {
        $user = AuthMiddleware::requireAuth('medico');
        return [
            'pacientes' => $this->medicoModel->listPacientes((int) $user['id_medico']),
        ];
    }

    public function perfil(): array
    {
        $user = AuthMiddleware::requireAuth('medico');
        return [
            'perfil' => $this->medicoModel->getPerfil((int) $user['id_medico']),
            'especialidades' => $this->medicoModel->listEspecialidades(),
        ];
    }

    public function actualizarPerfil(array $payload): array
    {
        $user = AuthMiddleware::requireAuth('medico');
        $idMedico = (int) $user['id_medico'];
        $actual = $this->medicoModel->getPerfil($idMedico);

        $telefono = trim((string) ($payload['telefono'] ?? ($actual['telefono'] ?? '')));
        $idEspecialidad = (int) ($payload['id_especialidad'] ?? ($actual['id_especialidad'] ?? 0));
        $consultorio = trim((string) ($payload['consultorio'] ?? ($actual['consultorio'] ?? '')));
        $duracion = (int) ($payload['duracion_consulta_min'] ?? ($actual['duracion_consulta_min'] ?? 30));

        if ($idEspecialidad <= 0 || $consultorio === '' || $duracion <= 0) {
            throw new InvalidArgumentException('Especialidad, consultorio y duración son obligatorios.');
        }

        $this->medicoModel->updatePerfil($idMedico, $telefono, $idEspecialidad, $consultorio, $duracion);

        return [
            'message' => 'Perfil profesional actualizado correctamente.',
            'perfil' => $this->medicoModel->getPerfil($idMedico),
        ];
    }

    public function guardarHorario(array $payload): array
    {
        $user = AuthMiddleware::requireAuth('medico');
        $idMedico = (int) $user['id_medico'];

        $diaSemana = (int) ($payload['dia_semana'] ?? 0);
        $horaInicio = trim((string) ($payload['hora_inicio'] ?? ''));
        $horaFin = trim((string) ($payload['hora_fin'] ?? ''));

        if ($diaSemana < 1 || $diaSemana > 7 || $horaInicio === '' || $horaFin === '') {
            throw new InvalidArgumentException('Selecciona un día y un rango de horas válido.');
        }

        $this->medicoModel->saveHorarioRegular($idMedico, $diaSemana, $horaInicio, $horaFin);

        return [
            'message' => 'Horario guardado correctamente.',
            'horarios' => $this->medicoModel->listHorarios($idMedico),
        ];
    }

    public function bloquearFecha(array $payload): array
    {
        $user = AuthMiddleware::requireAuth('medico');
        $idMedico = (int) $user['id_medico'];

        $fecha = trim((string) ($payload['fecha'] ?? ''));
        $horaInicio = trim((string) ($payload['hora_inicio'] ?? ''));
        $horaFin = trim((string) ($payload['hora_fin'] ?? ''));
        $motivo = trim((string) ($payload['motivo'] ?? 'Bloqueo de agenda'));

        if ($fecha === '' || $horaInicio === '' || $horaFin === '') {
            throw new InvalidArgumentException('Fecha, hora de inicio y hora de fin son obligatorios.');
        }

        $this->medicoModel->bloquearFecha($idMedico, $fecha, $horaInicio, $horaFin, $motivo);

        return [
            'message' => 'Bloqueo registrado correctamente.',
            'horarios' => $this->medicoModel->listHorarios($idMedico),
        ];
    }

    public function eliminarExcepcion(array $payload): array
    {
        $user = AuthMiddleware::requireAuth('medico');
        $idMedico = (int) $user['id_medico'];
        $idHorario = (int) ($payload['id_horario'] ?? 0);

        if ($idHorario <= 0) {
            throw new InvalidArgumentException('Identificador de excepción no válido.');
        }

        $this->medicoModel->eliminarExcepcion($idHorario, $idMedico);

        return [
            'message' => 'Excepción eliminada correctamente.',
            'horarios' => $this->medicoModel->listHorarios($idMedico),
        ];
    }
}
