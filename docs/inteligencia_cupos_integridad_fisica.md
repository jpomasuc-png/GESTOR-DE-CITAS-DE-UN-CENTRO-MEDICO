# Inteligencia de Cupos e Integridad Física

Este documento explica cómo el sistema calcula dinámicamente la disponibilidad de horarios (**Inteligencia de Cupos**) y cómo garantiza la consistencia de los datos directamente en el motor MariaDB/MySQL (**Integridad Física**).

---

## 1. Inteligencia de Cupos

La disponibilidad de citas no se almacena en una tabla estática de cupos pregenerados. En su lugar, se calcula en tiempo real combinando la jornada semanal del médico, la duración configurada por consulta, los bloqueos puntuales por fecha y las citas activas ya reservadas.

### 1.1 Modelo dual de horarios (`horarios_medicos`)

La tabla [`horarios_medicos`](../database/sistema_citas_completo.sql) unifica dos tipos de registros mediante la columna `tipo ENUM('regular', 'excepcion')`:

| Tipo | Campos clave | Propósito | Procedimiento asociado |
|---|---|---|---|
| `regular` | `dia_semana` (`1` = Domingo .. `7` = Sábado, compatible con `DAYOFWEEK()`), `fecha IS NULL` | Define la jornada laboral recurrente del médico | `sp_guardar_horario_regular_medico` |
| `excepcion` | `fecha IS NOT NULL`, `dia_semana IS NULL`, `motivo` | Bloquea una franja horaria en una fecha puntual (vacaciones, permiso, evento) | `sp_bloquear_fecha_medico` / `sp_eliminar_excepcion_horario` |

Cada médico posee además su propia duración de consulta en `medicos.duracion_consulta_min` (`SMALLINT UNSIGNED`, valor por defecto `30`).

### 1.2 Algoritmo de generación de slots libres

El cálculo real de horarios disponibles se ejecuta en [`sp_obtener_horarios_disponibles_medico`](../database/sistema_citas_completo.sql):

```mermaid
flowchart TD
    A["Entrada: id_medico, fecha"] --> B["Calcular dia = DAYOFWEEK(fecha) y obtener duracion_consulta_min"]
    B --> C["Intervalo v_intervalo = SEC_TO_TIME(duracion * 60)"]
    C --> D["Abrir cursor sobre bloques regular activos de ese dia"]
    D --> E["Iterar slot v_hora hasta v_hora_fin <= hora_fin del bloque"]
    E --> F{"Existe cita activa solapada en citas?"}
    F -- "Si (v_ocupado > 0)" --> I["Descartar slot"]
    F -- "No" --> G{"Existe excepcion activa solapada en horarios_medicos?"}
    G -- "Si (v_bloqueado > 0)" --> I
    G -- "No" --> H["INSERT IGNORE en tmp_horarios_disponibles"]
    I --> J["Avanzar v_hora = v_hora_fin"]
    H --> J
    J --> E
```

Aspectos clave del algoritmo:
1. **Detección por solapamiento de intervalos (no solo por hora exacta):**
   - Para citas activas (`programada`, `confirmada`, `en_curso`, `reprogramada`), comprueba `hora < v_hora_fin AND ADDTIME(hora, v_intervalo) > v_hora`.
   - Para excepciones activas (`tipo = 'excepcion'`, `activo = 1`), comprueba `hora_inicio < v_hora_fin AND hora_fin > v_hora`.
   - De este modo, si un médico bloquea por ejemplo `10:15` a `11:15`, cualquier slot que se cruce con esa franja queda descartado automáticamente.
2. **Deduplicación automática:** `tmp_horarios_disponibles` define `hora_inicio TIME NOT NULL PRIMARY KEY` y usa `INSERT IGNORE`, evitando duplicados si existieran bloques contiguos o solapados.
3. **Vista resumen de capacidad a 15 días (`vw_disponibilidad_medico`):** Proyecta los próximos 15 días (`CURDATE()` a `CURDATE() + 14`), excluye mediante `NOT EXISTS` los bloques afectados por una excepción y calcula `slots_libres` con `GREATEST(FLOOR(TIMESTAMPDIFF(MINUTE, hm.hora_inicio, hm.hora_fin) / m.duracion_consulta_min) - COUNT(c.id_cita), 0)`.

### 1.3 Protección bidireccional al bloquear fechas

