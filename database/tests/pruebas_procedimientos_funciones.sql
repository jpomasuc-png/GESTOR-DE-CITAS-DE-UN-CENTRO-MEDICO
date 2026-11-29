USE sistema_citas;
SET NAMES utf8mb4;

-- ====================================================================
-- PRUEBAS DE PROCEDIMIENTOS ALMACENADOS Y FUNCIONES
-- --------------------------------------------------------------------
-- IMPORTANTE: este script provoca errores a proposito para validar las
-- restricciones. Ejecutarlo con la opcion --force para que continue:
--
--   mysql --force -u root < database/tests/pruebas_procedimientos_funciones.sql
--
-- Requiere haber ejecutado 01_esquema.sql, 02_funciones.sql,
-- Requiere haber instalado database/sistema_citas_completo.sql.
-- ====================================================================

-- Fechas dinamicas: el proximo lunes con al menos 8 dias de anticipacion.
-- Asi las pruebas no dependen de la fecha real en que se ejecuten.
SET @lunes     = DATE_ADD(CURDATE(), INTERVAL (14 - WEEKDAY(CURDATE())) DAY);
SET @martes    = DATE_ADD(@lunes, INTERVAL 1 DAY);
SET @miercoles = DATE_ADD(@lunes, INTERVAL 2 DAY);
SET @jueves    = DATE_ADD(@lunes, INTERVAL 3 DAY);
SET @viernes   = DATE_ADD(@lunes, INTERVAL 4 DAY);
SET @domingo   = DATE_ADD(@lunes, INTERVAL 6 DAY);

SET @id_usuario_ana = (SELECT id_usuario FROM usuarios WHERE email = 'ana@gmail.com');
SET @id_usuario_admin = (SELECT id_usuario FROM usuarios WHERE email = 'admin@clinica.com');
SET @id_usuario_maria = (SELECT id_usuario FROM usuarios WHERE email = 'maria@gmail.com');
SET @id_paciente_ana = (SELECT id_paciente FROM pacientes WHERE id_usuario = @id_usuario_ana);
SET @id_paciente_carlos = (SELECT p.id_paciente FROM pacientes p JOIN usuarios u ON u.id_usuario = p.id_usuario WHERE u.email = 'carlos@gmail.com');
SET @id_paciente_maria = (SELECT p.id_paciente FROM pacientes p JOIN usuarios u ON u.id_usuario = p.id_usuario WHERE u.email = 'maria@gmail.com');
SET @id_medico_torres = (SELECT m.id_medico FROM medicos m JOIN usuarios u ON u.id_usuario = m.id_usuario WHERE u.email = 'atorres@clinica.com');
SET @id_medico_mendoza = (SELECT m.id_medico FROM medicos m JOIN usuarios u ON u.id_usuario = m.id_usuario WHERE u.email = 'lmendoza@clinica.com');
SET @id_medico_castillo = (SELECT m.id_medico FROM medicos m JOIN usuarios u ON u.id_usuario = m.id_usuario WHERE u.email = 'castillo@clinica.com');
SET @id_especialidad_cardiologia = (SELECT id_especialidad FROM especialidades WHERE nombre = 'Cardiología');
SET @id_especialidad_pediatria = (SELECT id_especialidad FROM especialidades WHERE nombre = 'Pediatría');
SET @id_especialidad_general = (SELECT id_especialidad FROM especialidades WHERE nombre = 'Medicina General');
SET @id_cita_completada = (SELECT id_cita FROM citas WHERE estado = 'completada' ORDER BY id_cita LIMIT 1);

-- ---------------------------------------------------------
-- PRUEBAS PARA: sp_registrar_cita
-- ---------------------------------------------------------
-- PRUEBA 1 - EXITO: lunes, dentro del horario del Dr. Torres (08:00-14:00)
CALL sp_registrar_cita(@id_paciente_ana, @id_medico_torres, @lunes, '11:00:00', 'Chequeo general');
SET @cita_ana = LAST_INSERT_ID();

