# Procedimientos Almacenados (SPs) Más Importantes

El proyecto define **32 procedimientos almacenados** en [`database/sistema_citas_completo.sql`](../database/sistema_citas_completo.sql) para encapsular operaciones CRUD, validaciones de negocio, cálculo de cupos, auditoría y métricas.

---

## 1. Patrón de integración con PHP (`PDO`)

Desde la capa de modelos ([`Usuario.php`](../backend/models/Usuario.php), [`Paciente.php`](../backend/models/Paciente.php), [`Medico.php`](../backend/models/Medico.php), [`Cita.php`](../backend/models/Cita.php)):
1. Todos los SPs se ejecutan mediante sentencias preparadas (`CALL sp_nombre(?, ...)`).
2. Tras cada ejecución se invoca [`drain_statement($stmt)`](../backend/helpers/functions.php) para consumir posibles conjuntos de resultados adicionales de MySQL/MariaDB y cerrar el cursor sin bloquear consultas posteriores en la misma conexión.
3. Cuando un SP rechaza una regla de negocio mediante `SIGNAL SQLSTATE '45000'`, [`api.php`](../backend/routes/api.php) lo captura como `PDOException` y [`db_error_message()`](../backend/helpers/functions.php) devuelve HTTP `400` con el mensaje limpio para el cliente.

---

## 2. Los procedimientos almacenados más importantes

### 2.1 Núcleo de citas y reglas de negocio

#### 1. `sp_registrar_cita(p_paciente_id, p_medico_id, p_fecha, p_hora, p_motivo)`
- **Uso en backend:** `Cita::registrar()` -> `POST ?action=cita-crear` ([`CitaController.php`](../backend/controllers/CitaController.php)).
- **Transaccionalidad:** `START TRANSACTION` con `EXIT HANDLER FOR SQLEXCEPTION` (`ROLLBACK; RESIGNAL;`).
- **Validaciones que encapsula:**
  1. Presencia de `fecha`, `hora` y `motivo` no vacío.
  2. Anticipación mínima de 24 horas (`p_fecha >= CURDATE()` y `fn_validar_anticipacion_24h(p_fecha, p_hora) = 1`).
  3. Existencia y estado activo (`usuarios.activo = 1`) tanto del paciente como del médico.
  4. El médico atiende ese día de la semana (`DAYOFWEEK(p_fecha)`) con horario `regular` activo.
  5. La hora solicitada cae dentro de `[hora_inicio, hora_fin)`.
  6. No existe un bloqueo (`tipo = 'excepcion'`) activo que cubra esa fecha y hora.
  7. No hay choque de cita activa para el médico ni para el paciente en esa fecha y hora.
- **Resultado:** Inserta la cita en estado `'programada'`.

#### 2. `sp_obtener_horarios_disponibles_medico(p_id_medico, p_fecha)`
- **Uso en backend:** `Cita::getHorariosDisponibles()` -> `GET ?action=horarios-disponibles` ([`CitaController.php`](../backend/controllers/CitaController.php)).
- **Qué resuelve:** Es el motor de cálculo dinámico de cupos.
- **Funcionamiento interno:**
  1. Obtiene `duracion_consulta_min` del médico y calcula `v_intervalo = SEC_TO_TIME(v_duracion * 60)`.
  2. Abre un `CURSOR` sobre los bloques `regular` activos para `DAYOFWEEK(p_fecha)`.
  3. Avanza por intervalos `[v_hora, v_hora_fin)` mientras quepan dentro del bloque.
  4. Descarta cualquier slot que se solape con una cita activa (`hora < v_hora_fin AND ADDTIME(hora, v_intervalo) > v_hora`) o con una excepción (`hora_inicio < v_hora_fin AND hora_fin > v_hora`).
  5. Deduplica mediante una tabla temporal (`tmp_horarios_disponibles`) con `INSERT IGNORE` y retorna las horas libres ordenadas.

