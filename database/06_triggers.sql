USE sistema_citas;

-- ====================================================================
-- 06. CREACION DE TRIGGERS
-- --------------------------------------------------------------------

-- ───────────────────────────────────────────────────────────────────────────────────
-- 1. TRIGGER: Antes de insertar usuarios
-- Envia señal de confirmación de registro a usuarios nuevos
-- ───────────────────────────────────────────────────────────────────────────────────
DELIMITER //
DROP TRIGGER IF EXISTS trg_usuarios_after_insert;
CREATE TRIGGER trg_usuarios_after_insert ON usuarios
AFTER INSERT AS
BEGIN
    SELECT id_usuario AS usuario_id, FROM usuarios u
    INNER JOIN notificaciones_config n ON u.id_usuario = n.id_usuario;
    INSERT INTO notificaciones_config(id_usuario, notif_email, notif_whatsapp, recordatorio_24h, recordatorio_2h) VALUES (usuario_id, 1, 1, 0, 0);
END;
DELIMITER ;

-- ───────────────────────────────────────────────────────────────────────────────────
-- 2. TRIGGER: Validar horario
-- Validar que el horario de inicio sea menor que el horario fin
-- ───────────────────────────────────────────────────────────────────────────────────
DELIMITER //
DROP TRIGGER IF EXISTS trg_horarios_before_insert;
CREATE TRIGGER trg_horarios_before_insert
BEFORE INSERT ON horarios_medicos
FOR EACH ROW
BEGIN
	WHERE hora_inicio < hora_fin;
END;
DELIMITER ;

-- ───────────────────────────────────────────────────────────────────────────────────
-- 3. TRIGGER: Asignar hora por defecto
-- Asignar un horario por defecto si la hora de inicio es mayor a la hora fin
-- ───────────────────────────────────────────────────────────────────────────────────
DELIMITER //
DROP TRIGGER IF EXISTS trg_horarios_before_update;
CREATE TRIGGER trg_horarios_before_update 
BEFORE UPDATE ON horarios_medicos
FOR EACH ROW
BEGIN
	IF hora_inicio > hora_fin THEN
		SET NEW.hora_inicio = hora_fin - 1;
	END IF
END;
DELIMITER ;

-- ───────────────────────────────────────────────────────────────────────────────────
-- 4. TRIGGER: Validar transicciones
-- Evitar cambios directos que salten las reglas de negocio(no se puede actualizar hasta las 24h)
-- ───────────────────────────────────────────────────────────────────────────────────
DELIMITER //
DROP TRIGGER IF EXISTS trg_citas_before_update
CREATE TRIGGER trg_citas_before_update
FOR EACH NOW
BEFORE UPDATE ON 
BEGIN
	WHERE (HOUR(CURDATE) - HOUR(actualizado_en)) > 24;
END;
DELIMITER ;

-- ───────────────────────────────────────────────────────────────────────────────────
-- 6. TRIGGER: Impedir cambiar rol
-- Impide que se desactive o cambie el rolde último administrador activo
-- ───────────────────────────────────────────────────────────────────────────────────
DELIMITER //
DROP TRIGGER IF EXISTS trg_usuarios_before_update
CREATE TRIGGER trg_usuarios_before_update
FOR EACH NOW
BEFORE UPDATE ON 
BEGIN
	WHERE NEW.rol = OLD.rol;
END;
DELIMITER ;