En `sp_bloquear_fecha_medico`:
- No permite bloqueos en fechas pasadas (`p_fecha < CURDATE()`) ni rangos inválidos (`p_hora_inicio >= p_hora_fin`).
- Verifica antes de insertar la excepción que **no existan citas activas** dentro del rango (`hora >= p_hora_inicio AND hora < p_hora_fin`), impidiendo que un bloqueo deje citas ya confirmadas en conflicto.

### 1.4 Flujo completo Frontend -> Backend -> BD

1. En el cliente ([`main.js`](../frontend/assets/js/main.js)), tanto al agendar (`paciente-agendar`) como al reprogramar (`setupRescheduleDialog`), el campo de fecha fija `min` al día siguiente y dispara `GET ?action=horarios-disponibles&id_medico=...&fecha=...` al cambiar médico o fecha.
2. [`CitaController::horariosDisponibles()`](../backend/controllers/CitaController.php) delega en [`Cita::getHorariosDisponibles()`](../backend/models/Cita.php), que invoca `CALL sp_obtener_horarios_disponibles_medico(?, ?)`, vacía los rowsets con `drain_statement()` y formatea cada hora a `HH:MM`.
3. Aunque la UI solo muestra slots libres y fechas futuras, el servidor vuelve a validar todas las reglas al confirmar la reserva o reprogramación (defensa en profundidad).

---

## 2. Integridad Física

La integridad de los datos no depende únicamente de validaciones en JavaScript o PHP: las invariantes críticas están reforzadas físicamente en el esquema `InnoDB`, restricciones `CHECK`, triggers y transacciones ACID.

### 2.1 Prevención atómica de doble reserva (`reserva_activa` + `UNIQUE KEY`)

La tabla `citas` en [`sistema_citas_completo.sql`](../database/sistema_citas_completo.sql) implementa una columna generada almacenada (`STORED`) combinada con un índice único compuesto:

```sql
reserva_activa TINYINT(1) AS (
    IF(estado IN ('programada', 'confirmada', 'en_curso', 'reprogramada'), 1, NULL)
) STORED,
...
UNIQUE KEY uq_citas_reserva_activa (id_medico, fecha, hora, reserva_activa)
```

Cómo garantiza la integridad física ante concurrencia:
- Mientras una cita está en estado activo (`programada`, `confirmada`, `en_curso`, `reprogramada`), `reserva_activa` toma el valor `1`. Si dos peticiones simultáneas intentan reservar al mismo médico en la misma fecha y hora, la segunda falla físicamente en el motor con el código MySQL `1062` (`Duplicate entry` sobre `uq_citas_reserva_activa`).
- Cuando la cita pasa a un estado no activo (`completada`, `cancelada`, `no_asistio`), MariaDB/MySQL recalcula `reserva_activa` a `NULL`. Como los índices `UNIQUE` permiten múltiples valores `NULL`, el horario queda liberado automáticamente para nuevas reservas sin borrar ni perder el registro histórico.

### 2.2 Transacciones y validaciones en Procedimientos Almacenados

Los procedimientos críticos (`sp_registrar_cita`, `sp_cancelar_cita`, `sp_reprogramar_cita`, `sp_atender_cita_medica`, `sp_admin_cambiar_estado_cita`, `sp_bloquear_fecha_medico`, `sp_registrar_medico`) operan bajo:

```sql
DECLARE EXIT HANDLER FOR SQLEXCEPTION
BEGIN
    ROLLBACK;
    RESIGNAL;
END;
START TRANSACTION;
...
COMMIT;
```

En particular:
- **`sp_registrar_cita`** verifica: campos obligatorios, regla de 24 horas (`fn_validar_anticipacion_24h` >= 1440 minutos), paciente y médico activos (`usuarios.activo = 1`), horario regular válido, ausencia de excepción, ausencia de choque del médico y **ausencia de choque del paciente** (evitando que un mismo paciente reserve dos citas simultáneas).
- **`sp_reprogramar_cita`** exige que el estado sea reprogramable (`programada`, `confirmada`, `reprogramada`), valida anticipación de 24 h tanto sobre la cita original como sobre la nueva fecha/hora, comprueba autorización del actor (administrador, paciente propietario o médico asignado), valida horario/excepciones y descarta choques de médico y paciente excluyendo `id_cita <> p_id_cita`.

### 2.3 Máquina de estados y reglas invariantes en Triggers

Incluso si se ejecutara un `UPDATE` o `INSERT` directo fuera de los procedimientos almacenados, los triggers ([`06_triggers.sql`](../database/06_triggers.sql) y [`sistema_citas_completo.sql`](../database/sistema_citas_completo.sql)) bloquean estados ilegales con `SIGNAL SQLSTATE '45000'`:

