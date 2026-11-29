<?php
declare(strict_types=1);

final class Usuario
{
    private PDO $db;

    public function __construct(PDO $db)
    {
        $this->db = $db;
    }

    public function findByEmail(string $email): ?array
    {
        $stmt = $this->db->prepare(
            'SELECT u.id_usuario, u.nombre, u.email, u.password_hash, u.telefono, u.dni, u.rol, u.activo,
                    p.id_paciente, m.id_medico
             FROM usuarios u
             LEFT JOIN pacientes p ON p.id_usuario = u.id_usuario
             LEFT JOIN medicos m ON m.id_usuario = u.id_usuario
             WHERE u.email = ?
             LIMIT 1'
        );
        $stmt->execute([strtolower(trim($email))]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    public function findById(int $idUsuario): ?array
    {
        $stmt = $this->db->prepare(
            'SELECT u.id_usuario, u.nombre, u.email, u.telefono, u.dni, u.rol, u.activo,
                    p.id_paciente, m.id_medico
             FROM usuarios u
             LEFT JOIN pacientes p ON p.id_usuario = u.id_usuario
             LEFT JOIN medicos m ON m.id_usuario = u.id_usuario
             WHERE u.id_usuario = ?
             LIMIT 1'
        );
        $stmt->execute([$idUsuario]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    public function registerPaciente(
        string $nombre,
        string $email,
        string $passwordHash,
        ?string $telefono,
        string $dni
    ): void {
        $stmt = $this->db->prepare('CALL sp_registrar_paciente(?, ?, ?, ?, ?)');
        $stmt->execute([
            trim($nombre),
            strtolower(trim($email)),
            $passwordHash,
            $telefono !== null && trim($telefono) !== '' ? trim($telefono) : null,
            trim($dni),
        ]);
        drain_statement($stmt);
    }

    public function updateDatos(int $idUsuario, string $nombre, string $email, ?string $telefono): void
    {
        $stmt = $this->db->prepare('CALL sp_actualizar_datos_usuario(?, ?, ?, ?)');
        $stmt->execute([
            $idUsuario,
            trim($nombre),
            strtolower(trim($email)),
            $telefono !== null ? trim($telefono) : null,
        ]);
        drain_statement($stmt);
    }

    public function cambiarEstado(int $idUsuario, int $nuevoEstado): void
    {
        $stmt = $this->db->prepare('CALL sp_cambiar_estado_usuario(?, ?)');
        $stmt->execute([$idUsuario, $nuevoEstado]);
        drain_statement($stmt);
    }

    public function getNotifConfig(int $idUsuario): array
    {
        $stmt = $this->db->prepare(
            'SELECT notif_email, notif_whatsapp, recordatorio_24h, recordatorio_2h
             FROM notificaciones_config
             WHERE id_usuario = ?
             LIMIT 1'
        );
        $stmt->execute([$idUsuario]);
        $row = $stmt->fetch();

        if (!$row) {
            return [
                'notif_email' => 1,
                'notif_whatsapp' => 0,
                'recordatorio_24h' => 1,
                'recordatorio_2h' => 0,
            ];
        }

        return [
            'notif_email' => (int) $row['notif_email'],
            'notif_whatsapp' => (int) $row['notif_whatsapp'],
            'recordatorio_24h' => (int) $row['recordatorio_24h'],
            'recordatorio_2h' => (int) $row['recordatorio_2h'],
        ];
    }

    public function updateNotifConfig(
        int $idUsuario,
        int $notifEmail,
        int $notifWhatsapp,
        int $rec24h,
        int $rec2h
    ): void {
        $stmt = $this->db->prepare('CALL sp_actualizar_preferencias(?, ?, ?, ?, ?)');
        $stmt->execute([$idUsuario, $notifEmail, $notifWhatsapp, $rec24h, $rec2h]);
        drain_statement($stmt);
    }
}
