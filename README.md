# Sistema de Gestión de Citas Médicas

Sistema web para la gestión de citas de un centro de salud (pacientes, médicos y
administradores), construido sobre PHP, MySQL/MariaDB y JavaScript.

## Estructura del proyecto

```text
sistema-gestion-citas/
├── database/
│   ├── sistema_citas_completo.sql      # Instalador único principal (destructivo)
│   ├── 01_esquema.sql                  # Referencia histórica
│   ├── 02_funciones.sql                # Funciones
│   ├── 03_procedimientos.sql           # Referencia histórica
│   ├── 04_vistas.sql                   # Referencia histórica
│   ├── 05_transactions.sql             # Pruebas de transacciones
│   ├── 07_migracion_tokens_recuperacion.sql
│   ├── 08_usuario_aplicacion.sql       # Usuario MySQL con permisos mínimos
│   ├── backup/
│   │   ├── respaldo.ps1
│   │   └── restaurar.ps1
│   └── tests/
│       ├── verificar_instalacion.sql
│       ├── pruebas_procedimientos_funciones.sql
│       ├── pruebas_vistas.sql
│       ├── ejecutar_pruebas.ps1        # Batería completa aislada
│       └── pruebas_concurrencia.ps1
├── backend/                            # API REST
│   ├── config/                         # Conexión PDO y entorno
│   ├── controllers/                    # Peticiones y respuestas
│   ├── models/                         # Acceso a datos
│   ├── middlewares/                    # Sesión, autenticación y roles
│   ├── routes/                         # Endpoints
│   └── helpers/                        # Utilidades y validaciones
├── frontend/                           # Interfaz de usuario
│   ├── assets/
│   ├── views/
│   │   ├── admin/
│   │   ├── medico/
│   │   ├── paciente/
│   │   └── auth/
│   └── index.html
├── docs/
│   ├── diccionario_datos.md
│   ├── diagrama_er.md
│   ├── inventario_objetos.md
│   ├── modelo_negocio.md
│   ├── instalacion.md
│   ├── seguridad.md
│   ├── tareas_pendientes_bd.md
│   └── evidencia_verificacion_20261127.txt
└── README.md
```

## Requisitos

- MariaDB 10.4 o superior (verificado en 10.4.32 de XAMPP).
- PHP 8 con PDO MySQL y Composer para el backend.
- `mysql.exe` y `mysqldump.exe` de XAMPP en `C:\xampp\mysql\bin\`.

## Instalación de la base de datos

El archivo principal es `database/sistema_citas_completo.sql`. En XAMPP, inicia
MySQL/MariaDB y ejecuta desde **CMD** en la raíz del proyecto:

```cmd
C:\xampp\mysql\bin\mysql.exe -u root --default-character-set=utf8mb4 < database\sistema_citas_completo.sql
```

Desde PowerShell (no admite `<` para entrada nativa):

```powershell
& 'C:\xampp\mysql\bin\mysql.exe' -u root --default-character-set=utf8mb4 `
  -e "source C:/xampp/htdocs/sistema-gestion-citas/database/sistema_citas_completo.sql"
```

También se puede importar el mismo archivo desde phpMyAdmin. No es necesario
ejecutar los módulos `01`–`05` para instalar el proyecto.

> **ADVERTENCIA: este instalador es destructivo.** Ejecuta `DROP DATABASE IF
> EXISTS sistema_citas` y elimina todos los datos actuales de esa base antes de
> crearla de nuevo. Solo debe usarse en una instalación limpia o para reiniciar
> deliberadamente el entorno de demostración; no ejecutarlo en producción.

Para revisar los conteos de objetos y datos demo:

```cmd
C:\xampp\mysql\bin\mysql.exe -u root --default-character-set=utf8mb4 -e "source C:/xampp/htdocs/sistema-gestion-citas/database/tests/verificar_instalacion.sql"
```

Para una base `sistema_citas` ya existente, `database/07_migracion_tokens_recuperacion.sql`
crea solo la tabla de tokens si todavía no existe; no aplica el resto de cambios
del instalador consolidado. Consulta `docs/instalacion.md` para el procedimiento
completo.

