<?php
declare(strict_types=1);

final class Paciente
{
    private PDO $db;

    public function __construct(PDO $db)
    {
        $this->db = $db;
    }

    public function getDashboardMetrics(int $idPaciente): array
    {
        $stmt = $this->db->prepare('CALL sp_obtener_metricas_dashboard_paciente(?)');
        $stmt->execute([$idPaciente]);
        $row = $stmt->fetch() ?: [
            'citas_proximas' => 0,
            'citas_completadas' => 0,
            'citas_canceladas' => 0,
        ];
        drain_statement($stmt);

        return [
            'citas_proximas' => (int) $row['citas_proximas'],
            'citas_completadas' => (int) $row['citas_completadas'],
            'citas_canceladas' => (int) $row['citas_canceladas'],
        ];
    }

    public function getPerfil(int $idPaciente): ?array
    {
        $stmt = $this->db->prepare('SELECT fn_obtener_perfil_paciente_json(?) AS perfil');
        $stmt->execute([$idPaciente]);
        $json = $stmt->fetchColumn();
        if (!$json) {
            return null;
        }
        $decoded = json_decode((string) $json, true);
        return is_array($decoded) ? $decoded : null;
    }

    public function updatePerfilClinico(
        int $idPaciente,
        ?string $telefono,
        ?string $fechaNacimiento,
        ?string $genero,
        ?string $tipoSangre
    ): void {
        $stmt = $this->db->prepare('CALL sp_actualizar_perfil_paciente(?, ?, ?, ?, ?)');
        $stmt->execute([
            $idPaciente,
            $telefono !== null && trim($telefono) !== '' ? trim($telefono) : null,
            $fechaNacimiento !== null && trim($fechaNacimiento) !== '' ? trim($fechaNacimiento) : null,
            $genero !== null && trim($genero) !== '' ? trim($genero) : null,
            $tipoSangre !== null && trim($tipoSangre) !== '' ? trim($tipoSangre) : null,
        ]);
        drain_statement($stmt);
    }

    public function listAllAdmin(): array
    {
        $stmt = $this->db->query(
            'SELECT
                p.id_paciente,
                u.id_usuario,
                u.nombre,
                u.email,
                u.dni,
                u.telefono,
                u.activo,
                p.fecha_nacimiento,
                p.genero,
                p.tipo_sangre,
                COALESCE(nc.notif_email, 0) AS notif_email,
                COALESCE(nc.notif_whatsapp, 0) AS notif_whatsapp
             FROM pacientes p
             INNER JOIN usuarios u ON u.id_usuario = p.id_usuario
             LEFT JOIN notificaciones_config nc ON nc.id_usuario = u.id_usuario
             ORDER BY u.nombre ASC'
        );
        return $stmt->fetchAll();
    }
}
