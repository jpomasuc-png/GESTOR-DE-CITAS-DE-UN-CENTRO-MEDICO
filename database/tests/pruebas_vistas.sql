USE sistema_citas;
SET NAMES utf8mb4;

-- ====================================================================
-- PRUEBAS DE VISTAS
-- Requiere: 01_esquema.sql, 02_funciones.sql, 03_procedimientos.sql
--           y 04_vistas.sql
-- ====================================================================

SET @id_paciente_ana = (
    SELECT p.id_paciente
    FROM pacientes p
    INNER JOIN usuarios u ON u.id_usuario = p.id_usuario
    WHERE u.email = 'ana@gmail.com'
);
SET @id_medico_torres = (
    SELECT m.id_medico
    FROM medicos m
    INNER JOIN usuarios u ON u.id_usuario = m.id_usuario
    WHERE u.email = 'atorres@clinica.com'
);

-- ---------------------------------------------------------
-- 1. Vista: vw_agenda_paciente
-- ---------------------------------------------------------
SELECT
    id_cita,
    nombre_medico,
    especialidad,
    fecha,
    hora,
    motivo,
    estado,
    IF(permite_reprogramar_cancelar = 1, 'Si', 'No (menos de 24h)') AS puede_modificar
FROM vw_agenda_paciente
WHERE id_paciente = @id_paciente_ana
ORDER BY fecha DESC, hora DESC;

-- ---------------------------------------------------------
-- 2. Vista: vw_agenda_medico
-- ---------------------------------------------------------
SELECT
    id_cita,
    hora,
    nombre_paciente,
    dni_paciente,
    edad_paciente,
    genero_paciente,
    tipo_sangre,
    motivo,
    estado
FROM vw_agenda_medico
WHERE id_medico = @id_medico_torres
ORDER BY fecha ASC, hora ASC;

-- ---------------------------------------------------------
-- 3. Vista: vw_medicos_horarios
-- ---------------------------------------------------------
SELECT
    nombre_medico,
    especialidad,
    dia_semana_nombre,
    hora_inicio,
    hora_fin,
    tipo
FROM vw_medicos_horarios
WHERE especialidad = 'Cardiología'
  AND horario_activo = 1
ORDER BY dia_semana ASC, hora_inicio ASC;

-- ---------------------------------------------------------
-- 4. Vista: vw_recordatorios_pendientes
-- ---------------------------------------------------------
SELECT
    id_cita,
    nombre_paciente,
    email_paciente,
    telefono_paciente,
    nombre_medico,
    especialidad,
    fecha,
    hora,
    notif_email,
    notif_whatsapp
FROM vw_recordatorios_pendientes
WHERE recordatorio_24h = 1;

-- ---------------------------------------------------------
-- 5. Vista: vw_reporte_general_citas
-- ---------------------------------------------------------
SELECT
    estado,
    COUNT(*) AS total
FROM vw_reporte_general_citas
GROUP BY estado;

SELECT
    especialidad,
    COUNT(*) AS total_reservas
FROM vw_reporte_general_citas
GROUP BY especialidad
ORDER BY total_reservas DESC;

-- ---------------------------------------------------------
-- 6. Vista: vw_vista_medico_pacientes
-- ---------------------------------------------------------
SELECT *
FROM vw_vista_medico_pacientes
WHERE id_medico = @id_medico_torres
ORDER BY nombre_paciente;

-- ---------------------------------------------------------
-- 7. Vista: vw_vista_admin_medicosypacientes
-- ---------------------------------------------------------
SELECT *
FROM vw_vista_admin_medicosypacientes
ORDER BY rol, nombre;

-- ---------------------------------------------------------
-- 8. Vista: vw_recordatorios_2h
-- ---------------------------------------------------------
SELECT
    id_cita,
    nombre_paciente,
    nombre_medico,
    fecha,
    hora,
    recordatorio_2h
FROM vw_recordatorios_2h
WHERE recordatorio_2h = 1;

-- ---------------------------------------------------------
-- 9. Vista: vw_historial_citas
-- ---------------------------------------------------------
SELECT
    id_cita,
    estado_ant,
    estado_nuevo,
    nombre_cambiado_por,
    motivo,
    cambiado_en
FROM vw_historial_citas
ORDER BY cambiado_en DESC, id_historial DESC;

-- ---------------------------------------------------------
-- 10. Vista: vw_disponibilidad_medico
-- ---------------------------------------------------------
SELECT
    nombre_medico,
    especialidad,
    fecha,
    hora_inicio,
    hora_fin,
    duracion_consulta_min,
    slots_libres
FROM vw_disponibilidad_medico
WHERE id_medico = @id_medico_torres
ORDER BY fecha ASC, hora_inicio ASC;

-- ---------------------------------------------------------
-- 11. Vista: vw_citas_admin
-- ---------------------------------------------------------
SELECT
    id_cita,
    fecha,
    hora,
    estado,
    nombre_paciente,
    nombre_medico,
    especialidad,
    permite_modificar
FROM vw_citas_admin
ORDER BY fecha DESC, hora DESC;