## Script completo

`database/sistema_citas_completo.sql` es el entregable único y la fuente de
verdad. Incluye, en orden:

1. `DROP`/`CREATE DATABASE` con `utf8mb4` y `utf8mb4_unicode_ci`.
2. Configuración de sesión (`SET NAMES`, zona horaria, `sql_mode`, FK checks).
3. 9 tablas con PK, FK, `UNIQUE`, `CHECK`, índices y la columna generada
   `citas.reserva_activa`.
4. Datos demo coherentes con fechas relativas a `CURDATE()`.
5. 5 funciones.
6. 32 procedimientos almacenados.
7. 11 vistas.
8. 5 triggers (consolidados desde `database/06_triggers.sql`).

Verificado en MariaDB 10.4.32: **9 tablas, 5 funciones, 32 procedimientos,
11 vistas, 5 triggers**. La instalación es idempotente: puede ejecutarse dos
veces seguidas sin errores (la segunda vuelve a crear todo desde cero).

## Triggers

El proyecto define **5 triggers** en `database/06_triggers.sql` (incluidos en `database/sistema_citas_completo.sql`):

- `trg_usuarios_after_insert`: crea automáticamente la fila en `notificaciones_config` para todo usuario nuevo.
- `trg_horarios_before_insert` y `trg_horarios_before_update`: validan `hora_inicio < hora_fin` y la coherencia entre horarios regulares y excepciones.
- `trg_citas_before_update`: bloquea modificaciones a citas terminales, valida transiciones de estado permitidas y exige 24 h de anticipación al reprogramar fecha/hora.
- `trg_usuarios_before_update`: impide desactivar o cambiar el rol del último administrador activo.

La doble reserva sigue garantizada con `citas.reserva_activa` + `uq_citas_reserva_activa`, y el historial de estados se registra en los procedimientos almacenados para evitar duplicados.

## Modelo de negocio

Resumen de las reglas implementadas (detalle en `docs/modelo_negocio.md`):

- **Estados:** `programada`, `confirmada`, `en_curso`, `reprogramada`,
  `completada`, `cancelada`, `no_asistio`. Los tres últimos son terminales.
- **Transiciones:** validadas en `sp_admin_cambiar_estado_cita` y
  `sp_atender_cita_medica`.
- **Regla de 24 h:** `fn_validar_anticipacion_24h` se aplica al registrar,
  cancelar y reprogramar.
- **Reserva:** se valida paciente/médico activos, día y horario regular,
  excepciones, y choque de médico y de paciente. La clave única es la garantía
  final ante concurrencia.
- **Horarios:** regulares por día de la semana y excepciones por fecha; los
  slots se generan con `duracion_consulta_min`.
- **Auditoría:** `citas_historial` guarda estado anterior/nuevo, autor, motivo,
  observación y fecha.
- **Notificaciones:** solo preferencias; no se almacenan envíos.
- **Baja de usuarios:** lógica (`usuarios.activo = 0`).

## Recuperación de contraseña

`sp_actualizar_password` acepta el correo de una cuenta activa y el hash de la
nueva contraseña; rechaza valores vacíos y contraseñas en texto plano. Solo debe
invocarlo el backend después de validar un enlace de un solo uso. La API guarda
únicamente el hash SHA-256 del token, lo invalida después de usarlo y genera el
hash de contraseña con `password_hash()`. Nunca debe exponerse este
procedimiento directamente al cliente.

El backend requiere PHP 8, Composer y las dependencias del proyecto. Ejecuta
`composer install` en la raíz y copia `.env.example` a `.env` (`copy .env.example .env`
en CMD); configura allí los parámetros de MariaDB y SMTP. El enlace de
restablecimiento usa `APP_BASE_URL` como la URL raíz del proyecto. Sin
configuración SMTP completa, la API rechaza la solicitud sin revelar si el correo
pertenece a una cuenta. En producción, usa una URL HTTPS en `APP_BASE_URL`.

