-- =============================================================
-- 06. CREACION DE TRIGGERS
-- Requiere: 01_esquema.sql y 02_funciones.sql (o sistema_citas_completo.sql)
-- =============================================================
SET NAMES utf8mb4;
USE sistema_citas;

-- ─────────────────────────────────────────────────────────────
-- 1. TRIGGER: Crear configuracion de notificaciones al insertar usuario
-- ─────────────────────────────────────────────────────────────
DROP TRIGGER IF EXISTS trg_usuarios_after_insert;
DELIMITER //
CREATE TRIGGER trg_usuarios_after_insert
AFTER INSERT ON usuarios
FOR EACH ROW
BEGIN
    INSERT IGNORE INTO notificaciones_config
        (id_usuario, notif_email, notif_whatsapp, recordatorio_24h, recordatorio_2h)
    VALUES
        (NEW.id_usuario, 1, 0, 1, 0);
END //
DELIMITER ;

-- ─────────────────────────────────────────────────────────────
-- 2. TRIGGER: Validar horario medico al insertar
-- ─────────────────────────────────────────────────────────────
DROP TRIGGER IF EXISTS trg_horarios_before_insert;
DELIMITER //
CREATE TRIGGER trg_horarios_before_insert
BEFORE INSERT ON horarios_medicos
FOR EACH ROW
BEGIN
    IF NEW.hora_inicio >= NEW.hora_fin THEN
        SIGNAL SQLSTATE '45000'
        SET MESSAGE_TEXT = 'ERROR: La hora de inicio debe ser menor que la hora de fin.';
    END IF;

    IF NEW.tipo = 'regular'
       AND (NEW.dia_semana IS NULL OR NEW.dia_semana NOT BETWEEN 1 AND 7 OR NEW.fecha IS NOT NULL) THEN
        SIGNAL SQLSTATE '45000'
        SET MESSAGE_TEXT = 'ERROR: Un horario regular requiere dia_semana (1-7) y fecha nula.';
    END IF;

    IF NEW.tipo = 'excepcion'
       AND (NEW.fecha IS NULL OR NEW.dia_semana IS NOT NULL) THEN
        SIGNAL SQLSTATE '45000'
        SET MESSAGE_TEXT = 'ERROR: Una excepcion de horario requiere fecha y dia_semana nulo.';
    END IF;
END //
DELIMITER ;

-- ─────────────────────────────────────────────────────────────
-- 3. TRIGGER: Validar horario medico al actualizar
-- ─────────────────────────────────────────────────────────────
DROP TRIGGER IF EXISTS trg_horarios_before_update;
DELIMITER //
CREATE TRIGGER trg_horarios_before_update
BEFORE UPDATE ON horarios_medicos
FOR EACH ROW
BEGIN
    IF NEW.hora_inicio >= NEW.hora_fin THEN
        SIGNAL SQLSTATE '45000'
        SET MESSAGE_TEXT = 'ERROR: La hora de inicio debe ser menor que la hora de fin.';
    END IF;

    IF NEW.tipo = 'regular'
       AND (NEW.dia_semana IS NULL OR NEW.dia_semana NOT BETWEEN 1 AND 7 OR NEW.fecha IS NOT NULL) THEN
        SIGNAL SQLSTATE '45000'
        SET MESSAGE_TEXT = 'ERROR: Un horario regular requiere dia_semana (1-7) y fecha nula.';
    END IF;

    IF NEW.tipo = 'excepcion'
       AND (NEW.fecha IS NULL OR NEW.dia_semana IS NOT NULL) THEN
        SIGNAL SQLSTATE '45000'
        SET MESSAGE_TEXT = 'ERROR: Una excepcion de horario requiere fecha y dia_semana nulo.';
    END IF;
END //
DELIMITER ;

-- ─────────────────────────────────────────────────────────────
-- 4. TRIGGER: Validar transiciones de estado y regla de 24h en citas
-- ─────────────────────────────────────────────────────────────
DROP TRIGGER IF EXISTS trg_citas_before_update;
DELIMITER //
CREATE TRIGGER trg_citas_before_update
BEFORE UPDATE ON citas
FOR EACH ROW
BEGIN
    DECLARE v_transicion_valida TINYINT DEFAULT 0;

    IF OLD.estado IN ('completada', 'cancelada', 'no_asistio')
       AND (NEW.estado <> OLD.estado OR NEW.fecha <> OLD.fecha OR NEW.hora <> OLD.hora) THEN
        SIGNAL SQLSTATE '45000'
        SET MESSAGE_TEXT = 'ERROR: No se puede modificar una cita en estado terminal.';
    END IF;

    IF NEW.estado <> OLD.estado THEN
        IF (OLD.estado = 'programada'
                AND NEW.estado IN ('confirmada', 'en_curso', 'completada', 'cancelada', 'reprogramada', 'no_asistio'))
           OR (OLD.estado = 'confirmada'
                AND NEW.estado IN ('en_curso', 'completada', 'cancelada', 'reprogramada', 'no_asistio'))
           OR (OLD.estado = 'reprogramada'
                AND NEW.estado IN ('programada', 'confirmada', 'en_curso', 'completada', 'cancelada', 'no_asistio'))
           OR (OLD.estado = 'en_curso'
                AND NEW.estado IN ('completada', 'no_asistio')) THEN
            SET v_transicion_valida = 1;
        END IF;

        IF v_transicion_valida = 0 THEN
            SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'ERROR: Transicion de estado de cita no permitida.';
        END IF;
    END IF;

    IF NEW.fecha <> OLD.fecha OR NEW.hora <> OLD.hora THEN
        IF fn_validar_anticipacion_24h(OLD.fecha, OLD.hora) = 0
           OR fn_validar_anticipacion_24h(NEW.fecha, NEW.hora) = 0 THEN
            SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'ERROR: No se puede reprogramar una cita con menos de 24 horas de anticipacion.';
        END IF;
    END IF;
END //
DELIMITER ;

-- ─────────────────────────────────────────────────────────────
-- 5. TRIGGER: Impedir desactivar o cambiar el rol del ultimo admin activo
-- ─────────────────────────────────────────────────────────────
DROP TRIGGER IF EXISTS trg_usuarios_before_update;
DELIMITER //
CREATE TRIGGER trg_usuarios_before_update
BEFORE UPDATE ON usuarios
FOR EACH ROW
BEGIN
    DECLARE v_otros_admins INT DEFAULT 0;

    IF OLD.rol = 'admin' AND OLD.activo = 1
       AND (NEW.rol <> 'admin' OR NEW.activo = 0) THEN
        SELECT COUNT(*) INTO v_otros_admins
        FROM usuarios
        WHERE rol = 'admin'
          AND activo = 1
          AND id_usuario <> OLD.id_usuario;

        IF v_otros_admins = 0 THEN
            SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'ERROR: No se puede desactivar ni cambiar el rol del ultimo administrador activo.';
        END IF;
    END IF;
END //
DELIMITER ;
