# Registro de cambios — Integración Backend, Base de Datos y Frontend Dinámico

Este documento detalla los cambios realizados para conectar la base de datos MariaDB (`sistema_citas`), la API REST en PHP (`backend/`) y las vistas del cliente (`frontend/`), manteniendo el diseño visual original y evitando complejidades innecesarias.

---

## 1. Resumen general

- **Mejora visual profesional sin alterar la estructura:** No se cambió la estructura HTML ni los layouts; se pulió [style.css](../frontend/assets/css/style.css) con tipografía `Plus Jakarta Sans` + `Inter` + `DM Mono`, paleta clínica azul-pizarra más refinada, elevación y sombras suaves en tarjetas y formularios, barra superior translúcida con píldora de fecha, panel de autenticación con profundidad visual y tarjeta elevada, tablas con encabezados y estados más limpios, modales centrados con backdrop desenfocado y barras de reportes con gradientes suaves.
- **Sin páginas adicionales innecesarias:** Las 19 vistas existentes cubren todos los flujos de **Autenticación**, **Paciente**, **Médico** y **Administrador**. Solo se incorporaron modales nativos `<dialog>` reutilizando el estilo `.doctor-dialog` para reprogramar citas y registrar notas médicas al completar una consulta.
- **Integración directa con la BD:** Todo el backend consume los procedimientos almacenados (`sp_*`), vistas (`vw_*`) y funciones (`fn_*`) definidos en `database/sistema_citas_completo.sql`, respaldados además por los **5 triggers** integrados desde `database/06_triggers.sql`.
- **Simplificación del script SQL:** Se reescribieron `database/sistema_citas_completo.sql` y `database/06_triggers.sql` en un estilo más limpio, convencional y fácil de leer/explicar (reduciendo de ~2,367 a ~1,040 líneas) **sin eliminar ninguna tabla, columna, función, procedimiento, vista ni trigger**.

---

## 1.1 Triggers integrados (`database/06_triggers.sql` y `database/sistema_citas_completo.sql`)

Se corrigieron y activaron los 5 triggers en `database/06_triggers.sql`, se consolidaron dentro de `database/sistema_citas_completo.sql`, se actualizó `database/tests/verificar_instalacion.sql` (conteo esperado: `5`) y se aplicaron directamente en la base local `sistema_citas`:

| Trigger | Evento | Función |
|---|---|---|
| `trg_usuarios_after_insert` | `AFTER INSERT ON usuarios` | Crea automáticamente la configuración predeterminada en `notificaciones_config` (usando `INSERT IGNORE`, compatible con `sp_registrar_paciente` y `sp_registrar_medico`). |
| `trg_horarios_before_insert` | `BEFORE INSERT ON horarios_medicos` | Valida `hora_inicio < hora_fin` y coherencia entre horarios `regular` (`dia_semana`) y `excepcion` (`fecha`). |
| `trg_horarios_before_update` | `BEFORE UPDATE ON horarios_medicos` | Misma validación de rango horario y tipo al actualizar horarios. |
| `trg_citas_before_update` | `BEFORE UPDATE ON citas` | Bloquea cambios sobre citas en estado terminal (`completada`, `cancelada`, `no_asistio`), valida transiciones permitidas y exige 24 h de anticipación al cambiar fecha/hora. |
| `trg_usuarios_before_update` | `BEFORE UPDATE ON usuarios` | Impide desactivar o cambiar el rol del último administrador activo. |

---

## 2. Configuración del entorno y conexión a BD

| Archivo | Cambio realizado |
|---|---|
| `.env` | Configurado con los parámetros locales de XAMPP (`DB_HOST=127.0.0.1`, `DB_PORT=3306`, `DB_NAME=sistema_citas`, `DB_USER=root`, `DB_PASSWORD=`, `APP_BASE_URL`). |
| `backend/config/database.php` | Carga directa de `.env` en PHP puro (con `require_once` opcional de `vendor/autoload.php` si existe) y valores por defecto para XAMPP, eliminando dependencias estáticas de `Dotenv` cuando no está instalado Composer. |
| `backend/controllers/AuthController.php` | Se eliminaron referencias estáticas directas a `PHPMailer` (cargándola dinámicamente solo cuando exista) para evitar errores del editor cuando `vendor/` no está instalado, manteniendo compatibilidad si luego se ejecuta `composer install`. |

---

## 3. Backend implementado (`backend/`)

Se implementaron todos los módulos que estaban vacíos y se ampliaron las rutas y el controlador de autenticación manteniendo intacto el flujo existente de recuperación de contraseña.

### 3.1 Helpers y Middleware

- **`backend/helpers/functions.php`**
  - `api_response()`: respuestas JSON con código HTTP y UTF-8.
  - `get_json_body()`: lectura y validación del cuerpo JSON.
  - `drain_statement()`: limpieza de rowsets múltiples tras `CALL sp_*` en PDO MySQL.
  - `db_error_message()`: traducción limpia de mensajes `SIGNAL SQLSTATE '45000'`, duplicados (`1062`) y restricciones `CHECK` (`4025`).
  - `normalize_time()`: normalización de horas `HH:MM` a `HH:MM:SS`.
