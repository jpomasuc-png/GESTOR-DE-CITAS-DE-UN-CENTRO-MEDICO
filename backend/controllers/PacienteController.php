<?php
declare(strict_types=1);

final class PacienteController
{
    private Paciente $pacienteModel;
    private Usuario $usuarioModel;
    private Cita $citaModel;

    public function __construct(PDO $db)
    {
        $this->pacienteModel = new Paciente($db);
        $this->usuarioModel = new Usuario($db);
        $this->citaModel = new Cita($db);
    }

    public function dashboard(): array
    {
        $user = AuthMiddleware::requireAuth('paciente');
        $idPaciente = (int) $user['id_paciente'];

        $metricas = $this->pacienteModel->getDashboardMetrics($idPaciente);
        $todas = $this->citaModel->listByPaciente($idPaciente);

        $proximas = array_values(array_filter(
            $todas,
            static fn(array $c): bool => in_array($c['estado'], ['programada', 'confirmada', 'reprogramada', 'en_curso'], true)
        ));
        usort($proximas, static fn(array $a, array $b): int => strcmp($a['fecha'] . ' ' . $a['hora'], $b['fecha'] . ' ' . $b['hora']));

        return [
            'user' => $user,
            'metricas' => $metricas,
            'proximas' => array_slice($proximas, 0, 5),
        ];
    }

    public function perfil(): array
    {
        $user = AuthMiddleware::requireAuth('paciente');
        $perfil = $this->pacienteModel->getPerfil((int) $user['id_paciente']);
        if (!$perfil) {
            api_response(404, ['message' => 'No se encontró el perfil del paciente.']);
        }

        return ['perfil' => $perfil];
    }

    public function actualizarPerfil(array $payload): array
    {
        $user = AuthMiddleware::requireAuth('paciente');
        $idUsuario = (int) $user['id_usuario'];
        $idPaciente = (int) $user['id_paciente'];

        $nombre = trim((string) ($payload['nombre'] ?? ''));
        $email = strtolower(trim((string) ($payload['email'] ?? '')));
        $telefono = trim((string) ($payload['telefono'] ?? ''));
        $fechaNacimiento = isset($payload['fecha_nacimiento']) && trim((string) $payload['fecha_nacimiento']) !== ''
            ? trim((string) $payload['fecha_nacimiento'])
            : null;
        $genero = isset($payload['genero']) && trim((string) $payload['genero']) !== ''
            ? trim((string) $payload['genero'])
            : null;
        $tipoSangre = isset($payload['tipo_sangre']) && trim((string) $payload['tipo_sangre']) !== ''
            ? trim((string) $payload['tipo_sangre'])
            : null;

        if ($nombre === '' || $email === '') {
            throw new InvalidArgumentException('El nombre y el correo son obligatorios.');
        }

        $actual = $this->pacienteModel->getPerfil($idPaciente);
        $this->usuarioModel->updateDatos($idUsuario, $nombre, $email, $telefono);
        $this->pacienteModel->updatePerfilClinico(
            $idPaciente,
            $telefono,
            $fechaNacimiento ?? ($actual['fecha_nacimiento'] ?? null),
            $genero ?? ($actual['genero'] ?? null),
            $tipoSangre ?? ($actual['tipo_sangre'] ?? null)
        );

        AuthMiddleware::updateSessionUser([
            'nombre' => $nombre,
            'email' => $email,
        ]);

        return [
            'message' => 'Perfil actualizado correctamente.',
            'perfil' => $this->pacienteModel->getPerfil($idPaciente),
        ];
    }

    public function notificaciones(): array
    {
        $user = AuthMiddleware::requireAuth('paciente');
        $datos = $this->citaModel->getNotificacionesPaciente((int) $user['id_paciente']);
        $preferencias = $this->usuarioModel->getNotifConfig((int) $user['id_usuario']);

        return [
            'proximas' => $datos['proximas'],
            'historial' => $datos['historial'],
            'preferencias' => $preferencias,
        ];
    }

    public function actualizarPreferencias(array $payload): array
    {
        $user = AuthMiddleware::requireAuth('paciente');
        $notifEmail = !empty($payload['notif_email']) ? 1 : 0;
        $notifWhatsapp = !empty($payload['notif_whatsapp']) ? 1 : 0;
        $rec24h = !empty($payload['recordatorio_24h']) ? 1 : 0;
        $rec2h = !empty($payload['recordatorio_2h']) ? 1 : 0;

        $this->usuarioModel->updateNotifConfig(
            (int) $user['id_usuario'],
            $notifEmail,
            $notifWhatsapp,
            $rec24h,
            $rec2h
        );

        return [
            'message' => 'Preferencias de notificación actualizadas.',
            'preferencias' => $this->usuarioModel->getNotifConfig((int) $user['id_usuario']),
        ];
    }
}
