# Guía de Tests de Funcionamiento y Capturas de Pantalla

Documento de evidencias para el **Punto 4 del Trabajo Final**:

> *"Presentar también capturas de pantalla para cada test de funcionamiento de todo lo que funciona en su proyecto de forma detallada, si desea tipee la explicación."*

---

## Instrucciones rápidas antes de tomar las capturas

1. Inicia **Apache** y **MySQL** en el **Panel de Control de XAMPP**.
2. Reinicia la base de datos en limpio ejecutando `database/sistema_citas_completo.sql` para empezar con los datos iniciales exactos.
3. Crea una subcarpeta `database/tests/capturas/` (o pega las imágenes directamente en un documento Word/PDF siguiendo el mismo orden `T01`–`T22`).
4. Para cada prueba, toma la captura de pantalla donde se vea claramente **la pantalla/consulta** y **el resultado** (mensaje de éxito, mensaje de error controlado o tabla actualizada).

---

## Bloque 1 — Pruebas de Base de Datos (MySQL Workbench)

### Test T01: Instalación completa y verificación de objetos
- **Qué se prueba:** Creación de la base `sistema_citas` desde `database/sistema_citas_completo.sql` y validación con `database/tests/verificar_instalacion.sql`.
- **Pasos:**
  1. Abrir `database/sistema_citas_completo.sql` en MySQL Workbench y ejecutarlo completo.
  2. Abrir `database/tests/verificar_instalacion.sql` y ejecutarlo.
- **Resultado esperado:** Las 22 filas de verificación en estado `OK` (**9 tablas, 5 funciones, 32 procedimientos, 11 vistas y 5 triggers**).
- **Evidencia (captura):**
  > `![T01 - Verificación de instalación](capturas/T01_verificar_instalacion.png)`
- **Explicación:** Se comprueba que el script único crea correctamente toda la estructura relacional, restricciones, funciones, procedimientos almacenados, vistas, triggers y datos de ejemplo sin errores.

---

### Test T02: Funcionamiento de las 11 vistas
- **Qué se prueba:** Consultas sobre `vw_agenda_paciente`, `vw_agenda_medico`, `vw_medicos_horarios`, `vw_recordatorios_pendientes`, `vw_reporte_general_citas`, `vw_vista_medico_pacientes`, `vw_vista_admin_medicosypacientes`, `vw_recordatorios_2h`, `vw_historial_citas`, `vw_disponibilidad_medico` y `vw_citas_admin`.
- **Pasos:** Ejecutar `database/tests/pruebas_vistas.sql` en MySQL Workbench.
- **Resultado esperado:** Todas las vistas devuelven filas coherentes sin errores.
- **Evidencia (captura):**
  > `![T02 - Pruebas de vistas](capturas/T02_pruebas_vistas.png)`

---

### Test T03: Procedimientos almacenados y funciones (CRUD y reglas de negocio)
- **Qué se prueba:** Ejecución de procedimientos CRUD (`sp_registrar_cita`, `sp_reprogramar_cita`, `sp_cancelar_cita`, `sp_registrar_paciente`, `sp_atender_cita_medica`, etc.) y funciones (`fn_calcular_edad`, `fn_validar_anticipacion_24h`, `fn_obtener_tasa_completacion`).
- **Pasos:** Ejecutar `database/tests/pruebas_procedimientos_funciones.sql` (con `--force` en consola o por secciones en Workbench).
- **Resultado esperado:** Los casos válidos insertan/actualizan registros y generan historial en `citas_historial`; los casos inválidos (horario fuera de turno, choque de médico/paciente, menos de 24 h) son rechazados con `SQLSTATE '45000'`.
- **Evidencia (captura):**
  > `![T03 - Procedimientos y funciones](capturas/T03_procedimientos_funciones.png)`

---

