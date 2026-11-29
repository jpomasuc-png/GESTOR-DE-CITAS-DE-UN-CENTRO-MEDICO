<?php
declare(strict_types=1);

final class Medico
{
    private PDO $db;

    public function __construct(PDO $db)
    {
        $this->db = $db;
    }

    public function listEspecialidades(): array
    {
        $stmt = $this->db->query('CALL sp_listar_especialidades()');
        $rows = $stmt->fetchAll();
        drain_statement($stmt);
        return $rows;
    }

    public function listMedicos(?int $idEspecialidad = null, bool $soloActivos = true): array
    {
        $stmt = $this->db->prepare('CALL sp_listar_medicos(?, ?)');
        $stmt->execute([$idEspecialidad, $soloActivos ? 1 : 0]);
        $rows = $stmt->fetchAll();
        drain_statement($stmt);
        return $rows;
    }

    public function listMedicosAdmin(): array
    {
        $stmt = $this->db->query(
            'SELECT
                m.id_medico,
                u.id_usuario,
                u.nombre AS nombre_medico,
                u.email,
                u.telefono,
                u.dni,
                u.activo,
                e.id_especialidad,
                e.nombre AS especialidad,
                m.consultorio,
                m.duracion_consulta_min,
                (SELECT COUNT(*) FROM citas c WHERE c.id_medico = m.id_medico) AS total_citas,
                (SELECT COUNT(*) FROM citas c2 WHERE c2.id_medico = m.id_medico AND c2.fecha = CURDATE() AND c2.estado IN (\'programada\',\'confirmada\',\'en_curso\',\'reprogramada\')) AS citas_hoy,
                GROUP_CONCAT(
                    CASE WHEN hm.tipo = \'regular\' AND hm.activo = 1 THEN
                        CONCAT(
                            ELT(hm.dia_semana, \'Dom\', \'Lun\', \'Mar\', \'Mié\', \'Jue\', \'Vie\', \'Sáb\'),
                            \' \', TIME_FORMAT(hm.hora_inicio, \'%H:%i\'), \'-\', TIME_FORMAT(hm.hora_fin, \'%H:%i\')
                        )
                    END
                    ORDER BY hm.dia_semana SEPARATOR \'; \'
                ) AS horarios
             FROM medicos m
             INNER JOIN usuarios u ON u.id_usuario = m.id_usuario
             INNER JOIN especialidades e ON e.id_especialidad = m.id_especialidad
             LEFT JOIN horarios_medicos hm ON hm.id_medico = m.id_medico
             GROUP BY m.id_medico, u.id_usuario, u.nombre, u.email, u.telefono, u.dni, u.activo,
                      e.id_especialidad, e.nombre, m.consultorio, m.duracion_consulta_min
             ORDER BY u.nombre ASC'
        );
        return $stmt->fetchAll();
    }

    public function getDashboardMetrics(int $idMedico): array
    {
        $stmt = $this->db->prepare('CALL sp_obtener_metricas_dashboard_medico(?)');
        $stmt->execute([$idMedico]);
        $row = $stmt->fetch() ?: [
            'citas_hoy' => 0,
            'citas_en_curso' => 0,
            'citas_proximas' => 0,
            'total_pacientes_atendidos' => 0,
        ];
        drain_statement($stmt);

        $stmtTotalPac = $this->db->prepare('SELECT COUNT(DISTINCT id_paciente) FROM citas WHERE id_medico = ?');
        $stmtTotalPac->execute([$idMedico]);
        $totalPacientes = (int) $stmtTotalPac->fetchColumn();

        return [
            'citas_hoy' => (int) $row['citas_hoy'] + (int) $row['citas_en_curso'],
            'citas_en_curso' => (int) $row['citas_en_curso'],
            'citas_proximas' => (int) $row['citas_proximas'],
            'total_pacientes' => $totalPacientes,
            'total_pacientes_atendidos' => (int) $row['total_pacientes_atendidos'],
        ];
    }

    public function getPerfil(int $idMedico): ?array
    {
        $stmt = $this->db->prepare('SELECT fn_obtener_perfil_medico_json(?) AS perfil');
        $stmt->execute([$idMedico]);
        $json = $stmt->fetchColumn();
        if (!$json) {
            return null;
        }
        $perfil = json_decode((string) $json, true);
        if (!is_array($perfil)) {
            return null;
        }

        $stmtExtra = $this->db->prepare('SELECT consultorio, duracion_consulta_min FROM medicos WHERE id_medico = ?');
        $stmtExtra->execute([$idMedico]);
        $extra = $stmtExtra->fetch() ?: [];
        $perfil['consultorio'] = $extra['consultorio'] ?? '';
        $perfil['duracion_consulta_min'] = isset($extra['duracion_consulta_min']) ? (int) $extra['duracion_consulta_min'] : 30;
        $perfil['horarios'] = $this->listHorarios($idMedico);

        return $perfil;
    }

    public function listHorarios(int $idMedico): array
    {
        $stmt = $this->db->prepare('CALL sp_listar_horarios_medico(?)');
        $stmt->execute([$idMedico]);
        $rows = $stmt->fetchAll();
        drain_statement($stmt);
        return $rows;
    }

    public function listPacientes(int $idMedico): array
    {
        $stmt = $this->db->prepare('CALL sp_listar_pacientes_por_medico(?)');
        $stmt->execute([$idMedico]);
        $rows = $stmt->fetchAll();
        drain_statement($stmt);

        $stmtUltima = $this->db->prepare(
            'SELECT id_paciente, MAX(fecha) AS ultima_cita
             FROM citas
             WHERE id_medico = ?
             GROUP BY id_paciente'
        );
        $stmtUltima->execute([$idMedico]);
        $ultimas = [];
        foreach ($stmtUltima->fetchAll() as $item) {
            $ultimas[(int) $item['id_paciente']] = $item['ultima_cita'];
        }

        foreach ($rows as &$row) {
            $row['ultima_cita'] = $ultimas[(int) $row['id_paciente']] ?? null;
        }
        unset($row);

        return $rows;
    }

    public function registerMedico(
        string $nombre,
        string $email,
        string $passwordHash,
        ?string $telefono,
        string $dni,
        int $idEspecialidad,
        string $consultorio,
        int $duracionMin,
        array $diasSemana = [2, 3, 4, 5, 6],
        string $horaInicio = '08:00:00',
        string $horaFin = '16:00:00'
    ): int {
        $stmt = $this->db->prepare('CALL sp_registrar_medico(?, ?, ?, ?, ?, ?, ?, ?)');
        $stmt->execute([
            trim($nombre),
            strtolower(trim($email)),
            $passwordHash,
            $telefono !== null && trim($telefono) !== '' ? trim($telefono) : null,
            trim($dni),
            $idEspecialidad,
            trim($consultorio),
            $duracionMin,
        ]);
        drain_statement($stmt);

        $stmtId = $this->db->prepare(
            'SELECT m.id_medico
             FROM medicos m
             INNER JOIN usuarios u ON u.id_usuario = m.id_usuario
             WHERE u.email = ?
             LIMIT 1'
        );
        $stmtId->execute([strtolower(trim($email))]);
        $idMedico = (int) $stmtId->fetchColumn();

        if ($idMedico > 0 && !empty($diasSemana)) {
            foreach ($diasSemana as $dia) {
                $diaInt = (int) $dia;
                if ($diaInt >= 1 && $diaInt <= 7) {
                    $this->saveHorarioRegular($idMedico, $diaInt, $horaInicio, $horaFin);
                }
            }
        }

        return $idMedico;
    }

    public function updatePerfil(
        int $idMedico,
        ?string $telefono,
        int $idEspecialidad,
        string $consultorio,
        int $duracionMin
    ): void {
        $stmt = $this->db->prepare('CALL sp_actualizar_perfil_medico(?, ?, ?, ?, ?)');
        $stmt->execute([
            $idMedico,
            $telefono !== null ? trim($telefono) : null,
            $idEspecialidad,
            trim($consultorio),
            $duracionMin,
        ]);
        drain_statement($stmt);
    }

    public function saveHorarioRegular(int $idMedico, int $diaSemana, string $horaInicio, string $horaFin): void
    {
        $stmt = $this->db->prepare('CALL sp_guardar_horario_regular_medico(?, ?, ?, ?)');
        $stmt->execute([$idMedico, $diaSemana, normalize_time($horaInicio), normalize_time($horaFin)]);
        drain_statement($stmt);
    }

    public function bloquearFecha(int $idMedico, string $fecha, string $horaInicio, string $horaFin, string $motivo): void
    {
        $stmt = $this->db->prepare('CALL sp_bloquear_fecha_medico(?, ?, ?, ?, ?)');
        $stmt->execute([$idMedico, $fecha, normalize_time($horaInicio), normalize_time($horaFin), trim($motivo)]);
        drain_statement($stmt);
    }

    public function eliminarExcepcion(int $idHorario, int $idMedico): void
    {
        $stmt = $this->db->prepare('CALL sp_eliminar_excepcion_horario(?, ?)');
        $stmt->execute([$idHorario, $idMedico]);
        drain_statement($stmt);
    }
}