## Credenciales de demostración

| Rol | Correo | Contraseña |
|---|---|---|
| Administrador | `admin@clinica.com` | `password` |
| Médico | `atorres@clinica.com` | `password` |
| Paciente | `ana@gmail.com` | `password` |

Las cuentas demo usan un hash bcrypt de la contraseña indicada. Son credenciales
públicas para desarrollo local: no reutilizarlas ni desplegarlas en producción.

## Pruebas

### Batería automatizada aislada (recomendada)

Crea `sistema_citas_test`, instala dos veces para comprobar idempotencia, aplica
la migración de tokens, ejecuta el verificador y todas las pruebas, y elimina la
base al finalizar. **No modifica `sistema_citas`.**

```powershell
powershell -NoProfile -ExecutionPolicy Bypass -File database/tests/ejecutar_pruebas.ps1
```

Conserva la base de pruebas con `-KeepDatabase`.

Prueba de concurrencia (dos reservas simultáneas, exactamente una gana):

```powershell
powershell -NoProfile -ExecutionPolicy Bypass -File database/tests/pruebas_concurrencia.ps1
```

### Pruebas manuales

Si prefieres ejecutarlas sobre una base desechable ya instalada, usa `--force`
porque algunas pruebas provocan errores intencionales:

```bash
mysql -u root --default-character-set=utf8mb4 < database/tests/verificar_instalacion.sql
mysql --force -u root --default-character-set=utf8mb4 < database/tests/pruebas_procedimientos_funciones.sql
mysql -u root --default-character-set=utf8mb4 < database/tests/pruebas_vistas.sql
mysql --force -u root --default-character-set=utf8mb4 < database/05_transactions.sql
```

## Usuario de aplicación con permisos mínimos

No uses `root` para la aplicación. Edita y ejecuta
`database/08_usuario_aplicacion.sql`, y configura `DB_USER`/`DB_PASSWORD` en
`.env`. El script crea `sistema_citas_app`@`localhost` con `SELECT`/`UPDATE` de
columnas concretas, acceso a tokens, `SELECT` sobre las vistas y `EXECUTE` sobre
rutinas; sin DDL ni `FILE`. Detalle en `docs/seguridad.md`.

## Respaldo y restauración

```powershell
powershell -NoProfile -ExecutionPolicy Bypass -File database/backup/respaldo.ps1
powershell -NoProfile -ExecutionPolicy Bypass -File database/backup/restaurar.ps1 -File database/backup/salidas/ARCHIVO.sql
```

El respaldo usa `mysqldump --single-transaction --routines --triggers --events`.
La restauración es destructiva para las tablas incluidas.

## Documentación

- `docs/diccionario_datos.md`: columnas, tipos, claves y restricciones.
- `docs/diagrama_er.md`: diagrama entidad-relación (Mermaid).
- `docs/inventario_objetos.md`: tablas, funciones, procedimientos, vistas y triggers.
- `docs/modelo_negocio.md`: estados, transiciones, regla de 24 h, horarios y auditoría.
- `docs/instalacion.md`: instalación, verificación, pruebas, respaldos y problemas.
- `docs/seguridad.md`: permisos mínimos, secretos, vistas y despliegue.
- `docs/evidencia_verificacion_20261127.txt`: salida real de verificación y pruebas.

## Estado actual

- Base de datos: esquema, funciones, 32 procedimientos, 11 vistas, recuperación
  de contraseña, auditoría de citas y pruebas de concurrencia. Sin triggers ni
  eventos programados.
- Backend: endpoints de recuperación de contraseña con token de un solo uso y
  transporte SMTP configurable. El inicio de sesión continúa siendo una
  simulación de la interfaz y aún no valida credenciales contra el backend.
- Frontend: vistas estáticas con datos de ejemplo para pacientes, médicos y
  administradores; falta conectar formularios, filtros y acciones con la API.
  Los módulos de médico y administrador reutilizan el diseño y la estructura
  visual del módulo de paciente.