### Test T04: Validación de los 5 triggers
- **Qué se prueba:** Disparo automático de los 5 triggers definidos en `database/06_triggers.sql` (integrados en `sistema_citas_completo.sql`).
- **Consultas de prueba (ejecutar una por una en Workbench):**
  ```sql
  USE sistema_citas;

  -- 1) Ver los 5 triggers activos
  SHOW TRIGGERS;

  -- 2) trg_horarios_before_insert (DEBE DAR ERROR: hora_inicio >= hora_fin)
  INSERT INTO horarios_medicos (id_medico, tipo, dia_semana, hora_inicio, hora_fin)
  VALUES (1, 'regular', 1, '15:00:00', '10:00:00');

  -- 3) trg_citas_before_update (DEBE DAR ERROR: cita completada en estado terminal)
  UPDATE citas SET estado = 'programada' WHERE id_cita = 1;

  -- 4) trg_usuarios_before_update (DEBE DAR ERROR: ultimo administrador activo)
  UPDATE usuarios SET activo = 0 WHERE id_usuario = 1;
  ```
- **Resultado esperado:** `SHOW TRIGGERS` lista los 5 triggers y las 3 consultas inválidas devuelven error controlado (`Error Code: 1644`).
- **Evidencia (captura):**
  > `![T04 - Validación de triggers](capturas/T04_triggers.png)`

---

## Bloque 2 — Autenticación y Control de Acceso

### Test T05: Registro de nuevo paciente
- **URL:** `http://localhost/sistema-gestion-citas/frontend/views/auth/register.html`
- **Qué se prueba:** Alta real de usuario con rol `paciente` invocando `sp_registrar_paciente` y creación automática de `notificaciones_config` por `trg_usuarios_after_insert`.
- **Pasos:**
  1. Completar nombre, DNI (8 dígitos), teléfono, correo nuevo y contraseña (mín. 6 caracteres).
  2. Hacer clic en **Crear cuenta**.
- **Resultado esperado:** Redirige a `login.html` mostrando la alerta verde *"Cuenta creada correctamente. Ya puedes iniciar sesión."* y el usuario queda guardado en `usuarios`, `pacientes` y `notificaciones_config`.
- **Evidencia (captura):**
  > `![T05 - Registro de paciente](capturas/T05_registro_paciente.png)`

---

### Test T06: Inicio de sesión válido e inválido
- **URL:** `http://localhost/sistema-gestion-citas/frontend/views/auth/login.html`
- **Qué se prueba:** Validación real de credenciales con `password_verify()` en `AuthController::login` y redirección automática según el rol.
- **Pasos:**
  1. **Caso inválido:** ingresar `ana@gmail.com` con contraseña incorrecta → debe mostrar alerta roja *"Correo o contraseña incorrectos."*
  2. **Caso válido:** ingresar `ana@gmail.com` / `password` → redirige al panel de Paciente (`paciente/dashboard.html`).
- **Evidencia (captura):**
  > `![T06a - Login error](capturas/T06a_login_error.png)`
  > `![T06b - Login exitoso](capturas/T06b_login_ok.png)`

---

### Test T07: Cierre de sesión y protección de rutas
- **Qué se prueba:** Sesiones PHP (`AuthMiddleware`) y redirección automática si un usuario intenta entrar a una vista sin sesión o de otro rol.
- **Pasos:**
  1. Estando logueado como paciente, intentar abrir `frontend/views/admin/dashboard.html` → redirige automáticamente a `paciente/dashboard.html`.
  2. Hacer clic en **Cerrar sesión** → vuelve a `login.html`.
- **Evidencia (captura):**
  > `![T07 - Cierre de sesión](capturas/T07_logout.png)`

---

## Bloque 3 — Módulo Paciente

*(Iniciar sesión con `ana@gmail.com` / `password`)*

### Test T08: Panel principal del paciente
- **URL:** `frontend/views/paciente/dashboard.html`
- **Qué se prueba:** Carga dinámica de métricas (`sp_obtener_metricas_dashboard_paciente`) y próximas citas (`vw_agenda_paciente`).
- **Resultado esperado:** Saludo personalizado (*Hola, Ana*), contadores reales de *Próximas citas*, *Completadas* y *Canceladas*, y listado de citas activas.
- **Evidencia (captura):**
  > `![T08 - Dashboard Paciente](capturas/T08_paciente_dashboard.png)`

---

