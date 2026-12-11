# Sistema de Gestión de Citas Médicas

Aplicación web para la gestión de citas de un centro de salud con módulos para **Pacientes**, **Médicos** y **Administradores**, desarrollada con **PHP 8 (PDO nativo, sin ORM)**, **MySQL/MariaDB** y **HTML, CSS y JavaScript**.

---

## Estructura del proyecto

```text
sistema-gestion-citas/
├── backend/
│   ├── config/
│   │   └── database.php                # Conexión PDO y lectura de .env
│   ├── controllers/
│   │   ├── AuthController.php          # Login, registro, sesión y recuperación
│   │   ├── CitaController.php          # Citas, administración y reportes
│   │   ├── MedicoController.php        # Panel, agenda, pacientes y horarios
│   │   └── PacienteController.php      # Panel, perfil y notificaciones
│   ├── helpers/
│   │   └── functions.php               # Respuestas JSON y manejo de errores SQL
│   ├── middlewares/
│   │   └── AuthMiddleware.php          # Sesiones PHP y control por rol
│   ├── models/
│   │   ├── Cita.php
│   │   ├── Medico.php
│   │   ├── Paciente.php
│   │   └── Usuario.php
│   └── routes/
│       └── api.php                     # Punto único de endpoints (?action=...)
├── database/
│   ├── sistema_citas_completo.sql      # Script completo (tablas, datos, funciones, SP, vistas y triggers)
│   ├── 06_triggers.sql                 # Script independiente de los 5 triggers
│   └── tests/
│       ├── verificar_instalacion.sql   # Verificación de objetos y datos iniciales
│       ├── pruebas_procedimientos_funciones.sql
│       ├── pruebas_vistas.sql
│       └── guia_tests_capturas.md      # Guía detallada de pruebas y capturas de pantalla
├── docs/
│   ├── arquitectura.md                 # Arquitectura del sistema, capas y flujos
│   └── cambios_integracion.md          # Registro de integración backend/frontend/BD
├── frontend/
│   ├── index.html                      # Redirección al inicio de sesión
│   ├── assets/
│   │   ├── css/style.css               # Estilos generales y responsivos
│   │   └── js/
│   │       ├── api.js                  # Cliente fetch hacia la API PHP
│   │       ├── main.js                 # Lógica dinámica de todas las vistas
│   │       └── password-recovery.js    # Flujo de recuperación de contraseña
│   └── views/
│       ├── auth/                       # login, register, forgot-password, reset-password
│       ├── paciente/                   # dashboard, mis_citas, agendar, notificaciones, perfil
│       ├── medico/                     # dashboard, agenda, citas, pacientes, perfil
│       └── admin/                      # dashboard, citas, pacientes, medicos, reportes
├── .env.example                        # Plantilla de variables de entorno
└── README.md
```

---

## Requisitos

- **XAMPP** con **Apache**, **PHP 8** (extensión `pdo_mysql` habilitada) y **MySQL / MariaDB 10.4+**.
- Navegador web moderno (Chrome, Edge o Firefox).
- *(Opcional)* Composer si deseas habilitar el envío real de correos SMTP con PHPMailer para la recuperación de contraseña.

---

## Instalación y ejecución en XAMPP

1. Coloca la carpeta del proyecto en `C:\xampp\htdocs\sistema-gestion-citas`.
2. Abre el **Panel de Control de XAMPP** e inicia **Apache** y **MySQL**.
3. Importa la base de datos ejecutando `database/sistema_citas_completo.sql` desde **MySQL Workbench**, **phpMyAdmin** o desde PowerShell:

```powershell
& 'C:\xampp\mysql\bin\mysql.exe' -u root --default-character-set=utf8mb4 `
  -e "source C:/xampp/htdocs/sistema-gestion-citas/database/sistema_citas_completo.sql"
