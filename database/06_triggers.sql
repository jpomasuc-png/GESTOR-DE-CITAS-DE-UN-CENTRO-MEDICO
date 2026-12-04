-- Triggers de la base de datos sistema_citas
USE sistema_citas;

-- 1. Crear configuracion de notificaciones automaticamente al registrar un usuario
DROP TRIGGER IF EXISTS trg_usuarios_after_insert;
DELIMITER //
CREATE TRIGGER trg_usuarios_after_insert
AFTER INSERT ON usuarios
FOR EACH ROW
BEGIN
    SELECT id_usuario AS usuario_id, FROM usuarios u
    INNER JOIN notificaciones_config n ON u.id_usuario = n.id_usuario;
    INSERT INTO notificaciones_config(id_usuario, notif_email, notif_whatsapp, recordatorio_24h, recordatorio_2h) VALUES (usuario_id, 1, 1, 0, 0);
END;
DELIMITER ;

-- 2. Validar horario medico antes de insertar
DROP TRIGGER IF EXISTS trg_horarios_before_insert;
DELIMITER //
CREATE TRIGGER trg_horarios_before_insert
BEFORE INSERT ON horarios_medicos
FOR EACH ROW
BEGIN
    IF NEW.hora_inicio >= NEW.hora_fin THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'La hora de inicio debe ser menor que la hora de fin.';
    END IF;

    IF NEW.tipo = 'regular' AND (NEW.dia_semana IS NULL OR NEW.dia_semana NOT BETWEEN 1 AND 7 OR NEW.fecha IS NOT NULL) THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Un horario regular requiere dia de semana (1 a 7) y sin fecha.';
    END IF;

    IF NEW.tipo = 'excepcion' AND (NEW.fecha IS NULL OR NEW.dia_semana IS NOT NULL) THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Una excepcion de horario requiere fecha y sin dia de semana.';
    END IF;
END //
DELIMITER ;

-- 3. Validar horario medico antes de actualizar
DROP TRIGGER IF EXISTS trg_horarios_before_update;
DELIMITER //
CREATE TRIGGER trg_horarios_before_update
BEFORE UPDATE ON horarios_medicos
FOR EACH ROW
BEGIN
    IF NEW.hora_inicio >= NEW.hora_fin THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'La hora de inicio debe ser menor que la hora de fin.';
    END IF;

    IF NEW.tipo = 'regular' AND (NEW.dia_semana IS NULL OR NEW.dia_semana NOT BETWEEN 1 AND 7 OR NEW.fecha IS NOT NULL) THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Un horario regular requiere dia de semana (1 a 7) y sin fecha.';
    END IF;

    IF NEW.tipo = 'excepcion' AND (NEW.fecha IS NULL OR NEW.dia_semana IS NOT NULL) THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Una excepcion de horario requiere fecha y sin dia de semana.';
    END IF;
END //
DELIMITER ;

-- 4. Validar cambios de estado y anticipacion de 24h al actualizar citas
DROP TRIGGER IF EXISTS trg_citas_before_update;
DELIMITER //
CREATE TRIGGER trg_citas_before_update
BEFORE UPDATE ON citas
FOR EACH ROW
BEGIN
    DECLARE v_valido TINYINT DEFAULT 0;

    -- No permitir cambios en citas finalizadas o canceladas
    IF OLD.estado IN ('completada', 'cancelada', 'no_asistio')
       AND (NEW.estado <> OLD.estado OR NEW.fecha <> OLD.fecha OR NEW.hora <> OLD.hora) THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'No se puede modificar una cita finalizada o cancelada.';
    END IF;

    -- Validar transicion de estado
    IF NEW.estado <> OLD.estado THEN
        IF (OLD.estado = 'programada' AND NEW.estado IN ('confirmada', 'en_curso', 'completada', 'cancelada', 'reprogramada', 'no_asistio'))
           OR (OLD.estado = 'confirmada' AND NEW.estado IN ('en_curso', 'completada', 'cancelada', 'reprogramada', 'no_asistio'))
           OR (OLD.estado = 'reprogramada' AND NEW.estado IN ('programada', 'confirmada', 'en_curso', 'completada', 'cancelada', 'no_asistio'))
           OR (OLD.estado = 'en_curso' AND NEW.estado IN ('completada', 'no_asistio')) THEN
            SET v_valido = 1;
        END IF;

        IF v_valido = 0 THEN
            SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Cambio de estado de cita no permitido.';
        END IF;
    END IF;

    -- Si cambia fecha u hora, exigir 24 horas de anticipacion
    IF NEW.fecha <> OLD.fecha OR NEW.hora <> OLD.hora THEN
        IF fn_validar_anticipacion_24h(OLD.fecha, OLD.hora) = 0
           OR fn_validar_anticipacion_24h(NEW.fecha, NEW.hora) = 0 THEN
            SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'No se puede reprogramar una cita con menos de 24 horas de anticipacion.';
        END IF;
    END IF;
END //
DELIMITER ;

-- 5. Evitar desactivar o cambiar el rol del ultimo administrador activo
DROP TRIGGER IF EXISTS trg_usuarios_before_update;
DELIMITER //
CREATE TRIGGER trg_usuarios_before_update
BEFORE UPDATE ON usuarios
FOR EACH ROW
BEGIN
    DECLARE v_admins INT DEFAULT 0;

    IF OLD.rol = 'admin' AND OLD.activo = 1 AND (NEW.rol <> 'admin' OR NEW.activo = 0) THEN
        SELECT COUNT(*) INTO v_admins
        FROM usuarios
        WHERE rol = 'admin' AND activo = 1 AND id_usuario <> OLD.id_usuario;

        IF v_admins = 0 THEN
            SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'No se puede desactivar ni cambiar el rol del ultimo administrador activo.';
        END IF;
    END IF;
END //
DELIMITER ;