-- PRUEBA 2 - ERROR POR HORA: fuera del horario del medico
CALL sp_registrar_cita(@id_paciente_carlos, @id_medico_torres, @lunes, '16:00:00', 'Dolor de cabeza');

-- PRUEBA 3 - ERROR POR CHOQUE: misma fecha/hora que la cita anterior
CALL sp_registrar_cita(@id_paciente_maria, @id_medico_torres, @lunes, '11:00:00', 'Consulta de resultados');

-- PRUEBA 4 - ERROR POR DIA: domingo no trabaja
CALL sp_registrar_cita(@id_paciente_ana, @id_medico_torres, @domingo, '10:00:00', 'Urgencia de domingo');

-- PRUEBA 5 - EXITO: paciente y medico activos, hora valida
CALL sp_registrar_cita(@id_paciente_maria, @id_medico_torres, @martes, '10:30:00', 'Control general');
SET @cita_maria = LAST_INSERT_ID();

-- PRUEBA 6 - EXITO: cita de referencia para validar choque de paciente
CALL sp_registrar_cita(@id_paciente_maria, @id_medico_mendoza, @martes, '15:00:00', 'Cita de referencia de paciente');
SET @cita_maria_mendoza = LAST_INSERT_ID();

-- PRUEBA 7 - ERROR POR CHOQUE DE PACIENTE: mismo paciente en otra cita a la misma hora
CALL sp_registrar_cita(@id_paciente_maria, @id_medico_castillo, @martes, '15:00:00', 'Choque de paciente');

-- PRUEBA 8 - EXITO: segunda cita de referencia en otro horario
CALL sp_registrar_cita(@id_paciente_maria, @id_medico_castillo, @martes, '16:00:00', 'Cita de referencia para reprogramacion');
SET @cita_maria_castillo = LAST_INSERT_ID();

-- PRUEBA 9 - ERROR POR CHOQUE DE PACIENTE AL REPROGRAMAR
CALL sp_reprogramar_cita(@cita_maria_mendoza, @martes, '16:00:00', @id_usuario_maria, 'Reprogramacion con choque de paciente');

-- ---------------------------------------------------------
-- PRUEBAS PARA: sp_cancelar_cita
-- ---------------------------------------------------------
-- EXITO: Ana cancela su propia cita futura
CALL sp_cancelar_cita(@cita_ana, @id_usuario_ana, 'Cancelacion solicitada por el paciente');

-- ERROR: intentar cancelar una cita ya cancelada
CALL sp_cancelar_cita(@cita_ana, @id_usuario_ana, NULL);

-- ERROR: intentar cancelar una cita completada
CALL sp_cancelar_cita(@id_cita_completada, @id_usuario_ana, NULL);

-- ERROR: un paciente no puede cancelar la cita de otro
CALL sp_cancelar_cita(@cita_maria, @id_usuario_ana, NULL);

-- COMPROBAR HISTORIAL DE CAMBIO DE ESTADO
SELECT *
FROM citas_historial
ORDER BY cambiado_en DESC;

-- ---------------------------------------------------------
-- PRUEBAS PARA: sp_reprogramar_cita
-- ---------------------------------------------------------
-- PRUEBA 1 - EXITO: mover la cita de Maria del martes al jueves
CALL sp_reprogramar_cita(@cita_maria, @jueves, '11:00:00', @id_usuario_maria, 'Reprogramacion solicitada');

-- PRUEBA 2 - ERROR DE ESTADO: cita completada, no se puede reprogramar
CALL sp_reprogramar_cita(@id_cita_completada, @jueves, '12:00:00', @id_usuario_ana, NULL);

-- PRUEBA 3 - ERROR POR CHOQUE: intentar reprogramar a un horario ocupado
INSERT INTO citas (id_paciente, id_medico, fecha, hora, motivo, estado)
VALUES (@id_paciente_ana, @id_medico_torres, @jueves, '11:30:00', 'Prueba de choque', 'programada');
SET @cita_bloqueo = LAST_INSERT_ID();

CALL sp_reprogramar_cita(@cita_maria, @jueves, '11:30:00', @id_usuario_maria, NULL);

