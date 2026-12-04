<?php
declare(strict_types=1);

final class Cita
{
    private PDO $db;

    public function __construct(PDO $db)
    {
        $this->db = $db;
    }

    public function listByPaciente(int $idPaciente): array
    {
        $stmt = $this->db->prepare(
            'SELECT *
             FROM vw_agenda_paciente
             WHERE id_paciente = ?
             ORDER BY fecha DESC, hora DESC'
        );
        $stmt->execute([$idPaciente]);
        return $stmt->fetchAll();
    }

    public function listByMedico(int $idMedico, bool $soloHoy = false): array
    {
        if ($soloHoy) {
            $stmt = $this->db->prepare(
                'SELECT *
                 FROM vw_agenda_medico
                 WHERE id_medico = ? AND fecha = CURDATE()
                 ORDER BY hora ASC'
            );
            $stmt->execute([$idMedico]);
            return $stmt->fetchAll();
        }

        $stmt = $this->db->prepare(
            'SELECT *
             FROM vw_agenda_medico
             WHERE id_medico = ?
             ORDER BY fecha DESC, hora DESC'
        );
        $stmt->execute([$idMedico]);
        return $stmt->fetchAll();
    }

    public function getHorariosDisponibles(int $idMedico, string $fecha): array
    {
        $stmt = $this->db->prepare('CALL sp_obtener_horarios_disponibles_medico(?, ?)');
        $stmt->execute([$idMedico, $fecha]);
        $rows = $stmt->fetchAll();
        drain_statement($stmt);

        return array_values(array_map(
            static fn(array $r): string => substr((string) $r['hora_disponible'], 0, 5),
            $rows
        ));
    }

    public function registrar(int $idPaciente, int $idMedico, string $fecha, string $hora, string $motivo): void
    {
        $stmt = $this->db->prepare('CALL sp_registrar_cita(?, ?, ?, ?, ?)');
        $stmt->execute([$idPaciente, $idMedico, $fecha, normalize_time($hora), trim($motivo)]);
        drain_statement($stmt);
    }

    public function cancelar(int $idCita, int $idUsuario, ?string $motivo = null): void
    {
        $stmt = $this->db->prepare('CALL sp_cancelar_cita(?, ?, ?)');
        $stmt->execute([$idCita, $idUsuario, $motivo !== null ? trim($motivo) : 'Cancelada desde la plataforma']);
        drain_statement($stmt);
    }

    public function reprogramar(int $idCita, string $nuevaFecha, string $nuevaHora, int $idUsuario, ?string $motivo = null): void
    {
        $stmt = $this->db->prepare('CALL sp_reprogramar_cita(?, ?, ?, ?, ?)');
        $stmt->execute([
            $idCita,
            $nuevaFecha,
            normalize_time($nuevaHora),
            $idUsuario,
            $motivo !== null ? trim($motivo) : 'Reprogramada desde la plataforma',
        ]);
        drain_statement($stmt);
    }

    public function atender(int $idCita, int $idMedico, ?string $notasMedico, string $estado): void
    {
        $stmt = $this->db->prepare('CALL sp_atender_cita_medica(?, ?, ?, ?)');
        $stmt->execute([
            $idCita,
            $idMedico,
            $notasMedico !== null && trim($notasMedico) !== '' ? trim($notasMedico) : null,
            $estado,
        ]);
        drain_statement($stmt);
    }

    public function listAdmin(?string $estado = null): array
    {
        $stmt = $this->db->prepare('CALL sp_listar_citas_admin(?, ?, ?, ?, ?)');
        $stmt->execute([
            null,
            null,
            $estado !== null && trim($estado) !== '' ? trim($estado) : null,
            null,
            null,
        ]);
        $rows = $stmt->fetchAll();
        drain_statement($stmt);
        return $rows;
    }

    public function adminCambiarEstado(int $idCita, string $nuevoEstado, int $idAdmin, ?string $motivo = null, ?string $observacion = null): void
    {
        $stmt = $this->db->prepare('CALL sp_admin_cambiar_estado_cita(?, ?, ?, ?, ?)');
        $stmt->execute([
            $idCita,
            $nuevoEstado,
            $idAdmin,
            $motivo !== null ? trim($motivo) : 'Cambio de estado desde panel admin',
            $observacion,
        ]);
        drain_statement($stmt);
    }

