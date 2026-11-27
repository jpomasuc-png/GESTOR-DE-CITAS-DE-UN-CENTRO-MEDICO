USE sistema_citas;
SET NAMES utf8mb4;

-- Verifica el instalador consolidado en MariaDB 10.4.
-- El instalador actual no declara triggers; 0 es el conteo comprobado
-- hasta completar las definiciones pendientes del punto 3.2.
DROP PROCEDURE IF EXISTS sp_verificar_instalacion_temporal;

DELIMITER //

CREATE PROCEDURE sp_verificar_instalacion_temporal()
BEGIN
    DECLARE v_tablas INT DEFAULT 0;
    DECLARE v_funciones INT DEFAULT 0;
    DECLARE v_procedimientos INT DEFAULT 0;
    DECLARE v_vistas INT DEFAULT 0;
    DECLARE v_triggers INT DEFAULT 0;
    DECLARE v_usuarios INT DEFAULT 0;
    DECLARE v_pacientes INT DEFAULT 0;
    DECLARE v_medicos INT DEFAULT 0;
    DECLARE v_especialidades INT DEFAULT 0;
    DECLARE v_horarios INT DEFAULT 0;
    DECLARE v_citas INT DEFAULT 0;
    DECLARE v_historial INT DEFAULT 0;
    DECLARE v_notificaciones INT DEFAULT 0;
    DECLARE v_sin_notificaciones INT DEFAULT 0;
    DECLARE v_estados INT DEFAULT 0;
    DECLARE v_proximas INT DEFAULT 0;
    DECLARE v_completadas INT DEFAULT 0;
    DECLARE v_canceladas INT DEFAULT 0;
    DECLARE v_sin_historial INT DEFAULT 0;
    DECLARE v_inactivos INT DEFAULT 0;
    DECLARE v_medicos_invalidos INT DEFAULT 0;
    DECLARE v_tokens_recuperacion INT DEFAULT 0;

    SELECT COUNT(*) INTO v_tablas
    FROM information_schema.tables
    WHERE table_schema = DATABASE() AND table_type = 'BASE TABLE';

    SELECT COUNT(*) INTO v_funciones
    FROM information_schema.routines
    WHERE routine_schema = DATABASE() AND routine_type = 'FUNCTION';

    SELECT COUNT(*) INTO v_procedimientos
    FROM information_schema.routines
    WHERE routine_schema = DATABASE()
      AND routine_type = 'PROCEDURE'
      AND routine_name <> 'sp_verificar_instalacion_temporal';

    SELECT COUNT(*) INTO v_vistas
    FROM information_schema.views
    WHERE table_schema = DATABASE();

    SELECT COUNT(*) INTO v_triggers
    FROM information_schema.triggers
    WHERE trigger_schema = DATABASE();

    SELECT COUNT(*) INTO v_usuarios FROM usuarios;
    SELECT COUNT(*) INTO v_tokens_recuperacion FROM password_reset_tokens;
    SELECT COUNT(*) INTO v_pacientes FROM pacientes;
    SELECT COUNT(*) INTO v_medicos FROM medicos;
    SELECT COUNT(*) INTO v_especialidades FROM especialidades;
    SELECT COUNT(*) INTO v_horarios FROM horarios_medicos;
    SELECT COUNT(*) INTO v_citas FROM citas;
    SELECT COUNT(*) INTO v_historial FROM citas_historial;
    SELECT COUNT(*) INTO v_notificaciones FROM notificaciones_config;

    SELECT COUNT(*) INTO v_sin_notificaciones
    FROM pacientes p
    LEFT JOIN notificaciones_config n ON n.id_usuario = p.id_usuario
    WHERE n.id_usuario IS NULL;

    SELECT COUNT(DISTINCT estado) INTO v_estados FROM citas;
    SELECT COUNT(*) INTO v_proximas
    FROM citas
    WHERE estado IN ('programada', 'confirmada', 'reprogramada')
      AND TIMESTAMP(fecha, hora) > NOW();
    SELECT COUNT(*) INTO v_completadas FROM citas WHERE estado = 'completada';
    SELECT COUNT(*) INTO v_canceladas FROM citas WHERE estado = 'cancelada';

    SELECT COUNT(*) INTO v_sin_historial
    FROM citas c
    WHERE c.estado IN ('completada', 'cancelada', 'reprogramada', 'no_asistio')
      AND NOT EXISTS (
          SELECT 1
          FROM citas_historial h
          WHERE h.id_cita = c.id_cita
            AND h.estado_nuevo = c.estado
      );

    SELECT COUNT(*) INTO v_inactivos FROM usuarios WHERE activo = 0;
    SELECT COUNT(*) INTO v_medicos_invalidos
    FROM medicos
    WHERE consultorio IS NULL OR TRIM(consultorio) = ''
       OR duracion_consulta_min IS NULL OR duracion_consulta_min = 0;

    SELECT 'tablas base' AS verificacion, v_tablas AS actual, 9 AS esperado, IF(v_tablas = 9, 'OK', 'ERROR') AS resultado
    UNION ALL SELECT 'funciones', v_funciones, 5, IF(v_funciones >= 5, 'OK', 'ERROR')
    UNION ALL SELECT 'procedimientos', v_procedimientos, 22, IF(v_procedimientos >= 22, 'OK', 'ERROR')
    UNION ALL SELECT 'vistas', v_vistas, 7, IF(v_vistas >= 7, 'OK', 'ERROR')
    UNION ALL SELECT 'triggers del instalador actual', v_triggers, 0, IF(v_triggers = 0, 'OK', 'ERROR')
    UNION ALL SELECT 'usuarios demo', v_usuarios, 10, IF(v_usuarios = 10, 'OK', 'ERROR')
    UNION ALL SELECT 'tokens de recuperacion iniciales', v_tokens_recuperacion, 0, IF(v_tokens_recuperacion = 0, 'OK', 'ERROR')
    UNION ALL SELECT 'pacientes demo', v_pacientes, 4, IF(v_pacientes = 4, 'OK', 'ERROR')
    UNION ALL SELECT 'medicos demo', v_medicos, 5, IF(v_medicos = 5, 'OK', 'ERROR')
    UNION ALL SELECT 'especialidades demo', v_especialidades, 5, IF(v_especialidades = 5, 'OK', 'ERROR')
    UNION ALL SELECT 'horarios demo', v_horarios, 26, IF(v_horarios = 26, 'OK', 'ERROR')
    UNION ALL SELECT 'citas demo', v_citas, 7, IF(v_citas = 7, 'OK', 'ERROR')
    UNION ALL SELECT 'historial demo', v_historial, 6, IF(v_historial = 6, 'OK', 'ERROR')
    UNION ALL SELECT 'configuraciones de notificacion', v_notificaciones, 10, IF(v_notificaciones = 10, 'OK', 'ERROR')
    UNION ALL SELECT 'pacientes sin configuracion', v_sin_notificaciones, 0, IF(v_sin_notificaciones = 0, 'OK', 'ERROR')
    UNION ALL SELECT 'estados distintos de cita', v_estados, 7, IF(v_estados = 7, 'OK', 'ERROR')
    UNION ALL SELECT 'citas futuras activas', v_proximas, 1, IF(v_proximas >= 1, 'OK', 'ERROR')
    UNION ALL SELECT 'citas completadas', v_completadas, 1, IF(v_completadas >= 1, 'OK', 'ERROR')
    UNION ALL SELECT 'citas canceladas', v_canceladas, 1, IF(v_canceladas >= 1, 'OK', 'ERROR')
    UNION ALL SELECT 'citas sin historial de estado', v_sin_historial, 0, IF(v_sin_historial = 0, 'OK', 'ERROR')
    UNION ALL SELECT 'usuarios inactivos', v_inactivos, 1, IF(v_inactivos >= 1, 'OK', 'ERROR')
    UNION ALL SELECT 'medicos sin consultorio/duracion', v_medicos_invalidos, 0, IF(v_medicos_invalidos = 0, 'OK', 'ERROR');

    IF v_tablas <> 9 OR v_funciones < 5 OR v_procedimientos < 22 OR v_vistas < 7
       OR v_triggers <> 0 OR v_usuarios <> 10 OR v_tokens_recuperacion <> 0
       OR v_pacientes <> 4 OR v_medicos <> 5
       OR v_especialidades <> 5 OR v_horarios <> 26 OR v_citas <> 7 OR v_historial <> 6
       OR v_notificaciones <> 10 OR v_sin_notificaciones <> 0 OR v_estados <> 7
       OR v_proximas < 1 OR v_completadas < 1 OR v_canceladas < 1
       OR v_sin_historial <> 0 OR v_inactivos < 1 OR v_medicos_invalidos <> 0 THEN
        SIGNAL SQLSTATE '45000'
        SET MESSAGE_TEXT = 'La verificacion de instalacion encontro diferencias.';
    END IF;
END //

DELIMITER ;

CALL sp_verificar_instalacion_temporal();
DROP PROCEDURE sp_verificar_instalacion_temporal;
