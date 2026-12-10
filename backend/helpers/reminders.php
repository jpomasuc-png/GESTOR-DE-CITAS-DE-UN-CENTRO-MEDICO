<?php
declare(strict_types=1);

require_once __DIR__ . '/mailer.php';

/**
 * Consulta las vistas de recordatorios (2h y 24h) y envía los correos
 **/
function enviar_recordatorios_proximos(PDO $db): array
{
    $pendientes = [];

    // Primero citas en las próximas 2 horas con recordatorio_2h activado
    $stmt2h = $db->query('SELECT * FROM vw_recordatorios_2h');
    foreach ($stmt2h->fetchAll() as $row) {
        if ((int) ($row['recordatorio_2h'] ?? 0) === 1) {
            $row['ventana'] = '2 horas';
            $pendientes[(int) $row['id_cita']] = $row;
        }
    }

    // Luego citas en las próximas 24 horas con recordatorio_24h activado (sin duplicar las de 2h)
    $stmt24h = $db->query('SELECT * FROM vw_recordatorios_pendientes');
    foreach ($stmt24h->fetchAll() as $row) {
        $idCita = (int) $row['id_cita'];
        if (!isset($pendientes[$idCita]) && (int) ($row['recordatorio_24h'] ?? 0) === 1) {
            $row['ventana'] = '24 horas';
            $pendientes[$idCita] = $row;
        }
    }

    $smtp = optional_smtp_configuration();
    $enviados = 0;
    $omitidosSinEmail = 0;
    $errores = [];
    $detalle = [];

    foreach ($pendientes as $row) {
        $notifEmail = (int) ($row['notif_email'] ?? 0) === 1;
        $email = trim((string) ($row['email_paciente'] ?? ''));

        if (!$notifEmail || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $omitidosSinEmail++;
            continue;
        }

        $nombrePaciente = (string) ($row['nombre_paciente'] ?? 'Paciente');
        $nombreMedico = (string) ($row['nombre_medico'] ?? 'Médico asignado');
        $especialidad = (string) ($row['especialidad'] ?? 'Consulta general');
        $fecha = (string) ($row['fecha'] ?? '');
        $hora = substr((string) ($row['hora'] ?? ''), 0, 5);
        $motivo = (string) ($row['motivo'] ?? 'Consulta médica');
        $ventana = (string) $row['ventana'];

        if ($smtp === null) {
            $detalle[] = [
                'id_cita' => (int) $row['id_cita'],
                'email' => $email,
                'ventana' => $ventana,
                'estado' => 'simulado_sin_smtp',
            ];
            continue;
        }

        $subject = "Recordatorio de cita médica ({$fecha} {$hora})";
        $safePaciente = htmlspecialchars($nombrePaciente, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $safeMedico = htmlspecialchars($nombreMedico, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $safeEsp = htmlspecialchars($especialidad, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $safeFecha = htmlspecialchars($fecha, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $safeHora = htmlspecialchars($hora, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $safeMotivo = htmlspecialchars($motivo, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

        $htmlBody = "<p>Hola {$safePaciente},</p>"
            . "<p>Te recordamos que tienes una cita médica próxima (aviso de {$ventana}):</p>"
            . "<ul>"
            . "<li><strong>Fecha:</strong> {$safeFecha}</li>"
            . "<li><strong>Hora:</strong> {$safeHora}</li>"
            . "<li><strong>Médico:</strong> {$safeMedico} ({$safeEsp})</li>"
            . "<li><strong>Motivo:</strong> {$safeMotivo}</li>"
            . "</ul>"
            . "<p>Si necesitas reprogramar o cancelar, ingresa al sistema de citas.</p>";

        $textBody = "Hola {$nombrePaciente},\n\n"
            . "Te recordamos que tienes una cita médica próxima (aviso de {$ventana}):\n"
            . "- Fecha: {$fecha}\n"
            . "- Hora: {$hora}\n"
            . "- Médico: {$nombreMedico} ({$especialidad})\n"
            . "- Motivo: {$motivo}\n\n"
            . "Si necesitas reprogramar o cancelar, ingresa al sistema de citas.\n";

        try {
            send_smtp_email($smtp, $email, $nombrePaciente, $subject, $htmlBody, $textBody);
            $enviados++;
            $detalle[] = [
                'id_cita' => (int) $row['id_cita'],
                'email' => $email,
                'ventana' => $ventana,
                'estado' => 'enviado',
            ];
        } catch (Throwable $exception) {
            $errores[] = "Cita #{$row['id_cita']} ({$email}): " . $exception->getMessage();
        }
    }

    $total = count($pendientes);
    if ($total === 0) {
        $message = 'No hay citas próximas (2 h / 24 h) pendientes de recordatorio en este momento.';
    } elseif ($smtp === null) {
        $candidatos = count($detalle);
        $message = "Se detectaron {$candidatos} recordatorio(s) listo(s), pero SMTP no está configurado en .env.";
    } elseif ($errores) {
        $message = "Recordatorios enviados: {$enviados}. Con error: " . count($errores) . '.';
    } else {
        $message = "Se enviaron {$enviados} recordatorio(s) por correo correctamente.";
    }

    return [
        'smtp_configured' => $smtp !== null,
        'total_pendientes' => $total,
        'enviados' => $enviados,
        'omitidos_sin_email' => $omitidosSinEmail,
        'errores' => $errores,
        'detalle' => $detalle,
        'message' => $message,
    ];
}
