# Arquitectura del Proyecto: Gestor de Citas Médicas

Este documento describe la arquitectura del **Sistema de Gestión de Citas Médicas**, sus capas, flujo de peticiones, modelo de seguridad, subsistema de recordatorios y diseño en base de datos.

---

## 1. Visión general y estilo arquitectónico

El sistema implementa una arquitectura **cliente-servidor en 3 capas** (Presentación, API PHP y Base de Datos relacional) con un enfoque **Database-Centric**: gran parte de las reglas de negocio, validaciones invariantes, auditoría y consultas complejas residen directamente en **MySQL / MariaDB** (procedimientos almacenados, vistas, funciones y triggers), mientras que PHP actúa como fachada HTTP JSON, controlador de sesiones/roles y capa de coordinación.

### Stack tecnológico
- **Frontend:** HTML5 multipágina (19 vistas bajo [`frontend/views/`](../frontend/views/) + [`frontend/index.html`](../frontend/index.html)), CSS3 ([`style.css`](../frontend/assets/css/style.css)) y JavaScript Vanilla ([`api.js`](../frontend/assets/js/api.js), [`main.js`](../frontend/assets/js/main.js), [`password-recovery.js`](../frontend/assets/js/password-recovery.js)).
- **Backend:** PHP `^8.0` con `declare(strict_types=1)` y **PDO nativo** (`mysql`, `utf8mb4`, `ATTR_EMULATE_PREPARES => false`), sin framework ni ORM.
- **Dependencias ([`composer.json`](../composer.json)):** `phpmailer/phpmailer: ^6.9` y `vlucas/phpdotenv: ^5.6`. Ambas son opcionales en tiempo de ejecución porque [`database.php`](../backend/config/database.php) y [`mailer.php`](../backend/helpers/mailer.php) incluyen un lector de `.env` y un cliente SMTP nativo en PHP cuando `vendor/autoload.php` no está presente.
- **Base de datos:** MySQL / MariaDB (`sistema_citas`, motor `InnoDB`, `utf8mb4_unicode_ci`).

---

## 2. Diagrama de arquitectura de componentes

```mermaid
flowchart TD
    subgraph Client["Capa de Presentación (frontend/)"]
        Views["19 Vistas HTML (auth, paciente, medico, admin)"]
        MainJS["main.js (Controlador UI por data-page)"]
        RecJS["password-recovery.js (Recuperación de clave)"]
        ApiJS["api.js (Cliente Fetch JSON same-origin)"]
        Views --> MainJS
        Views --> RecJS
        MainJS --> ApiJS
    end

    subgraph Backend["Capa de Aplicación PHP (backend/)"]
        Router["routes/api.php (Front Controller ?action=...)"]
        AuthMW["middlewares/AuthMiddleware.php (Sesión PHP + RBAC)"]
        Controllers["controllers/ (Auth, Cita, Medico, Paciente)"]
        Models["models/ (Usuario, Cita, Medico, Paciente)"]
        Helpers["helpers/ (functions.php, mailer.php, reminders.php)"]
        CLI["scripts/enviar_recordatorios.php (Cron / CLI)"]

        Router --> AuthMW
        Router --> Controllers
        Controllers --> AuthMW
        Controllers --> Models
        Controllers --> Helpers
        CLI --> Helpers
    end

    subgraph DB["Capa de Datos MariaDB / MySQL (database/)"]
        Tables["9 Tablas InnoDB + Columna Generada reserva_activa"]
        SP["32 Procedimientos Almacenados (sp_*)"]
        ViewsDB["11 Vistas (vw_*)"]
        Funcs["5 Funciones (fn_*)"]
        Triggers["5 Triggers (trg_*)"]

        SP --> Tables
        ViewsDB --> Tables
        Funcs --> Tables
        Tables --> Triggers
    end

    ApiJS -->|"HTTP GET / POST JSON"| Router
    RecJS -->|"HTTP POST JSON"| Router
    Models -->|"PDO Prepared Statements / CALL"| SP
    Models -->|"PDO SELECT"| ViewsDB
    Models -->|"PDO SELECT"| Funcs
    Helpers -->|"PDO SELECT"| ViewsDB
```

---

## 3. Desglose por capas y responsabilidades

