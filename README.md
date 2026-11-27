# Sistema de Gestión de Citas Médicas

Sistema web para la gestión de citas de un centro de salud (pacientes, médicos y
administradores), construido sobre PHP, MySQL/MariaDB y JavaScript.

## Estructura del proyecto

```text
sistema-gestion-citas/
├── database/                          # Base de datos
│   ├── sistema_citas_completo.sql     # Instalador único principal
│   ├── 01_esquema.sql                 # Tablas + datos de prueba
│   ├── 02_funciones.sql               # Funciones definidas por el usuario
│   ├── 03_procedimientos.sql          # Procedimientos almacenados
│   ├── 04_vistas.sql                  # Vistas
│   ├── 05_transactions.sql            # Verificación de transacciones
│   └── tests/
│       ├── pruebas_procedimientos_funciones.sql
│       └── pruebas_vistas.sql
├── backend/                           # API REST
│   ├── config/                        # Conexión a la base de datos
│   ├── controllers/                   # Manejo de peticiones y respuestas
│   ├── models/                        # Consultas y acceso a datos
│   ├── middlewares/                   # Sesión, autenticación y roles
│   ├── routes/                        # Definición de endpoints
│   └── helpers/                       # Utilidades y validaciones
├── frontend/                          # Interfaz de usuario
│   ├── assets/                        # CSS y JS del cliente
│   ├── views/
│   │   ├── admin/                     # Panel general, citas, médicos, pacientes y reportes
│   │   ├── medico/                    # Panel, agenda de citas y horarios
│   │   ├── paciente/                  # Panel, citas, agenda, notificaciones y perfil
│   │   └── auth/                      # Inicio de sesión y registro
│   └── index.html                     # Punto de entrada
├── docs/                              # Documentación
└── README.md
```

## Instalación de la base de datos

El archivo principal es `database/sistema_citas_completo.sql`. En XAMPP, inicia
MySQL/MariaDB y ejecuta desde **CMD** en la carpeta raíz del proyecto:

```cmd
C:\xampp\mysql\bin\mysql.exe -u root --default-character-set=utf8mb4 < database\sistema_citas_completo.sql
```

También se puede importar ese mismo archivo desde phpMyAdmin. No es necesario
ejecutar los módulos `01`–`05` para instalar el proyecto.

Para una base `sistema_citas` ya existente, ejecuta
`database/07_migracion_tokens_recuperacion.sql` en lugar de volver a ejecutar el
instalador destructivo; la migración solo crea la tabla de tokens si todavía no
existe.

> **ADVERTENCIA: este instalador es destructivo.** Ejecuta `DROP DATABASE IF
> EXISTS sistema_citas` y elimina todos los datos actuales de esa base antes de
> crearla de nuevo. Solo debe usarse en una instalación limpia o para reiniciar
> deliberadamente el entorno de demostración; no ejecutarlo en producción.

El script fija charset, zona horaria y modo SQL de la sesión, y crea las tablas,
datos demo, funciones, procedimientos y vistas. El instalador actual todavía no
crea triggers (pendiente de completar el punto 3.2). Para revisar los conteos de
objetos y datos, ejecutar `database/tests/verificar_instalacion.sql`. Cada
ejecución del instalador vuelve a borrar y reconstruir `sistema_citas`.

### Recuperación de contraseña

`sp_actualizar_password` acepta el correo de una cuenta activa y el hash de la
nueva contraseña; rechaza valores vacíos y contraseñas en texto plano. Solo
debe invocarlo el backend después de validar un enlace de un solo uso. La API
guarda únicamente el hash SHA-256 del token, lo invalida después de usarlo y
genera el hash de contraseña con `password_hash()`. Nunca debe exponerse este
procedimiento directamente al cliente.

El backend requiere PHP 8, Composer y las dependencias del proyecto. Ejecuta
`composer install` en la raíz y copia `.env.example` a `.env` (`copy .env.example .env`
en CMD); configura allí
los parámetros de MariaDB y SMTP. El enlace de restablecimiento usa
`APP_BASE_URL` como la URL raíz del proyecto. Sin configuración SMTP completa,
la API rechaza la solicitud sin revelar si el correo pertenece a una cuenta.
En producción, usa una URL HTTPS en `APP_BASE_URL`.

### Credenciales de demostración

| Rol | Correo | Contraseña |
|---|---|---|
| Administrador | `admin@clinica.com` | `password` |
| Médico | `atorres@clinica.com` | `password` |
| Paciente | `ana@gmail.com` | `password` |

Las cuentas demo usan un hash bcrypt de la contraseña indicada. Son credenciales
públicas para desarrollo local: no reutilizarlas ni desplegarlas en producción.

## Pruebas

Primero instala la base con `database/sistema_citas_completo.sql`. Los
siguientes scripts crean y modifican datos, y algunas pruebas provocan
errores de forma intencional; ejecutarlos solo en una base desechable y usar
`--force` para que continúen:

```bash
# Verificacion de objetos y datos de la instalacion
mysql -u root --default-character-set=utf8mb4 < database/tests/verificar_instalacion.sql

# Procedimientos almacenados y funciones
mysql --force -u root --default-character-set=utf8mb4 < database/tests/pruebas_procedimientos_funciones.sql

# Vistas
mysql -u root --default-character-set=utf8mb4 < database/tests/pruebas_vistas.sql

# Integridad transaccional (ROLLBACK, SAVEPOINT, COMMIT y atomicidad)
mysql --force -u root --default-character-set=utf8mb4 < database/05_transactions.sql
```

## Estado actual

- Base de datos: esquema, funciones, procedimientos, vistas, recuperación de
  contraseña y pruebas de transacciones.
- Backend: endpoints de recuperación de contraseña con token de un solo uso y
  transporte SMTP configurable. El inicio de sesión continúa siendo una
  simulación de la interfaz y aún no valida credenciales contra el backend.
- Frontend: vistas estáticas con datos de ejemplo para pacientes, médicos y
  administradores; falta conectar formularios, filtros y acciones con la API.
  Los módulos de médico y administrador reutilizan el diseño y la estructura
  visual del módulo de paciente.