-- ---------------------------------------------------------
-- PRUEBAS PARA: sp_listar_medicos_por_especialidad
-- ---------------------------------------------------------
-- id_especialidad = 2 -> Cardiologia
CALL sp_listar_medicos_por_especialidad(@id_especialidad_cardiologia);

-- id_especialidad = 3 -> Pediatria
CALL sp_listar_medicos_por_especialidad(@id_especialidad_pediatria);

-- ---------------------------------------------------------
-- PRUEBAS PARA: sp_actualizar_preferencias
-- ---------------------------------------------------------
CALL sp_actualizar_preferencias(@id_usuario_ana, 1, 1, 1, 1);

SELECT u.nombre, n.*
FROM notificaciones_config n
INNER JOIN usuarios u ON n.id_usuario = u.id_usuario
WHERE n.id_usuario = @id_usuario_ana;

-- PRUEBA DE VALIDACION: las preferencias solo aceptan 0 o 1
CALL sp_actualizar_preferencias(@id_usuario_ana, 2, 0, 1, 0);

-- ---------------------------------------------------------
-- PRUEBAS PARA: sp_actualizar_password
-- ---------------------------------------------------------
CALL sp_actualizar_password(
  'ana@gmail.com',
  '$2y$10$Xy4.MsiWIV7Ud3niZqMLaeNohR8CLX9oIBeSdDpkcoofJ2CfqJsT.'
);

SELECT nombre, email,
       password_hash = '$2y$10$Xy4.MsiWIV7Ud3niZqMLaeNohR8CLX9oIBeSdDpkcoofJ2CfqJsT.' AS password_actualizada
FROM usuarios
WHERE email = 'ana@gmail.com';

-- ERROR: no se aceptan contraseñas en texto plano como hash
CALL sp_actualizar_password('ana@gmail.com', 'password');