```mermaid
stateDiagram-v2
    [*] --> programada
    programada --> confirmada
    programada --> en_curso
    programada --> completada
    programada --> cancelada
    programada --> reprogramada
    programada --> no_asistio

    confirmada --> en_curso
    confirmada --> completada
    confirmada --> cancelada
    confirmada --> reprogramada
    confirmada --> no_asistio

    reprogramada --> programada
    reprogramada --> confirmada
    reprogramada --> en_curso
    reprogramada --> completada
    reprogramada --> cancelada
    reprogramada --> no_asistio

    en_curso --> completada
    en_curso --> no_asistio

    completada --> [*]
    cancelada --> [*]
    no_asistio --> [*]
```

Resumen de los 5 triggers activos:
1. **`trg_citas_before_update`:**
   - Hace inmutables (`estado`, `fecha`, `hora`) las citas terminales (`completada`, `cancelada`, `no_asistio`).
   - Valida las transiciones permitidas según el diagrama anterior.
   - Si cambia `fecha` o `hora`, exige `fn_validar_anticipacion_24h` tanto en el horario anterior (`OLD`) como en el nuevo (`NEW`).
2. **`trg_horarios_before_insert` y `trg_horarios_before_update`:**
   - Exigen `hora_inicio < hora_fin`.
   - Exigen exclusión mutua entre horario `regular` (`dia_semana` 1..7, `fecha IS NULL`) y `excepcion` (`fecha IS NOT NULL`, `dia_semana IS NULL`).
3. **`trg_usuarios_before_update`:**
   - Impide desactivar (`activo = 0`) o cambiar el rol del último administrador activo en el sistema.
4. **`trg_usuarios_after_insert`:**
   - Crea automáticamente con `INSERT IGNORE` la configuración inicial en `notificaciones_config` para cada nuevo usuario.

### 2.4 Restricciones `CHECK`, claves foráneas, baja lógica y auditoría

- **Restricciones `CHECK` a nivel de esquema:**
  - `usuarios`: `activo IN (0, 1)`, longitud de `dni` entre 6 y 20 caracteres, `telefono` nulo o entre 6 y 20 caracteres, además de índices `UNIQUE` en `email` y `dni`.
  - `pacientes`: `tipo_sangre` restringido a `'A+'`, `'A-'`, `'B+'`, `'B-'`, `'AB+'`, `'AB-'`, `'O+'`, `'O-'`.
  - `medicos`: `duracion_consulta_min > 0` y `consultorio` no vacío.
  - `horarios_medicos`: `hora_inicio < hora_fin`, consistencia de `tipo` y `activo IN (0, 1)`.
  - `notificaciones_config`: banderas booleanas `IN (0, 1)`.
  - `citas_historial`: `estado_nuevo` restringido a los 7 estados válidos.
- **Integridad referencial y preservación clínica:**
  - Las tablas dependientes del perfil (`pacientes`, `medicos`, `horarios_medicos`, `notificaciones_config`, `password_reset_tokens`, `citas_historial`) usan `ON DELETE CASCADE`.
  - `citas` mantiene claves foráneas **sin** `ON DELETE CASCADE` hacia `pacientes` y `medicos`, impidiendo borrar registros maestros con citas asociadas.
  - La desactivación de cuentas se realiza como **baja lógica** (`usuarios.activo = 0` mediante `sp_cambiar_estado_usuario`), preservando todo el historial médico.
  - Cada cambio de estado registra trazabilidad en `citas_historial` (`estado_ant`, `estado_nuevo`, `cambiado_por`, `motivo`, `observacion`, `cambiado_en`).

### 2.5 Traducción de errores físicos en la API PHP

Cuando el motor rechaza una operación, [`api.php`](../backend/routes/api.php) captura la `PDOException` y [`db_error_message()`](../backend/helpers/functions.php) mapea los códigos físicos a respuestas HTTP `400` comprensibles:
- **`SQLSTATE '45000'`:** devuelve el mensaje exacto emitido por `SIGNAL` en los procedimientos o triggers.
- **Código driver `1062` (duplicado):** identifica restricciones como `email`, `dni` o `uq_citas_reserva_activa` (*"El médico ya tiene una cita reservada en esa fecha y hora."*).
- **Código driver `4025` (`CHECK` constraint):** identifica fallos en `chk_usuarios_dni`, `chk_usuarios_telefono`, `chk_paciente_tipo_sangre` o `chk_horario_rango`.