### Test T09: Agendar nueva cita con horarios disponibles dinámicos
- **URL:** `frontend/views/paciente/agendar.html`
- **Qué se prueba:** Listado de médicos activos (`sp_listar_medicos`), cálculo real de slots libres (`sp_obtener_horarios_disponibles_medico`) y registro de cita (`sp_registrar_cita`).
- **Pasos:**
  1. Seleccionar un médico (ej. *Dra. Carmen Ruiz — Medicina General*) y verificar que aparezca su consultorio, duración y horario.
  2. Elegir un día laboral con al menos 24 h de anticipación (lunes a viernes) y verificar que el selector **Hora** cargue los horarios libres reales.
  3. Escribir un motivo de consulta y hacer clic en **Confirmar Reserva**.
- **Resultado esperado:** Alerta verde *"Cita reservada exitosamente"* y redirección a `mis_citas.html` mostrando la cita creada.
- **Evidencia (captura):**
  > `![T09a - Formulario agendar cita](capturas/T09a_paciente_agendar.png)`
  > `![T09b - Confirmación de reserva](capturas/T09b_paciente_agendar_ok.png)`

---

### Test T10: Reprogramar y cancelar cita
- **URL:** `frontend/views/paciente/mis_citas.html`
- **Qué se prueba:** Modal de reprogramación (`sp_reprogramar_cita`) y cancelación (`sp_cancelar_cita`), respetando la regla de 24 h y guardando auditoría en `citas_historial`.
- **Pasos:**
  1. En la cita recién creada (más de 24 h), pulsar **Reprogramar**, elegir otra fecha/hora disponible y pulsar **Guardar nueva fecha** → el estado pasa a **Reprogramada**.
  2. Pulsar **Cancelar** sobre esa misma cita y confirmar → pasa a la sección **Historial** con estado **Cancelada**.
- **Evidencia (captura):**
  > `![T10a - Modal reprogramar cita](capturas/T10a_paciente_reprogramar.png)`
  > `![T10b - Cita reprogramada y cancelada](capturas/T10b_paciente_mis_citas.png)`

---

### Test T11: Notificaciones y preferencias
- **URL:** `frontend/views/paciente/notificaciones.html`
- **Qué se prueba:** Alertas dinámicas generadas desde citas próximas e historial de estados, más guardado de preferencias (`sp_actualizar_preferencias`).
- **Pasos:** Marcar/desmarcar casillas de *Notificaciones por correo*, *WhatsApp*, *24 horas* o *2 horas* y pulsar **Guardar preferencias**.
- **Resultado esperado:** Alerta verde *"Preferencias de notificación actualizadas."* y los cambios persisten al recargar la página (`F5`).
- **Evidencia (captura):**
  > `![T11 - Notificaciones y preferencias](capturas/T11_paciente_notificaciones.png)`

---

### Test T12: Actualización de perfil del paciente
- **URL:** `frontend/views/paciente/perfil.html`
- **Qué se prueba:** Carga con `fn_obtener_perfil_paciente_json` y actualización mediante `sp_actualizar_datos_usuario` y `sp_actualizar_perfil_paciente`.
- **Pasos:** Modificar teléfono o tipo de sangre y pulsar **Guardar Cambios**.
- **Resultado esperado:** Alerta verde *"Perfil actualizado correctamente."* y los datos se mantienen al recargar.
- **Evidencia (captura):**
  > `![T12 - Perfil del paciente](capturas/T12_paciente_perfil.png)`

---

## Bloque 4 — Módulo Médico

*(Cerrar sesión e iniciar con `atorres@clinica.com` / `password`)*

### Test T13: Panel del médico y agenda del día
- **URL:** `frontend/views/medico/dashboard.html` y `frontend/views/medico/agenda.html`
- **Qué se prueba:** Métricas del médico (`sp_obtener_metricas_dashboard_medico`) y citas del día actual (`vw_agenda_medico`).
- **Resultado esperado:** Tarjetas *Hoy*, *En curso*, *Próximas* y *Pacientes* con cifras reales y agenda del día con botones de acción.
- **Evidencia (captura):**
  > `![T13a - Dashboard Médico](capturas/T13a_medico_dashboard.png)`
  > `![T13b - Agenda del día](capturas/T13b_medico_agenda.png)`