#### 3. `sp_reprogramar_cita(p_id_cita, p_nueva_fecha, p_nueva_hora, p_id_usuario, p_motivo)`
- **Uso en backend:** `Cita::reprogramar()` -> `POST ?action=cita-reprogramar`.
- **Validaciones y efectos:**
  1. Verifica que la cita exista y esté en estado reprogramable (`programada`, `confirmada`, `reprogramada`).
  2. Exige $\ge 24\text{ h}$ de anticipación tanto para la fecha/hora actual de la cita como para la nueva.
  3. Verifica autorización del actor (`admin` activo, paciente dueño o médico asignado).
  4. Valida horario regular, ausencia de excepciones y ausencia de choques de médico y paciente (excluyendo la propia cita `id_cita <> p_id_cita`).
  5. Actualiza `fecha`, `hora` y cambia `estado = 'reprogramada'`, dejando auditoría en `citas_historial`.

#### 4. `sp_cancelar_cita(p_id_cita, p_id_usuario, p_motivo)`
- **Uso en backend:** `Cita::cancelar()` -> `POST ?action=cita-cancelar`.
- **Validaciones y efectos:**
  1. Comprueba autorización del actor (`admin`, paciente dueño o médico de la cita).
  2. Impide cancelar citas en estados `'cancelada'`, `'completada'`, `'en_curso'` o `'no_asistio'`.
  3. Exige al menos 24 horas de anticipación (`fn_validar_anticipacion_24h`).
  4. Cambia `estado = 'cancelada'` (liberando automáticamente la columna generada `reserva_activa`) y registra el motivo en `citas_historial`.

#### 5. `sp_atender_cita_medica(p_id_cita, p_id_medico, p_notas_medico, p_estado)`
- **Uso en backend:** `Cita::atender()` -> `POST ?action=cita-atender`.
- **Validaciones y efectos:**
  1. Verifica que la cita pertenezca al `p_id_medico` autenticado.
  2. Permite solo estados previos `'programada'`, `'confirmada'`, `'reprogramada'`, `'en_curso'` y transiciona hacia `'en_curso'` o `'completada'` (evitando repetir el mismo estado).
  3. Actualiza `notas_medico = IFNULL(p_notas_medico, notas_medico)` y registra el cambio en `citas_historial`.

#### 6. `sp_admin_cambiar_estado_cita(p_id_cita, p_nuevo_estado, p_id_admin, p_motivo, p_observacion)`
- **Uso en backend:** `Cita::adminCambiarEstado()` -> `POST ?action=admin-cita-estado`.
- **Validaciones y efectos:**
  1. Exige un administrador activo (`rol = 'admin' AND activo = 1`).
  2. Valida la matriz de transiciones permitidas desde administración (p. ej., solo permite pasar a `'completada'` si el estado previo es `'en_curso'`).
  3. Registra en `citas_historial` tanto el `motivo` como la `observacion`.

---

### 2.2 Horarios y bloqueos médicos

#### 7. `sp_guardar_horario_regular_medico(p_id_medico, p_dia_semana, p_hora_inicio, p_hora_fin)`
- **Uso en backend:** `Medico::saveHorarioRegular()` -> `POST ?action=medico-horario-guardar` y al crear un médico en `Medico::registerMedico()`.
- **Qué hace:** Realiza un *upsert* lógico sobre `horarios_medicos` para `(id_medico, tipo='regular', dia_semana)`: si ya existe un horario para ese día lo actualiza y reactiva (`activo = 1`); si no, inserta uno nuevo. Valida `dia_semana` entre `1` y `7` y `hora_inicio < hora_fin`.

#### 8. `sp_bloquear_fecha_medico(p_id_medico, p_fecha, p_hora_inicio, p_hora_fin, p_motivo)`
- **Uso en backend:** `Medico::bloquearFecha()` -> `POST ?action=medico-bloquear-fecha`.
- **Qué hace:** Registra una excepción (`tipo = 'excepcion'`) para bloquear una franja en una fecha futura. Rechaza fechas pasadas (`p_fecha < CURDATE()`) y **bloquea la operación si ya existen citas activas solapadas** en ese rango horario.

---

### 2.3 Usuarios, seguridad y cuentas

#### 9. `sp_registrar_paciente(...)` y `sp_registrar_medico(...)`
- **Uso en backend:** `Usuario::registerPaciente()` (`POST ?action=register`) y `Medico::registerMedico()` (`POST ?action=admin-medico-crear`).
- **Qué hacen:** Ejecutan un alta atómica multi-tabla dentro de una transacción: insertan en `usuarios`, crean el registro específico en `pacientes` o `medicos` con `LAST_INSERT_ID()`, e inicializan `notificaciones_config` con `INSERT IGNORE`.

