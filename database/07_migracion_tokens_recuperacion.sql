-- Migracion aditiva para instalaciones existentes.
-- No elimina ni modifica los datos actuales.
USE sistema_citas;

CREATE TABLE IF NOT EXISTS password_reset_tokens (
  id_token   BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  id_usuario INT NOT NULL,
  token_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  creado_en  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  expira_en  DATETIME NOT NULL,
  usado_en   DATETIME DEFAULT NULL,
  PRIMARY KEY (id_token),
  UNIQUE KEY uq_password_reset_token_hash (token_hash),
  KEY idx_password_reset_user_created (id_usuario, creado_en),
  CONSTRAINT fk_password_reset_usuario
    FOREIGN KEY (id_usuario) REFERENCES usuarios (id_usuario) ON DELETE CASCADE
) ENGINE=InnoDB;