---

### Test T14: Atender y completar cita médica con notas
- **URL:** `frontend/views/medico/agenda.html` (o `medico/citas.html`)
- **Qué se prueba:** Flujo clínico `programada/confirmada → en_curso → completada` mediante `sp_atender_cita_medica`.
- **Pasos:**
  1. En una cita `en_curso` (o tras pulsar **Iniciar** en una cita activa), pulsar **Completar**.
  2. Ingresar un diagnóstico/observación en el modal **Completar consulta** y pulsar **Marcar como completada**.
- **Resultado esperado:** Estado actualizado a **Completada**, notas visibles en la cita y registro agregado en `citas_historial`.
- **Evidencia (captura):**
  > `![T14a - Modal completar consulta](capturas/T14a_medico_completar_modal.png)`
  > `![T14b - Cita completada con notas](capturas/T14b_medico_cita_completada.png)`

---

### Test T15: Todas las citas y directorio de pacientes del médico
- **URL:** `frontend/views/medico/citas.html` y `frontend/views/medico/pacientes.html`
- **Qué se prueba:** Listado histórico del médico (`vw_agenda_medico`) y tarjetas de pacientes atendidos (`sp_listar_pacientes_por_medico`).
- **Resultado esperado:** Se muestran las citas con sus estados/notas y el directorio con DNI, teléfono, tipo de sangre, total de citas y última cita de cada paciente.
- **Evidencia (captura):**
  > `![T15a - Todas las citas del médico](capturas/T15a_medico_citas.png)`
  > `![T15b - Mis pacientes](capturas/T15b_medico_pacientes.png)`

---

### Test T16: Perfil profesional, horario semanal y bloqueo de fechas
- **URL:** `frontend/views/medico/perfil.html`
- **Qué se prueba:** `fn_obtener_perfil_medico_json`, `sp_actualizar_perfil_medico`, `sp_guardar_horario_regular_medico`, `sp_bloquear_fecha_medico` y `sp_eliminar_excepcion_horario`.
- **Pasos:**
  1. Actualizar consultorio o duración de consulta y pulsar **Guardar cambios**.
  2. Registrar un horario regular (ej. Sábado `09:00`–`12:00`).
  3. Registrar un bloqueo en una fecha futura sin citas y luego probar **Eliminar** sobre ese bloqueo.
- **Resultado esperado:** Cada operación muestra su confirmación verde y actualiza el resumen de horarios y excepciones en pantalla.
- **Evidencia (captura):**
  > `![T16 - Perfil y horarios del médico](capturas/T16_medico_perfil_horarios.png)`

---

## Bloque 5 — Módulo Administrador

*(Cerrar sesión e iniciar con `admin@clinica.com` / `password`)*

### Test T17: Panel general de administración
- **URL:** `frontend/views/admin/dashboard.html`
- **Qué se prueba:** `sp_obtener_metricas_dashboard_admin`, citas recientes (`vw_citas_admin`) y médicos activos con carga de citas del día.
- **Resultado esperado:** Las 4 tarjetas de métricas y las 2 listas inferiores muestran datos reales de la base de datos.
- **Evidencia (captura):**
  > `![T17 - Dashboard Admin](capturas/T17_admin_dashboard.png)`

---

### Test T18: Gestión de citas (filtro y cambio de estado validado)
- **URL:** `frontend/views/admin/citas.html`
- **Qué se prueba:** Filtrado (`sp_listar_citas_admin`) y cambio administrativo de estado (`sp_admin_cambiar_estado_cita` + `trg_citas_before_update`).
- **Pasos:**
  1. Filtrar por un estado (ej. *Programada*) y luego volver a *Todos los estados*.
  2. Cambiar una cita de *Programada* a *Confirmada* → éxito (alerta verde y badge actualizado).
  3. Verificar que las citas en estado terminal (*Completada*, *Cancelada*, *No asistió*) tengan el selector bloqueado.
- **Evidencia (captura):**
  > `![T18 - Gestión de citas Admin](capturas/T18_admin_citas.png)`

---