-- ERROR: el correo es obligatorio
CALL sp_actualizar_password('', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi');

-- ERROR: correo inexistente
CALL sp_actualizar_password('noexiste@test.com', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi');

-- ---------------------------------------------------------
-- PRUEBAS PARA: sp_obtener_citas_paciente
-- ---------------------------------------------------------
CALL sp_obtener_citas_paciente(@id_paciente_ana);
CALL sp_obtener_citas_paciente(@id_paciente_maria);

-- ---------------------------------------------------------
-- PRUEBAS PARA: sp_registrar_paciente
-- ---------------------------------------------------------
CALL sp_registrar_paciente(
  'Laura Gomez',
  'laura@gmail.com',
  '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi',
  '987654333',
  '77777777'
);

SELECT u.id_usuario, u.nombre, u.email, p.id_paciente, nc.notif_email, nc.recordatorio_24h
FROM usuarios u
LEFT JOIN pacientes p ON p.id_usuario = u.id_usuario
LEFT JOIN notificaciones_config nc ON nc.id_usuario = u.id_usuario
WHERE u.email = 'laura@gmail.com';

-- ERROR: DNI duplicado (debe revertir toda la transaccion)
CALL sp_registrar_paciente(
  'Laura Repetida',
  'laura2@gmail.com',
  '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi',
  '987654334',
  '77777777'
);

-- ---------------------------------------------------------
-- PRUEBAS PARA: sp_obtener_metricas_dashboard_paciente
-- ---------------------------------------------------------
CALL sp_obtener_metricas_dashboard_paciente(@id_paciente_ana);

-- ---------------------------------------------------------
-- PRUEBAS PARA: sp_actualizar_perfil_paciente
-- ---------------------------------------------------------
CALL sp_actualizar_perfil_paciente(
  @id_paciente_ana,
  '987654998',
  '1995-08-15',
  'Femenino',
  'O+'
);

SELECT * FROM pacientes WHERE id_paciente = @id_paciente_ana;

-- ---------------------------------------------------------
-- PRUEBAS PARA: sp_obtener_horarios_disponibles_medico
-- ---------------------------------------------------------
CALL sp_obtener_horarios_disponibles_medico(@id_medico_torres, @lunes);

-- ---------------------------------------------------------
-- PRUEBAS PARA: sp_obtener_historial_cita
-- ---------------------------------------------------------
CALL sp_obtener_historial_cita(@cita_maria);

-- ---------------------------------------------------------
-- PRUEBAS PARA: sp_obtener_metricas_dashboard_medico
-- ---------------------------------------------------------
CALL sp_obtener_metricas_dashboard_medico(@id_medico_torres);

-- ---------------------------------------------------------
-- PRUEBAS PARA: sp_atender_cita_medica
-- ---------------------------------------------------------
CALL sp_atender_cita_medica(@cita_bloqueo, @id_medico_torres, 'Paciente estable, sin hallazgos.', 'completada');

-- EXITO: una cita reprogramada tambien puede ser atendida
CALL sp_atender_cita_medica(@cita_maria, @id_medico_torres, 'Inicio de consulta.', 'en_curso');

-- ERROR: la Dra. Mendoza no puede atender una cita del Dr. Torres
CALL sp_atender_cita_medica(@cita_maria, @id_medico_mendoza, 'Intento no autorizado', 'completada');

-- ---------------------------------------------------------
-- PRUEBAS PARA: sp_guardar_horario_regular_medico
-- ---------------------------------------------------------
CALL sp_guardar_horario_regular_medico(@id_medico_torres, 7, '09:00:00', '13:00:00');

SELECT * FROM horarios_medicos WHERE id_medico = @id_medico_torres ORDER BY dia_semana;

-- ERROR: rango horario invalido
CALL sp_guardar_horario_regular_medico(@id_medico_torres, 7, '13:00:00', '09:00:00');

-- ---------------------------------------------------------
-- PRUEBAS PARA: sp_bloquear_fecha_medico
-- ---------------------------------------------------------
CALL sp_bloquear_fecha_medico(@id_medico_torres, @viernes, '08:00:00', '10:00:00', 'Capacitacion');

SELECT * FROM horarios_medicos
WHERE id_medico = @id_medico_torres AND tipo = 'excepcion';

-- ERROR: no se puede bloquear un rango que ya tiene citas
CALL sp_bloquear_fecha_medico(@id_medico_torres, @jueves, '11:00:00', '12:00:00', 'Bloqueo invalido');

-- ---------------------------------------------------------
-- PRUEBAS PARA: sp_listar_pacientes_por_medico
-- ---------------------------------------------------------
CALL sp_listar_pacientes_por_medico(@id_medico_torres);

-- ---------------------------------------------------------
-- PRUEBAS PARA: sp_obtener_metricas_dashboard_admin
-- ---------------------------------------------------------
CALL sp_obtener_metricas_dashboard_admin();

-- ---------------------------------------------------------
-- PRUEBAS PARA: sp_registrar_medico
-- ---------------------------------------------------------
CALL sp_registrar_medico(
  'Dr. Nuevo Especialista',
  'nuevo.medico@test.com',
  '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi',
  '555000111',
  '88888888',
  @id_especialidad_general,
  'Consultorio 303',
  30
);
SET @nuevo_usuario_medico = (
    SELECT id_usuario FROM usuarios WHERE email = 'nuevo.medico@test.com'
);

-- ---------------------------------------------------------
-- PRUEBAS PARA: sp_cambiar_estado_usuario
-- ---------------------------------------------------------
CALL sp_cambiar_estado_usuario(@nuevo_usuario_medico, 0);

SELECT id_usuario, nombre, rol, activo
FROM usuarios
WHERE id_usuario = @nuevo_usuario_medico;

-- ERROR: el estado solo admite 0 o 1
CALL sp_cambiar_estado_usuario(@nuevo_usuario_medico, 5);

-- ---------------------------------------------------------
-- PRUEBAS PARA: sp_admin_cambiar_estado_cita
-- ---------------------------------------------------------
-- ERROR esperado: no se permite volver de en_curso a confirmada.
CALL sp_admin_cambiar_estado_cita(@cita_maria, 'confirmada', @id_usuario_admin, NULL, NULL);
CALL sp_admin_cambiar_estado_cita(@cita_maria, 'completada', @id_usuario_admin, 'Consulta finalizada', 'Paciente estable');

-- ERROR: una cita completada es un estado terminal
CALL sp_admin_cambiar_estado_cita(@cita_maria, 'cancelada', @id_usuario_admin, 'Intento invalido', NULL);

-- ERROR: un usuario paciente no es administrador
CALL sp_admin_cambiar_estado_cita(@cita_maria, 'cancelada', @id_usuario_ana, NULL, NULL);

-- ---------------------------------------------------------
-- PRUEBAS PARA: sp_obtener_reportes_estadisticos
-- ---------------------------------------------------------
CALL sp_obtener_reportes_estadisticos();

-- ---------------------------------------------------------
-- PRUEBAS PARA: procedimientos de lectura agregados
-- ---------------------------------------------------------
CALL sp_listar_especialidades();
CALL sp_listar_medicos(@id_especialidad_cardiologia, 1);
CALL sp_listar_medicos(NULL, 1);
CALL sp_listar_citas_admin(CURDATE(), DATE_ADD(CURDATE(), INTERVAL 30 DAY), NULL, NULL, NULL);
CALL sp_listar_citas_admin(NULL, NULL, 'programada', @id_medico_torres, NULL);
CALL sp_listar_horarios_medico(@id_medico_torres);
CALL sp_listar_excepciones_medico(@id_medico_torres);
CALL sp_buscar_pacientes('ana');
CALL sp_buscar_medicos('Torres');

-- ---------------------------------------------------------
-- PRUEBAS PARA: procedimientos de escritura agregados
-- ---------------------------------------------------------
CALL sp_actualizar_datos_usuario(
    @id_usuario_maria,
    'Maria Fernandez Actualizada',
    'maria@gmail.com',
    '987654999'
);

SELECT id_usuario, nombre, email, telefono
FROM usuarios
WHERE id_usuario = @id_usuario_maria;

-- ERROR: correo invalido
CALL sp_actualizar_datos_usuario(@id_usuario_maria, 'Maria', 'correo-invalido', '987654999');

CALL sp_actualizar_perfil_medico(
    @id_medico_torres,
    '987650000',
    @id_especialidad_cardiologia,
    'Consultorio 111',
    30
);

SELECT id_medico, id_especialidad, consultorio, duracion_consulta_min
FROM medicos
WHERE id_medico = @id_medico_torres;

SET @id_excepcion_prueba = (
    SELECT id_horario
    FROM horarios_medicos
    WHERE id_medico = @id_medico_torres AND tipo = 'excepcion'
    ORDER BY id_horario DESC
    LIMIT 1
);
CALL sp_eliminar_excepcion_horario(@id_excepcion_prueba, @id_medico_torres);

-- ERROR: la excepcion ya no existe
CALL sp_eliminar_excepcion_horario(@id_excepcion_prueba, @id_medico_torres);

-- ====================================================================
-- PRUEBAS DE FUNCIONES
-- ====================================================================

-- FUNCION: fn_calcular_edad
SELECT
    p.id_paciente,
    u.nombre,
    p.fecha_nacimiento,
    fn_calcular_edad(p.fecha_nacimiento) AS edad_actual
FROM pacientes p
INNER JOIN usuarios u ON p.id_usuario = u.id_usuario;

-- FUNCION: fn_validar_anticipacion_24h
SELECT fn_validar_anticipacion_24h(@lunes, '10:00:00') AS es_valido_futuro;
SELECT fn_validar_anticipacion_24h(CURDATE(), CURTIME()) AS es_valido_hoy;

-- FUNCION: fn_obtener_perfil_paciente_json
SELECT fn_obtener_perfil_paciente_json(@id_paciente_ana) AS perfil_paciente;

-- FUNCION: fn_obtener_perfil_medico_json
SELECT fn_obtener_perfil_medico_json(@id_medico_torres) AS perfil_medico;

-- FUNCION: fn_obtener_tasa_completacion
SELECT fn_obtener_tasa_completacion() AS tasa_completacion;