### 3.1 Capa de Presentación (`frontend/`)
Cada pantalla es un archivo HTML independiente que carga `api.js` y `main.js` (o `password-recovery.js` en las vistas de restablecimiento de contraseña):

| Módulo | Vistas HTML | Identificador `data-page` / formulario |
|---|---|---|
| Entrada | [`frontend/index.html`](../frontend/index.html) | Redirección inmediata a `views/auth/login.html` |
| Autenticación | `login.html`, `register.html`, `forgot-password.html`, `reset-password.html` | `#login-form`, `#register-form`, `#password-reset-request-form`, `#password-reset-confirm-form` |
| Paciente | `dashboard.html`, `mis_citas.html`, `agendar.html`, `notificaciones.html`, `perfil.html` | `paciente-dashboard`, `paciente-citas`, `paciente-agendar`, `paciente-notificaciones`, `paciente-perfil` |
| Médico | `dashboard.html`, `agenda.html`, `citas.html`, `pacientes.html`, `perfil.html` | `medico-dashboard`, `medico-agenda`, `medico-citas`, `medico-pacientes`, `medico-perfil` |
| Administrador | `dashboard.html`, `citas.html`, `pacientes.html`, `medicos.html`, `reportes.html` | `admin-dashboard`, `admin-citas`, `admin-pacientes`, `admin-medicos`, `admin-reportes` |

- **Enrutamiento en el cliente:** [`main.js`](../frontend/assets/js/main.js) lee `document.body.dataset.page` para inicializar la lógica específica de la vista actual.
- **Protección de vistas:** `requireSession(expectedRole)` consulta `GET ?action=me`; si no hay sesión o el rol no coincide, redirige al login o al dashboard correspondiente al rol real.
- **Comunicación HTTP:** [`api.js`](../frontend/assets/js/api.js) centraliza llamadas `fetch` con `credentials: "same-origin"` (enviando la cookie de sesión PHP) hacia `../../../backend/routes/api.php?action=<accion>`.
- **Seguridad XSS:** Los renderizados dinámicos en `main.js` sanitizan valores mediante `escapeHtml(...)`.

---

### 3.2 Front Controller y Manejo de Errores (`backend/routes/api.php`)
[`api.php`](../backend/routes/api.php) actúa como **único punto de entrada** para toda la API:
1. Fija cabeceras de seguridad y formato: `Content-Type: application/json; charset=utf-8`, `Cache-Control: no-store`, `X-Content-Type-Options: nosniff`, `Referrer-Policy: no-referrer`.
2. Abre la conexión PDO mediante `database_connection()` e instancia los 4 controladores.
3. Enruta por método (`GET` o `POST`) y parámetro `?action=...` (34 acciones en total: 17 `GET` y 17 `POST`).
4. Traduce excepciones a códigos HTTP consistentes:
   - `InvalidArgumentException` -> `400`
   - `PDOException` con `SQLSTATE 45000` (errores de negocio desde `SIGNAL`), `1062` (clave duplicada) o `4025` (fallo de `CHECK`) -> `400` (traducido a español por `db_error_message()` en [`functions.php`](../backend/helpers/functions.php)); otros errores SQL -> `500`.
   - `RuntimeException` -> `503`
   - `Throwable` -> `500`

---

### 3.3 Autenticación, Sesiones y Control de Acceso (RBAC)
[`AuthMiddleware.php`](../backend/middlewares/AuthMiddleware.php) gestiona la sesión PHP:
- Configura cookies con `httponly => true`, `samesite => 'Lax'`, `path => '/'`.
- Ejecuta `session_regenerate_id(true)` en `loginUser()` para mitigar fijación de sesión.
- Almacena en `$_SESSION['user']`: `id_usuario`, `nombre`, `email`, `rol`, `id_paciente`, `id_medico`.
- `requireAuth(?string $role = null)` retorna `401` si no hay sesión y `403` si el rol no coincide.
- `AuthController::me()` vuelve a consultar `usuarios` para invalidar la sesión (`401`) si un administrador desactivó la cuenta (`activo = 0`).