### Test T19: Gestión de pacientes (activar / desactivar cuenta)
- **URL:** `frontend/views/admin/pacientes.html`
- **Qué se prueba:** Listado de pacientes con preferencias y baja/alta lógica (`sp_cambiar_estado_usuario`).
- **Pasos:** Pulsar **Activar** en *Paciente Inactivo* (pasa a *Activo*) y volver a **Desactivar**.
- **Resultado esperado:** Alerta verde y cambio inmediato de etiqueta *Activo / Inactivo* persistido en la tabla `usuarios`.
- **Evidencia (captura):**
  > `![T19 - Gestión de pacientes Admin](capturas/T19_admin_pacientes.png)`

---

### Test T20: Gestión de médicos (registrar médico nuevo y activar/desactivar)
- **URL:** `frontend/views/admin/medicos.html`
- **Qué se prueba:** Modal **+ Agregar médico** conectado a `sp_registrar_medico` + `sp_guardar_horario_regular_medico`, y botón Activar/Desactivar.
- **Pasos:**
  1. Pulsar **+ Agregar médico**, completar todos los campos (nombre, correo, DNI, teléfono, especialidad, consultorio, duración, contraseña y horario) y enviar.
  2. Verificar que el nuevo médico aparezca en la tabla con su horario y estado *Activo*.
- **Evidencia (captura):**
  > `![T20a - Modal agregar médico](capturas/T20a_admin_agregar_medico.png)`
  > `![T20b - Listado de médicos actualizado](capturas/T20b_admin_medicos.png)`

---

## Bloque 6 — Reportes del Sistema (2 puntos de la rúbrica)

### Test T21: Reporte general y rendimiento por médico
- **URL:** `frontend/views/admin/reportes.html`
- **Qué se prueba:** `sp_obtener_reportes_estadisticos`, `fn_obtener_tasa_completacion` y consulta de rendimiento por médico.
- **Resultado esperado:** Gráficos de barras *Citas por estado* y *Citas por especialidad*, 4 tarjetas de *Resumen general* y tabla *Rendimiento por médico* (total, completadas, activas, canceladas/no asistió y % de completación).
- **Evidencia (captura):**
  > `![T21 - Reportes generales y por médico](capturas/T21_admin_reportes.png)`

---

### Test T22: Filtro por rango de fechas, exportación CSV e impresión PDF
- **URL:** `frontend/views/admin/reportes.html`
- **Qué se prueba:** Filtrado dinámico por fechas (`Desde` / `Hasta`), generación de archivo `.csv` descargable y vista de impresión limpia (`@media print`).
- **Pasos:**
  1. Seleccionar un rango de fechas (`Desde` y `Hasta`) y pulsar **Filtrar** → los gráficos, métricas y tabla por médico se recalculan y aparece el texto *"Período filtrado: ..."*.
  2. Pulsar **Exportar CSV** → se descarga `reporte_citas_AAAA-MM-DD.csv` y puede abrirse en Excel.
  3. Pulsar **Imprimir / PDF** → se abre la vista previa limpia sin barra lateral ni botones.
- **Evidencia (captura):**
  > `![T22a - Reporte filtrado por fechas](capturas/T22a_reporte_filtrado.png)`
  > `![T22b - Exportación CSV / Vista PDF](capturas/T22b_reporte_pdf_csv.png)`

---

## Checklist final de entrega (Punto 4)

- [ ] Bloque 1: BD (`T01`–`T04`) — instalación, vistas, SP/funciones y triggers.
- [ ] Bloque 2: Autenticación (`T05`–`T07`) — registro, login válido/inválido y logout.
- [ ] Bloque 3: Paciente (`T08`–`T12`) — panel, agendar, reprogramar, cancelar, notificaciones y perfil.
- [ ] Bloque 4: Médico (`T13`–`T16`) — panel, agenda, completar con notas, pacientes y perfil/horarios.
- [ ] Bloque 5: Admin (`T17`–`T20`) — panel, citas, pacientes y alta de médicos.
- [ ] Bloque 6: Reportes (`T21`–`T22`) — gráficos, rendimiento por médico, filtro por fechas, CSV y PDF.