- **`backend/middlewares/AuthMiddleware.php`**
  - Manejo sencillo de sesiones PHP (`startSession`, `loginUser`, `updateSessionUser`, `logout`, `currentUser`, `requireAuth`) con control por rol (`paciente`, `medico`, `admin`).

### 3.2 Modelos (`backend/models/`)

- **`Usuario.php`**: búsqueda de usuario por correo/ID para autenticación, registro de pacientes (`sp_registrar_paciente`), actualización de datos básicos (`sp_actualizar_datos_usuario`), activación/desactivación (`sp_cambiar_estado_usuario`) y preferencias de notificación (`sp_actualizar_preferencias`).
- **`Paciente.php`**: métricas del panel (`sp_obtener_metricas_dashboard_paciente`), perfil JSON (`fn_obtener_perfil_paciente_json`), actualización clínica (`sp_actualizar_perfil_paciente`) y listado administrativo con preferencias.
- **`Medico.php`**: especialidades (`sp_listar_especialidades`), listado de médicos y horarios (`sp_listar_medicos`), métricas (`sp_obtener_metricas_dashboard_medico`), perfil profesional (`fn_obtener_perfil_medico_json` + `sp_listar_horarios_medico`), pacientes atendidos (`sp_listar_pacientes_por_medico`), alta de médico (`sp_registrar_medico` + `sp_guardar_horario_regular_medico`), actualización de perfil (`sp_actualizar_perfil_medico`), horarios regulares y bloqueo/eliminación de excepciones (`sp_bloquear_fecha_medico`, `sp_eliminar_excepcion_horario`).
- **`Cita.php`**: agenda de paciente (`vw_agenda_paciente`), agenda del médico (`vw_agenda_medico`), slots libres (`sp_obtener_horarios_disponibles_medico`), reserva (`sp_registrar_cita`), cancelación (`sp_cancelar_cita`), reprogramación (`sp_reprogramar_cita`), atención médica (`sp_atender_cita_medica`), listado y cambio de estado administrativo (`sp_listar_citas_admin`, `sp_admin_cambiar_estado_cita`), panel administrativo (`sp_obtener_metricas_dashboard_admin`, `vw_citas_admin`) y reportes (`sp_obtener_reportes_estadisticos`, `fn_obtener_tasa_completacion`).

### 3.3 Controladores y Rutas (`backend/controllers/` y `backend/routes/api.php`)

Todas las peticiones se atienden desde `backend/routes/api.php?action=<accion>`:

| Método | Acción (`?action=...`) | Rol | Descripción |
|---|---|---|---|
| `POST` | `login`, `register`, `logout` | Público | Inicio de sesión con `password_verify`, registro de paciente y cierre de sesión. |
| `POST` | `password-reset-request`, `password-reset-confirm` | Público | Recuperación de contraseña existente (preservada sin cambios de contrato). |
| `GET` | `me` | Autenticado | Devuelve el usuario en sesión y verifica que siga activo. |
| `GET` | `especialidades`, `medicos`, `horarios-disponibles` | Autenticado | Catálogos y cálculo real de horarios libres por médico y fecha. |
| `GET` | `paciente-dashboard`, `paciente-citas`, `paciente-perfil`, `paciente-notificaciones` | `paciente` | Datos dinámicos del módulo de paciente. |
| `POST` | `paciente-perfil-actualizar`, `paciente-notificaciones-preferencias` | `paciente` | Guardado de datos personales/clínicos y preferencias de aviso. |
| `POST` | `cita-crear`, `cita-reprogramar`, `cita-cancelar` | Autorizado | Gestión de citas aplicando todas las reglas de la BD (24 h, horarios, excepciones y choques). |
| `GET` | `medico-dashboard`, `medico-agenda`, `medico-citas`, `medico-pacientes`, `medico-perfil` | `medico` | Datos dinámicos del módulo de médico. |
| `POST` | `cita-atender`, `medico-perfil-actualizar`, `medico-horario-guardar`, `medico-bloquear-fecha`, `medico-eliminar-excepcion` | `medico` | Atención con notas médicas, actualización de perfil y gestión de horarios/bloqueos. |
| `GET` | `admin-dashboard`, `admin-citas`, `admin-pacientes`, `admin-medicos`, `admin-reportes` | `admin` | Panel, listados y estadísticas del administrador. |
| `POST` | `admin-cita-estado`, `admin-usuario-estado`, `admin-medico-crear` | `admin` | Cambio de estado de citas, alta de médicos y activar/desactivar cuentas. |

---

## 4. Frontend dinámico (`frontend/`)

### 4.1 JavaScript