#### Flujo de recuperación de contraseña ([`AuthController.php`](../backend/controllers/AuthController.php))
- Genera un token aleatorio de 32 bytes (`bin2hex(random_bytes(32))`) y guarda únicamente su hash `SHA-256` en `password_reset_tokens` con expiración de 1 hora y control de tasa de 60 segundos entre solicitudes.
- Si SMTP no está configurado en `.env`, responde con el `reset_url` directamente para pruebas locales; si hay SMTP configurado, envía correo HTML/texto y revierte el token si falla el envío.
- Al confirmar, valida en transacción con bloqueo `FOR UPDATE`, actualiza la contraseña vía `CALL sp_actualizar_password(?, ?)` y marca `usado_en = NOW()`.

---

### 3.4 Controladores y Modelos (`backend/controllers/` y `backend/models/`)

| Controlador | Responsabilidad principal | Modelos / Helpers usados |
|---|---|---|
| [`AuthController.php`](../backend/controllers/AuthController.php) | Login (`password_verify`), registro de pacientes (`password_hash`), logout, `me`, recuperación de contraseña | `Usuario`, `AuthMiddleware`, `mailer.php` |
| [`PacienteController.php`](../backend/controllers/PacienteController.php) | Dashboard de paciente, perfil clínico, notificaciones y preferencias | `Paciente`, `Usuario`, `Cita` |
| [`MedicoController.php`](../backend/controllers/MedicoController.php) | Dashboard médico, agenda del día, historial de citas, pacientes atendidos, perfil y horarios/bloqueos | `Medico`, `Cita` |
| [`CitaController.php`](../backend/controllers/CitaController.php) | Catálogos, slots libres, reserva/reprogramación/cancelación/atención de citas, administración completa, reportes y recordatorios | `Cita`, `Medico`, `Paciente`, `Usuario`, `reminders.php` |

Un patrón técnico clave en los modelos ([`Usuario.php`](../backend/models/Usuario.php), [`Paciente.php`](../backend/models/Paciente.php), [`Medico.php`](../backend/models/Medico.php), [`Cita.php`](../backend/models/Cita.php)) es el uso de `drain_statement($stmt)` ([`functions.php`](../backend/helpers/functions.php)) después de ejecutar procedimientos almacenados (`CALL sp_*`), vaciando `nextRowset()` y cerrando el cursor para evitar el error de PDO *"Cannot execute queries while other unbuffered queries are active"*.

---

### 3.5 Subsistemas transversales: Correo y Recordatorios
- **[`mailer.php`](../backend/helpers/mailer.php):** Lee credenciales SMTP de `.env` (`optional_smtp_configuration()`). Si `PHPMailer` está instalado lo usa; de lo contrario, emplea `send_smtp_email_native()` sobre sockets TCP/SSL con soporte `STARTTLS` y `AUTH LOGIN`.
- **[`reminders.php`](../backend/helpers/reminders.php) y [`enviar_recordatorios.php`](../backend/scripts/enviar_recordatorios.php):** Consultan primero `vw_recordatorios_2h` y luego `vw_recordatorios_pendientes` (24 h, evitando duplicar citas ya incluidas en 2 h), verifican las preferencias `notif_email`, `recordatorio_24h` y `recordatorio_2h`, y despachan correos. Puede ejecutarse por consola CLI (`php backend/scripts/enviar_recordatorios.php`) o manualmente desde el panel administrador (`POST ?action=admin-enviar-recordatorios`).

---

## 4. Arquitectura de Base de Datos (`database/sistema_citas_completo.sql`)

```mermaid
erDiagram
    usuarios ||--o| pacientes : "1:1 (rol=paciente)"
    usuarios ||--o| medicos : "1:1 (rol=medico)"
    usuarios ||--|| notificaciones_config : "1:1 (trigger after insert)"
    usuarios ||--o{ password_reset_tokens : "1:N"
    especialidades ||--o{ medicos : "1:N"
    medicos ||--o{ horarios_medicos : "1:N (regular / excepcion)"
    pacientes ||--o{ citas : "1:N"
    medicos ||--o{ citas : "1:N"
    citas ||--o{ citas_historial : "1:N (auditoria)"
    usuarios ||--o{ citas_historial : "cambiado_por"
```

