# Comparación entre el documento PDF inicial y el sistema actual

Este documento registra las diferencias identificadas entre la especificación académica inicial (`Sistema de Gestión de citas médicas en Centro de Salud.pdf`) y la implementación actual del repositorio (`GESTOR-DE-CITAS-DE-UN-CENTRO-MEDICO/`).

---

## 1. Base de Datos (`database/sistema_citas_completo.sql`)

| Aspecto | Especificación en el PDF | Sistema actual implementado |
|---|---|---|
| **Cantidad de tablas** | **8 tablas** en el diagrama relacional (`usuarios`, `pacientes`, `especialidades`, `medicos`, `horarios_medicos`, `citas`, `notificaciones_config`, `citas_historial`). | **9 tablas**: se añade `password_reset_tokens` (`id_token`, `id_usuario`, `token_hash`, `creado_en`, `expira_en`, `usado_en`) para la recuperación de contraseña por token. |
| **Tabla `medicos`** | Solo contenía `id_medico`, `id_usuario`, `id_especialidad`. | Agrega `consultorio` (`VARCHAR(120)`) y `duracion_consulta_min` (`SMALLINT UNSIGNED DEFAULT 30`), utilizados para calcular dinámicamente los bloques horarios libres. |
| **Estados en `citas`** | El texto describe **4 estados**: `programada`, `en_curso`, `completada`, `cancelada`. | Define **7 estados** en `ENUM`: `programada`, `confirmada`, `en_curso`, `completada`, `cancelada`, `reprogramada`, `no_asistio`. |
| **Prevención de doble reserva** | Mencionada de forma conceptual dentro de `sp_registrar_cita`. | Se implementa además mediante la columna generada `citas.reserva_activa` (`STORED`) y el índice único `uq_citas_reserva_activa (id_medico, fecha, hora, reserva_activa)`. |
| **Tabla `citas_historial`** | `id_historial`, `id_cita`, `estado_ant`, `estado_nuevo`, `cambiado_por`, `cambiado_en`. | Agrega `motivo` (`VARCHAR(255)`) y `observacion` (`TEXT`). |
| **Restricciones `CHECK`** | No detalladas en el diagrama del PDF. | `CHECK` explícitos en `usuarios` (`activo`, longitud de `dni` y `telefono`), `pacientes` (`tipo_sangre`), `medicos` (`duracion_consulta_min > 0`, `consultorio`), `horarios_medicos` (rango horario y coherencia `regular`/`excepcion`), `notificaciones_config` y `citas_historial`. |
| **Objetos programados** | Solo se menciona `sp_registrar_cita` y una auditoría genérica. | **5 funciones**, **32 procedimientos almacenados**, **11 vistas** y **5 triggers** (`database/sistema_citas_completo.sql` y `database/06_triggers.sql`). |

---

## 2. Casos de Uso y Reglas de Negocio

### CU01 — Registrarse / Iniciar Sesión / Recuperar Contraseña
- **PDF (pág. 2 y pág. 9):** Describe el inicio de sesión con **DNI y contraseña** (mientras el mockup de la pág. 13 mostraba correo electrónico). En el registro también pedía confirmar contraseña en el texto del caso de uso.
- **Sistema actual (`backend/controllers/AuthController.php`, `frontend/views/auth/`):**
  - El inicio de sesión se realiza con **correo electrónico y contraseña** verificada mediante `password_verify`.
  - El registro (`register.html`) solicita nombre completo, DNI, teléfono, correo y contraseña (sin campo de confirmación en el registro).
  - La recuperación de contraseña usa `forgot-password.html` y la nueva vista `reset-password.html` (con `password-recovery.js` y `password_reset_tokens`), además de soporte opcional para envío SMTP con PHPMailer.

### CU02 — Agendar Cita Médica
- **PDF (pág. 3 y pág. 9):** Planteaba el flujo *Elegir Especialidad → Seleccionar Fecha y Horario → Elegir Médico*.
- **Sistema actual (`frontend/views/paciente/agendar.html`, `backend/controllers/CitaController.php`):**
  - El paciente selecciona primero **Médico / Especialista**, luego **Fecha**, y el sistema calcula las **horas disponibles** en tiempo real (`?action=horarios-disponibles` → `sp_obtener_horarios_disponibles_medico`), descontando bloqueos/excepciones y citas activas según la duración de consulta del médico.
  - Exige el campo **Motivo de consulta** y valida la regla de 24 horas de anticipación.

### CU03 — Cancelar / Reprogramar Cita
- **PDF (pág. 3-4 y pág. 10):** Mencionaba en un punto "borrar de citas médicas del usuario" al cancelar y no explicitaba restricción temporal.
- **Sistema actual (`frontend/views/paciente/mis_citas.html`, `sp_cancelar_cita`, `sp_reprogramar_cita`, `trg_citas_before_update`):**
  - No se eliminan registros físicos: cancelar o reprogramar actualiza el estado de la cita (`cancelada` / `reprogramada`) y guarda la trazabilidad en `citas_historial`.
  - Se aplica obligatoriamente la **regla de 24 horas de anticipación** (`fn_validar_anticipacion_24h`), tanto sobre la fecha/hora original como sobre la nueva fecha/hora.
  - El modal de reprogramación añade un campo opcional de **Motivo**.