- **`frontend/assets/js/api.js`**: cliente HTTP ligero basado en `fetch` con `credentials: "same-origin"` y manejo uniforme de respuestas JSON y errores (`API.get`, `API.post`).
- **`frontend/assets/js/main.js`**: reescrito para reemplazar todas las simulaciones estáticas por llamadas reales a la API:
  - Protección de vistas por sesión y rol (`requireSession`), actualización automática del nombre e iniciales en la barra lateral y cierre de sesión real.
  - Renderizado seguro (escapando HTML) de métricas, listas, tablas, gráficos de barras y mensajes de error/éxito.
  - Carga dinámica de horarios disponibles al elegir médico y fecha tanto al agendar como al reprogramar.
  - Modales interactivos para reprogramar citas y completar consultas con notas médicas.

### 4.2 Vistas HTML actualizadas

Todas las vistas cargan ahora `../../assets/js/api.js` antes de `../../assets/js/main.js` y conservan su estética original:

- **Autenticación:** `auth/login.html` (autenticación real contra BD y redirección según rol), `auth/register.html` (registro real en BD).
- **Paciente:**
  - `paciente/dashboard.html`: saludo, 3 contadores y próximas citas reales.
  - `paciente/mis_citas.html`: próximas citas + historial con notas del médico, cancelación real y modal de reprogramación con slots reales.
  - `paciente/agendar.html`: médicos activos reales, detalle de consultorio/duración/horario y carga automática de horas disponibles.
  - `paciente/notificaciones.html`: alertas generadas a partir de citas próximas e historial de cambios + formulario funcional de preferencias (`notificaciones_config`).
  - `paciente/perfil.html`: carga y actualización de datos personales y clínicos (incluyendo género y tipo de sangre).
- **Médico:**
  - `medico/dashboard.html`: saludo, especialidad/consultorio/horario, 4 métricas y agenda del día.
  - `medico/agenda.html` y `medico/citas.html`: inicio y cierre de consultas con modal de notas médicas, reprogramación y cancelación.
  - `medico/pacientes.html`: tarjetas dinámicas de pacientes atendidos con total de citas y última fecha.
  - `medico/perfil.html`: ficha profesional dinámica + formularios para actualizar datos profesionales, horario regular y bloqueos de fechas.
- **Administrador:**
  - `admin/dashboard.html`: métricas globales, citas recientes y médicos activos con citas del día.
  - `admin/citas.html`: filtro por todos los estados de la BD (incluyendo `reprogramada` y `no_asistio`) y cambio de estado validado por `sp_admin_cambiar_estado_cita`.
  - `admin/pacientes.html`: listado real con etiquetas de notificación y botón Activar/Desactivar.
  - `admin/medicos.html`: listado real con conteo de citas, botón Activar/Desactivar y modal "+ Agregar médico" conectado a `sp_registrar_medico` (con selector real de especialidades, DNI, consultorio, duración y horario).
  - `admin/reportes.html`: barras porcentuales por estado y especialidad, resumen general, **filtro por rango de fechas** (`Desde` / `Hasta`), tabla de **Rendimiento por médico** (total, completadas, activas, canceladas/no asistió y % de completación), **Exportar CSV** (compatible con Excel UTF-8) e **Imprimir / PDF** con estilos `@media print`.

---

## 5. Cómo ejecutar el proyecto en XAMPP

1. Inicia **Apache** y **MySQL** desde el Panel de Control de XAMPP.
2. **Importante (actualizar la BD local):** durante la revisión se detectó que la base `sistema_citas` instalada actualmente en tu XAMPP corresponde a una versión anterior (8 tablas, 7 vistas y 22 procedimientos). Para que todos los módulos funcionen correctamente, importa el instalador consolidado `database/sistema_citas_completo.sql` (9 tablas, 11 vistas y 32 procedimientos):
   ```powershell
   & 'C:\xampp\mysql\bin\mysql.exe' -u root --default-character-set=utf8mb4 -e "source C:/xampp/htdocs/sistema-gestion-citas/database/sistema_citas_completo.sql"
   ```
3. Abre en el navegador: `http://localhost/sistema-gestion-citas/frontend/`
4. Credenciales demo (contraseña `password` para todas):
   - **Administrador:** `admin@clinica.com`
   - **Médico:** `atorres@clinica.com` (o `medico@demo.com`, `lmendoza@clinica.com`)
   - **Paciente:** `ana@gmail.com` (o `carlos@gmail.com`, `maria@gmail.com`)

---

## 6. Verificación realizada

- **Sintaxis PHP:** los 12 archivos en `backend/` pasaron `php -l` sin errores.
- **Sintaxis JavaScript:** `frontend/assets/js/api.js` y `frontend/assets/js/main.js` pasaron `node --check` sin errores.
- **Pruebas HTTP de extremo a extremo contra MariaDB (base temporal `sistema_citas_e2e`):** se validaron los **31 flujos completos** (registro, login/logout, verificación de sesión, dashboards, perfil, preferencias, disponibilidad de horarios, creación/reprogramación/cancelación/atención de citas, horarios y bloqueos médicos, administración de citas/pacientes/médicos y reportes) con **100% de respuestas exitosas**.