### Inventario de objetos SQL
- **9 tablas:** `usuarios`, `password_reset_tokens`, `pacientes`, `especialidades`, `medicos`, `horarios_medicos`, `citas`, `notificaciones_config`, `citas_historial`.
- **5 funciones (`fn_*`):** `fn_calcular_edad`, `fn_validar_anticipacion_24h`, `fn_obtener_perfil_paciente_json`, `fn_obtener_perfil_medico_json`, `fn_obtener_tasa_completacion`.
- **32 procedimientos almacenados (`sp_*`):** encapsulan registro/actualización de usuarios, pacientes y médicos, cálculo de slots disponibles (`sp_obtener_horarios_disponibles_medico`), máquina de estados y auditoría de citas, métricas de los 3 dashboards, reportes estadísticos y listados administrativos.
- **11 vistas (`vw_*`):** `vw_agenda_paciente`, `vw_agenda_medico`, `vw_medicos_horarios`, `vw_recordatorios_pendientes`, `vw_recordatorios_2h`, `vw_reporte_general_citas`, `vw_vista_medico_pacientes`, `vw_vista_admin_medicosypacientes`, `vw_historial_citas`, `vw_disponibilidad_medico`, `vw_citas_admin`.
- **5 triggers (`trg_*`):** definidos en [`sistema_citas_completo.sql`](../database/sistema_citas_completo.sql) y en [`06_triggers.sql`](../database/06_triggers.sql):
  1. `trg_usuarios_after_insert`: crea la fila por defecto en `notificaciones_config`.
  2. `trg_horarios_before_insert` y `trg_horarios_before_update`: validan `hora_inicio < hora_fin` y consistencia `regular` vs `excepcion`.
  3. `trg_citas_before_update`: bloquea cambios sobre citas terminales (`completada`, `cancelada`, `no_asistio`), valida transiciones de estado permitidas y exige al menos 24 h de anticipación al cambiar fecha/hora.
  4. `trg_usuarios_before_update`: impide desactivar o degradar al último administrador activo.

### Mecanismos clave de integridad
- **Prevención física de doble reserva:** La tabla `citas` define la columna generada almacenada `reserva_activa TINYINT(1) AS (IF(estado IN ('programada', 'confirmada', 'en_curso', 'reprogramada'), 1, NULL)) STORED` junto al índice único `uq_citas_reserva_activa (id_medico, fecha, hora, reserva_activa)`. Como MySQL permite múltiples `NULL` en índices únicos, las citas canceladas, completadas o no asistidas liberan automáticamente el horario sin perder el registro histórico.
- **Baja lógica:** Los usuarios se desactivan con `usuarios.activo = 0`, preservando la integridad referencial e historial clínico.
- **Auditoría:** Cada transición de estado inserta un registro en `citas_historial` (`estado_ant`, `estado_nuevo`, `cambiado_por`, `motivo`, `observacion`).

---

## 5. Flujo de una petición típica (ejemplo: Agendar cita)

```mermaid
sequenceDiagram
    actor P as Paciente (agendar.html)
    participant JS as main.js + api.js
    participant API as routes/api.php
    participant Ctl as CitaController
    participant Mod as Cita (PDO)
    participant DB as MariaDB (sp_registrar_cita + triggers)

    P->>JS: Selecciona médico y fecha
    JS->>API: GET ?action=horarios-disponibles&id_medico=X&fecha=Y
    API->>Ctl: horariosDisponibles() + AuthMiddleware::requireAuth()
    Ctl->>Mod: getHorariosDisponibles(X, Y)
    Mod->>DB: CALL sp_obtener_horarios_disponibles_medico(X, Y)
    DB-->>JS: Lista de horas libres (JSON)

    P->>JS: Envía formulario con hora y motivo
    JS->>API: POST ?action=cita-crear (JSON)
    API->>Ctl: crear($payload) + requireAuth("paciente")
    Ctl->>Mod: registrar(idPaciente, idMedico, fecha, hora, motivo)
    Mod->>DB: CALL sp_registrar_cita(...)
    alt Regla violada (24h, choque, bloqueo)
        DB-->>API: SQLSTATE 45000 / 1062
        API-->>JS: HTTP 400 + db_error_message()
    else Reserva válida
        DB-->>API: OK + registro en citas_historial
        API-->>JS: HTTP 201 {"message": "Cita reservada exitosamente."}
    end
```