### CU04 — Enviar Recordatorio (Automático)
- **PDF (pág. 4-5 y pág. 10):** Proponía una tarea programada (cron) en el servidor que consulta citas de las próximas 24 h, envía notificaciones por WhatsApp/Correo y actualiza un campo `recordatorio_enviado = True` en la cita.
- **Sistema actual:**
  - **No existe** el campo `recordatorio_enviado` en la tabla `citas` ni un script/cron automático que dispare envíos externos por WhatsApp o correo electrónico.
  - En su lugar, la base de datos provee las vistas `vw_recordatorios_pendientes` (próximas 24 h) y `vw_recordatorios_2h` (próximas 2 h), y la vista `frontend/views/paciente/notificaciones.html` muestra un **Centro de Alertas** web generado a partir de las citas próximas e historial de cambios.

### CU05 — Gestión de Horarios e Inteligencia de Cupos
- **PDF (pág. 5-6 y pág. 11):** Asignaba la gestión de horarios exclusivamente al **Administrador** (diagrama con rutas `GET /horarios/medico/{id_medico}` y `POST /horarios/guardar`).
- **Sistema actual (`frontend/views/medico/perfil.html`, `backend/routes/api.php`):**
  - La gestión continua de horarios regulares por día (`?action=medico-horario-guardar`) y el bloqueo/eliminación de fechas de excepción (`?action=medico-bloquear-fecha`, `?action=medico-eliminar-excepcion`) pasaron al **módulo del Médico**.
  - El Administrador define únicamente el horario inicial (Lun–Vie) al registrar un nuevo médico (`admin/medicos.html`).
  - Toda la API usa un único punto de entrada (`backend/routes/api.php?action=...`) en lugar de rutas REST con parámetros en el path.

### CU06 — Gestionar Personal Médico
- **PDF (pág. 6-7 y pág. 12):** Contemplaba agregar médico con DNI, nombre, correo, teléfono, contraseña y especialidad, y desactivarlo (`activo = 0`).
- **Sistema actual (`frontend/views/admin/medicos.html`):**
  - El formulario `+ Agregar médico` incorpora **Consultorio**, **Duración (min)** y **Horario inicial (hora inicio y hora fin Lun–Vie)**.
  - Permite tanto desactivar como **reactivar** usuarios médicos y pacientes (`sp_cambiar_estado_usuario`), protegido por el trigger `trg_usuarios_before_update` para impedir desactivar al último administrador activo.

### CU07 — Configurar Preferencias de Notificación
- **PDF (pág. 7-8):** Configura canales (Correo / WhatsApp) y recordatorios (24 h / 2 h).
- **Sistema actual (`frontend/views/paciente/notificaciones.html`, `sp_actualizar_preferencias`):** Implementado conforme al PDF sobre `notificaciones_config`, con creación automática de la fila por defecto mediante `trg_usuarios_after_insert`.

---

## 3. Cambios en Frontend y Mockups (PDF Sección 3 vs. `frontend/`)

- **De mockups estáticos a aplicación dinámica:** Todas las vistas consumen la API PHP mediante `frontend/assets/js/api.js` y `frontend/assets/js/main.js`, con control de sesión y rol en cada página (`requireSession`).
- **Autenticación (`frontend/views/auth/`):**
  - En `login.html` y `register.html` se eliminaron los 4 recuadros informativos/estadísticos del panel izquierdo (`500+ Pacientes activos`, `12 Especialidades`, `98% Satisfacción`, `24/7 Soporte`).
  - Se incorporó `reset-password.html` para completar el flujo de recuperación de contraseña.
- **Módulo Paciente (`frontend/views/paciente/`):**
  - `mis_citas.html`: añade campo de motivo en el modal de reprogramación, slots dinámicos y visualización de `notas_medico` en el historial.
  - `notificaciones.html`: incorpora el **Centro de Alertas** con botón *"Marcar todo como leído"* antes del formulario de preferencias.
  - `perfil.html`: pasó de vista informativa de solo lectura (mockup pág. 15) a **formulario editable** de datos personales y clínicos (nombre, correo, teléfono, fecha de nacimiento, género y tipo de sangre; DNI deshabilitado).
- **Módulo Médico (`frontend/views/medico/`):**
  - `agenda.html` y `citas.html`: integran el modal **Completar consulta** (`complete-dialog`) para registrar `notas_medico` al finalizar una atención (`sp_atender_cita_medica`), además del modal de reprogramación.
  - `perfil.html`: agrega 3 formularios funcionales bajo la ficha profesional (actualizar datos profesionales, configurar horario regular por día y registrar/eliminar bloqueos de fechas).
- **Módulo Administrador (`frontend/views/admin/`):**
  - `citas.html`: incluye los 7 estados reales en el filtro y en el selector de cambio de estado (sumando `reprogramada` y `no_asistio`).
  - `medicos.html`: implementa el modal `<dialog>` `+ Agregar médico` conectado a `sp_registrar_medico` y `sp_guardar_horario_regular_medico`.
  - `reportes.html`: amplía el mockup original agregando **filtro por rango de fechas** (`Desde` / `Hasta`), tabla **Rendimiento por médico**, botón **Exportar CSV** e **Imprimir / PDF**.
- **Estilos (`frontend/assets/css/style.css`):** Mejora visual completa respecto a los mockups (tipografía, modales `<dialog>` centrados con backdrop desenfocado, barras de reporte, diseño adaptable móvil con menú colapsable y reglas `@media print`).