    public function getNotificacionesPaciente(int $idPaciente): array
    {
        // Alertas generadas desde las citas próximas y cambios de historial del paciente
        $stmtProximas = $this->db->prepare(
            'SELECT id_cita, nombre_medico, especialidad, fecha, hora, motivo, estado
             FROM vw_agenda_paciente
             WHERE id_paciente = ?
               AND estado IN (\'programada\', \'confirmada\', \'reprogramada\')
               AND TIMESTAMP(fecha, hora) >= NOW()
             ORDER BY fecha ASC, hora ASC
             LIMIT 5'
        );
        $stmtProximas->execute([$idPaciente]);
        $proximas = $stmtProximas->fetchAll();

        $stmtHist = $this->db->prepare(
            'SELECT h.id_historial, h.id_cita, h.estado_ant, h.estado_nuevo, h.motivo, h.cambiado_en,
                    c.fecha, c.hora, u_med.nombre AS nombre_medico, e.nombre AS especialidad
             FROM citas_historial h
             INNER JOIN citas c ON c.id_cita = h.id_cita
             INNER JOIN medicos m ON m.id_medico = c.id_medico
             INNER JOIN usuarios u_med ON u_med.id_usuario = m.id_usuario
             INNER JOIN especialidades e ON e.id_especialidad = m.id_especialidad
             WHERE c.id_paciente = ?
             ORDER BY h.cambiado_en DESC, h.id_historial DESC
             LIMIT 10'
        );
        $stmtHist->execute([$idPaciente]);
        $historial = $stmtHist->fetchAll();

        return [
            'proximas' => $proximas,
            'historial' => $historial,
        ];
    }

    public function getDashboardAdmin(): array
    {
        $stmt = $this->db->query('CALL sp_obtener_metricas_dashboard_admin()');
        $metricas = $stmt->fetch() ?: [
            'citas_hoy' => 0,
            'citas_pendientes' => 0,
            'total_pacientes' => 0,
            'citas_canceladas' => 0,
        ];
        drain_statement($stmt);

        $stmtRecientes = $this->db->query(
            'SELECT id_cita, nombre_paciente, nombre_medico, especialidad, fecha, hora, motivo, estado
             FROM vw_citas_admin
             ORDER BY fecha DESC, hora DESC
             LIMIT 6'
        );
        $recientes = $stmtRecientes->fetchAll();

        $stmtMedicos = $this->db->query(
            'SELECT
                m.id_medico,
                u.nombre AS nombre_medico,
                e.nombre AS especialidad,
                COUNT(c.id_cita) AS citas_hoy
             FROM medicos m
             INNER JOIN usuarios u ON u.id_usuario = m.id_usuario
             INNER JOIN especialidades e ON e.id_especialidad = m.id_especialidad
             LEFT JOIN citas c
               ON c.id_medico = m.id_medico
              AND c.fecha = CURDATE()
              AND c.estado IN (\'programada\', \'confirmada\', \'en_curso\', \'reprogramada\')
             WHERE u.activo = 1
             GROUP BY m.id_medico, u.nombre, e.nombre
             ORDER BY citas_hoy DESC, u.nombre ASC'
        );
        $medicosActivos = $stmtMedicos->fetchAll();

        return [
            'metricas' => [
                'citas_hoy' => (int) $metricas['citas_hoy'],
                'citas_pendientes' => (int) $metricas['citas_pendientes'],
                'total_pacientes' => (int) $metricas['total_pacientes'],
                'citas_canceladas' => (int) $metricas['citas_canceladas'],
            ],
            'citas_recientes' => $recientes,
            'medicos_activos' => $medicosActivos,
        ];
    }

    public function getReportesAdmin(?string $fechaInicio = null, ?string $fechaFin = null): array
    {
        $desde = $fechaInicio !== null && trim($fechaInicio) !== '' ? trim($fechaInicio) : null;
        $hasta = $fechaFin !== null && trim($fechaFin) !== '' ? trim($fechaFin) : null;

        if ($desde !== null && $hasta !== null && $desde > $hasta) {
            throw new InvalidArgumentException('La fecha de inicio no puede ser mayor que la fecha de fin.');
        }

        $dateCondsCitas = [];
        $dateParams = [];
        if ($desde !== null) {
            $dateCondsCitas[] = 'fecha >= ?';
            $dateParams[] = $desde;
        }
        if ($hasta !== null) {
            $dateCondsCitas[] = 'fecha <= ?';
            $dateParams[] = $hasta;
        }

        if ($desde === null && $hasta === null) {
            $stmt = $this->db->query('CALL sp_obtener_reportes_estadisticos()');
            $porEstado = $stmt->fetchAll();
            $porEspecialidad = [];
            if ($stmt->nextRowset()) {
                $porEspecialidad = $stmt->fetchAll();
            }
            drain_statement($stmt);

            $tasa = (float) $this->db->query('SELECT fn_obtener_tasa_completacion()')->fetchColumn();
            $totalCitas = (int) $this->db->query('SELECT COUNT(*) FROM citas')->fetchColumn();
        } else {
            $whereSql = 'WHERE ' . implode(' AND ', $dateCondsCitas);
            $onCitasSql = implode(' AND ', array_map(static fn(string $c): string => 'c.' . $c, $dateCondsCitas));

            $stmtEst = $this->db->prepare(
                "SELECT estado, COUNT(*) AS total_citas
                 FROM vw_reporte_general_citas
                 {$whereSql}
                 GROUP BY estado"
            );
            $stmtEst->execute($dateParams);
            $porEstado = $stmtEst->fetchAll();

            $stmtEsp = $this->db->prepare(
                "SELECT e.nombre AS especialidad, COUNT(c.id_cita) AS total_citas
                 FROM especialidades e
                 LEFT JOIN medicos m ON e.id_especialidad = m.id_especialidad
                 LEFT JOIN citas c
                   ON m.id_medico = c.id_medico AND {$onCitasSql}
                 GROUP BY e.id_especialidad, e.nombre
                 ORDER BY total_citas DESC, e.nombre ASC"
            );
            $stmtEsp->execute($dateParams);
            $porEspecialidad = $stmtEsp->fetchAll();

            $stmtTot = $this->db->prepare(
                "SELECT COUNT(*) AS total,
                        COALESCE(SUM(CASE WHEN estado = 'completada' THEN 1 ELSE 0 END), 0) AS completadas
                 FROM citas
                 {$whereSql}"
            );
            $stmtTot->execute($dateParams);
            $totRow = $stmtTot->fetch() ?: ['total' => 0, 'completadas' => 0];
            $totalCitas = (int) $totRow['total'];
            $tasa = $totalCitas > 0 ? (((int) $totRow['completadas']) / $totalCitas) * 100 : 0.0;
        }

        $onMedJoin = empty($dateCondsCitas)
            ? ''
            : ' AND ' . implode(' AND ', array_map(static fn(string $c): string => 'c.' . $c, $dateCondsCitas));

        $stmtMed = $this->db->prepare(
            "SELECT
                m.id_medico,
                u.nombre AS nombre_medico,
                e.nombre AS especialidad,
                COUNT(c.id_cita) AS total_citas,
                COALESCE(SUM(CASE WHEN c.estado = 'completada' THEN 1 ELSE 0 END), 0) AS completadas,
                COALESCE(SUM(CASE WHEN c.estado IN ('programada', 'confirmada', 'en_curso', 'reprogramada') THEN 1 ELSE 0 END), 0) AS activas,
                COALESCE(SUM(CASE WHEN c.estado IN ('cancelada', 'no_asistio') THEN 1 ELSE 0 END), 0) AS canceladas
             FROM medicos m
             INNER JOIN usuarios u ON u.id_usuario = m.id_usuario
             INNER JOIN especialidades e ON e.id_especialidad = m.id_especialidad
             LEFT JOIN citas c ON c.id_medico = m.id_medico{$onMedJoin}
             GROUP BY m.id_medico, u.nombre, e.nombre
             ORDER BY total_citas DESC, u.nombre ASC"
        );
        $stmtMed->execute($dateParams);
        $porMedico = array_map(static function (array $row): array {
            $tot = (int) $row['total_citas'];
            $comp = (int) $row['completadas'];
            $row['total_citas'] = $tot;
            $row['completadas'] = $comp;
            $row['activas'] = (int) $row['activas'];
            $row['canceladas'] = (int) $row['canceladas'];
            $row['tasa_completacion'] = $tot > 0 ? round(($comp / $tot) * 100, 1) : 0.0;
            return $row;
        }, $stmtMed->fetchAll());

        $pacientesActivos = (int) $this->db->query(
            'SELECT COUNT(*) FROM pacientes p INNER JOIN usuarios u ON u.id_usuario = p.id_usuario WHERE u.activo = 1'
        )->fetchColumn();
        $medicosActivos = (int) $this->db->query(
            'SELECT COUNT(*) FROM medicos m INNER JOIN usuarios u ON u.id_usuario = m.id_usuario WHERE u.activo = 1'
        )->fetchColumn();

        return [
            'filtro' => [
                'fecha_inicio' => $desde,
                'fecha_fin' => $hasta,
            ],
            'por_estado' => $porEstado,
            'por_especialidad' => $porEspecialidad,
            'por_medico' => $porMedico,
            'resumen' => [
                'total_citas' => $totalCitas,
                'pacientes_activos' => $pacientesActivos,
                'medicos_activos' => $medicosActivos,
                'tasa_completacion' => round($tasa, 1),
            ],
        ];
    }
}