```

> **Nota:** `database/sistema_citas_completo.sql` ejecuta `DROP DATABASE IF EXISTS sistema_citas` y crea la base limpia con datos de prueba vigentes.

4. *(Opcional)* Verifica el archivo `.env` en la raíz del proyecto (si no existe, copia `.env.example` a `.env`). Por defecto usa `DB_HOST=127.0.0.1`, `DB_PORT=3306`, `DB_NAME=sistema_citas`, `DB_USER=root` y `DB_PASSWORD=`.
5. Abre la aplicación en tu navegador:

```text
http://localhost/sistema-gestion-citas/frontend/
```

---

## Base de datos (`database/sistema_citas_completo.sql`)

Un único script limpio e idempotente que incluye:

- **9 tablas:** `usuarios`, `password_reset_tokens`, `pacientes`, `especialidades`, `medicos`, `horarios_medicos`, `citas`, `notificaciones_config`, `citas_historial`.
- **5 funciones:** `fn_calcular_edad`, `fn_validar_anticipacion_24h`, `fn_obtener_perfil_paciente_json`, `fn_obtener_perfil_medico_json`, `fn_obtener_tasa_completacion`.
- **32 procedimientos almacenados:** CRUD y operaciones de negocio para citas, pacientes, médicos, horarios, excepciones, preferencias, reportes y administración.
- **11 vistas:** agenda de paciente y médico, horarios, disponibilidad, recordatorios (24 h y 2 h), historial de citas, directorio administrativo y reportes.
- **5 triggers** (también disponibles en `database/06_triggers.sql`):
  1. `trg_usuarios_after_insert`: crea automáticamente la fila de `notificaciones_config` al registrar un usuario.
  2. `trg_horarios_before_insert`: valida `hora_inicio < hora_fin` y coherencia entre horario `regular` y `excepcion`.
  3. `trg_horarios_before_update`: valida el rango horario y tipo al modificar horarios.
  4. `trg_citas_before_update`: protege citas en estado terminal (`completada`, `cancelada`, `no_asistio`), valida transiciones permitidas y exige 24 h de anticipación al reprogramar fecha/hora.
  5. `trg_usuarios_before_update`: impide desactivar o cambiar el rol del último administrador activo.

### Reglas de negocio principales

- **Estados de cita:** `programada`, `confirmada`, `en_curso`, `reprogramada`, `completada`, `cancelada`, `no_asistio`.
- **Regla de 24 horas:** se aplica al agendar, reprogramar y cancelar citas (`fn_validar_anticipacion_24h`).
- **Prevención de doble reserva:** columna generada `citas.reserva_activa` con índice único `uq_citas_reserva_activa (id_medico, fecha, hora, reserva_activa)` y validación de choques de médico y paciente.
- **Auditoría:** cada cambio de estado se guarda en `citas_historial` desde los procedimientos almacenados.
- **Baja lógica:** las cuentas se desactivan con `usuarios.activo = 0` sin borrar el historial clínico.

---

## Funcionalidades implementadas

- **Autenticación y sesiones:** registro de pacientes, inicio y cierre de sesión con verificación `password_verify` y protección de vistas según rol (`paciente`, `medico`, `admin`).
- **Módulo Paciente:** resumen de actividad, reserva de citas con cálculo dinámico de horarios libres, reprogramación con modal, cancelación, alertas y preferencias de notificación, y edición de perfil personal/clínico.
- **Módulo Médico:** panel con métricas, agenda del día, historial de citas, inicio y cierre de consulta con notas médicas, directorio de pacientes atendidos, actualización de datos profesionales, horarios semanales y bloqueo/desbloqueo de fechas.
- **Módulo Administrador:** panel general, gestión de citas con filtro y cambio de estado validado, activación/desactivación de pacientes y médicos, registro de nuevos médicos con horario inicial, y **Reportes** con gráficos por estado y especialidad, filtro por rango de fechas, tabla de rendimiento por médico, exportación a **CSV** e **Imprimir / PDF**.

---

## Credenciales de prueba

Todas las cuentas demo usan la contraseña **`password`**:

| Rol | Correo | Contraseña |
|---|---|---|
| Administrador | `admin@clinica.com` | `password` |
| Médico | `atorres@clinica.com` *(o `medico@demo.com`, `lmendoza@clinica.com`)* | `password` |
| Paciente | `ana@gmail.com` *(o `carlos@gmail.com`, `maria@gmail.com`)* | `password` |

---

## Pruebas y evidencias

- **Verificación de instalación:** ejecutar `database/tests/verificar_instalacion.sql` sobre la base recién creada (comprueba los 22 indicadores: 9 tablas, 5 funciones, 32 SP, 11 vistas, 5 triggers y datos iniciales).
- **Pruebas SQL:** `database/tests/pruebas_vistas.sql` y `database/tests/pruebas_procedimientos_funciones.sql` (usar `--force` en consola porque incluye pruebas de error intencionales).
- **Guía de tests y capturas de pantalla (Punto 4 de entrega):** consulta [database/tests/guia_tests_capturas.md](database/tests/guia_tests_capturas.md) para seguir el guion completo de pruebas funcionales y documentar cada captura paso a paso.

---

## Documentación adicional

- **Arquitectura del proyecto:** consulta [docs/arquitectura.md](docs/arquitectura.md) para el detalle de capas, endpoints, seguridad RBAC, recordatorios y modelo de base de datos.
- **Registro de integración:** consulta [docs/cambios_integracion.md](docs/cambios_integracion.md) para el resumen de cambios realizados entre backend, frontend y base de datos.