#### 10. `sp_actualizar_password(p_email, p_nuevo_password_hash)`
- **Uso en backend:** [`AuthController::confirmPasswordReset()`](../backend/controllers/AuthController.php) (`POST ?action=password-reset-confirm`).
- **Qué hace:** Valida que el usuario exista y esté activo, y exige que la contraseña venga ya hasheada (`LEFT(TRIM(p_nuevo_password_hash), 1) = '$'`) antes de actualizar `usuarios.password_hash`.

#### 11. `sp_cambiar_estado_usuario(p_id_usuario, p_nuevo_estado)`
- **Uso en backend:** `Usuario::cambiarEstado()` -> `POST ?action=admin-usuario-estado`.
- **Qué hace:** Implementa la baja/alta lógica (`activo = 0` o `1`) restringida a cuentas con rol `'paciente'` o `'medico'`, preservando el historial clínico sin eliminar filas.

---

### 2.4 Métricas y reportes estadísticos

#### 12. `sp_obtener_metricas_dashboard_paciente`, `sp_obtener_metricas_dashboard_medico` y `sp_obtener_metricas_dashboard_admin`
- **Uso en backend:** `Paciente::getDashboardMetrics()`, `Medico::getDashboardMetrics()` y `Cita::getDashboardAdmin()`.
- **Qué hacen:** Consolidan en una sola consulta con agregación condicional (`SUM(CASE WHEN ... END)`) los contadores principales de cada panel según el rol.

#### 13. `sp_obtener_reportes_estadisticos()`
- **Uso en backend:** `Cita::getReportesAdmin()` -> `GET ?action=admin-reportes` (cuando no se aplica filtro de fechas).
- **Particularidad técnica:** Devuelve **dos conjuntos de resultados** en una sola llamada: primero el conteo agrupado por `estado` y después el conteo agrupado por `especialidad`, leídos en PHP mediante `$stmt->fetchAll()` + `$stmt->nextRowset()`.

---

## 3. Mapa completo de los 32 procedimientos por categoría

| Categoría | Procedimientos en `sistema_citas_completo.sql` | Invocación desde PHP |
|---|---|---|
| **Citas y cupos** | `sp_registrar_cita`, `sp_cancelar_cita`, `sp_reprogramar_cita`, `sp_obtener_horarios_disponibles_medico`, `sp_atender_cita_medica`, `sp_admin_cambiar_estado_cita`, `sp_obtener_citas_paciente`, `sp_obtener_historial_cita` | Los 6 primeros en `Cita.php` (`sp_obtener_citas_paciente` y `sp_obtener_historial_cita` están disponibles en BD; PHP consulta `vw_agenda_paciente` y `citas_historial`) |
| **Horarios médicos** | `sp_guardar_horario_regular_medico`, `sp_bloquear_fecha_medico`, `sp_eliminar_excepcion_horario`, `sp_listar_horarios_medico`, `sp_listar_excepciones_medico` | Los 4 primeros en `Medico.php` (`sp_listar_excepciones_medico` es subconjunto de `sp_listar_horarios_medico`) |
| **Registro y perfiles** | `sp_registrar_paciente`, `sp_registrar_medico`, `sp_actualizar_datos_usuario`, `sp_actualizar_perfil_paciente`, `sp_actualizar_perfil_medico`, `sp_actualizar_preferencias`, `sp_actualizar_password`, `sp_cambiar_estado_usuario` | Todos conectados entre `Usuario.php`, `Paciente.php`, `Medico.php` y `AuthController.php` |
| **Dashboards y reportes** | `sp_obtener_metricas_dashboard_paciente`, `sp_obtener_metricas_dashboard_medico`, `sp_obtener_metricas_dashboard_admin`, `sp_obtener_reportes_estadisticos` | Todos conectados en `Paciente.php`, `Medico.php` y `Cita.php` |
| **Catálogos, listados y búsqueda** | `sp_listar_especialidades`, `sp_listar_medicos`, `sp_listar_medicos_por_especialidad`, `sp_listar_citas_admin`, `sp_listar_pacientes_por_medico`, `sp_buscar_pacientes`, `sp_buscar_medicos` | `sp_listar_especialidades`, `sp_listar_medicos`, `sp_listar_citas_admin` y `sp_listar_pacientes_por_medico` conectados en `Medico.php` y `Cita.php`; los otros 3 son utilitarios listos en BD |
