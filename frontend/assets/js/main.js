document.addEventListener("DOMContentLoaded", () => {
  const byId = (id) => document.getElementById(id);

  // ─────────────────────────────────────────────────────────────
  // Utilidades compartidas
  // ─────────────────────────────────────────────────────────────

  const STATUS_META = {
    programada: { label: "Programada", badge: "badge-blue", bar: "bar-blue" },
    confirmada: { label: "Confirmada", badge: "badge-green", bar: "bar-green" },
    en_curso: { label: "En curso", badge: "badge-amber", bar: "bar-amber" },
    completada: { label: "Completada", badge: "badge-gray", bar: "bar-gray" },
    cancelada: { label: "Cancelada", badge: "badge-red", bar: "bar-red" },
    reprogramada: { label: "Reprogramada", badge: "badge-blue", bar: "bar-purple" },
    no_asistio: { label: "No asistió", badge: "badge-red", bar: "bar-red" },
  };

  const MONTHS_SHORT = ["Ene", "Feb", "Mar", "Abr", "May", "Jun", "Jul", "Ago", "Sep", "Oct", "Nov", "Dic"];

  function escapeHtml(value) {
    return String(value ?? "")
      .replace(/&/g, "&amp;")
      .replace(/</g, "&lt;")
      .replace(/>/g, "&gt;")
      .replace(/"/g, "&quot;")
      .replace(/'/g, "&#39;");
  }

  function getInitials(name) {
    const clean = String(name || "").trim();
    if (!clean) return "?";
    const parts = clean
      .split(/\s+/)
      .filter((p) => !/^(dr\.?|dra\.?)$/i.test(p));
    const source = parts.length ? parts : clean.split(/\s+/);
    return source
      .slice(0, 2)
      .map((p) => p[0] || "")
      .join("")
      .toUpperCase();
  }

  function formatTime(timeStr) {
    if (!timeStr) return "";
    return String(timeStr).slice(0, 5);
  }

  function formatDateChip(dateStr) {
    if (!dateStr) return { day: "--", month: "---" };
    const parts = String(dateStr).split("-");
    if (parts.length !== 3) return { day: "--", month: "---" };
    const monthIdx = Math.max(0, Math.min(11, parseInt(parts[1], 10) - 1));
    return { day: parts[2], month: MONTHS_SHORT[monthIdx] || "---" };
  }

  function statusBadgeHtml(estado, extraAttr = "") {
    const meta = STATUS_META[estado] || { label: estado || "-", badge: "badge-gray" };
    return `<span class="badge ${meta.badge}"${extraAttr ? " " + extraAttr : ""}>${escapeHtml(meta.label)}</span>`;
  }

  function showAlert(el, message, isSuccess = false) {
    if (!el) return;
    el.textContent = message;
    el.className = `alert ${isSuccess ? "alert--success" : "alert--danger"}`;
    el.style.display = "block";
    el.hidden = false;
  }

  function hideAlert(el) {
    if (!el) return;
    el.style.display = "none";
    el.hidden = true;
  }

  function renderEmptyList(container, message) {
    container.innerHTML = `<div class="list-item"><div class="list-item-body"><p class="list-item-meta">${escapeHtml(message)}</p></div></div>`;
  }

  function summarizeHorarios(horarios) {
    if (!Array.isArray(horarios) || !horarios.length) return "Sin horario registrado";
    const regulares = horarios.filter((h) => h.tipo === "regular" && Number(h.activo) === 1);
    if (!regulares.length) return "Sin horario regular";
    return regulares
      .map((h) => `${(h.dia_semana_nombre || "").slice(0, 3)} ${formatTime(h.hora_inicio)}–${formatTime(h.hora_fin)}`)
      .join(" · ");
  }

  // Fecha actual en la topbar
  const formattedDate = new Date().toLocaleDateString("es-ES", {
    day: "2-digit",
    month: "short",
    year: "numeric",
  });
  const topbarDate = byId("current-date");
  if (topbarDate) topbarDate.textContent = formattedDate;
  const topbarDateInline = byId("current-date-inline");
  if (topbarDateInline) topbarDateInline.textContent = formattedDate;

  // Menú lateral en móviles
  const menuToggle = byId("menu-toggle");
  const sidebar = byId("sidebar");
  const overlay = byId("sidebar-overlay");
  const sidebarClose = byId("sidebar-close");

  if (menuToggle && sidebar && overlay) {
    const openMenu = () => {
      sidebar.classList.add("open");
      overlay.classList.add("open");
      document.body.classList.add("no-scroll");
      menuToggle.setAttribute("aria-expanded", "true");
    };
    const closeMenu = () => {
      sidebar.classList.remove("open");
      overlay.classList.remove("open");
      document.body.classList.remove("no-scroll");
      menuToggle.setAttribute("aria-expanded", "false");
    };

    menuToggle.setAttribute("aria-expanded", "false");
    menuToggle.setAttribute("aria-controls", "sidebar");
    menuToggle.addEventListener("click", () => {
      if (sidebar.classList.contains("open")) closeMenu();
      else openMenu();
    });
    overlay.addEventListener("click", closeMenu);
    if (sidebarClose) sidebarClose.addEventListener("click", closeMenu);
    sidebar.querySelectorAll("a").forEach((link) => link.addEventListener("click", closeMenu));
    document.addEventListener("keydown", (event) => {
      if (event.key === "Escape" && sidebar.classList.contains("open")) {
        closeMenu();
        menuToggle.focus();
      }
    });
  }

  // ─────────────────────────────────────────────────────────────
  // Sesión, protección por rol y cierre de sesión
  // ─────────────────────────────────────────────────────────────

  function updateSidebarUser(user) {
    if (!user) return;
    document.querySelectorAll(".sidebar-footer .user-name").forEach((el) => {
      el.textContent = user.nombre;
    });
    document.querySelectorAll(".sidebar-footer .user-avatar").forEach((el) => {
      el.textContent = getInitials(user.nombre);
    });
  }

  document.querySelectorAll(".sidebar-logout").forEach((link) => {
    link.addEventListener("click", async (event) => {
      event.preventDefault();
      try {
        await window.API.post("logout");
      } catch (_) {
        // Redirigir aunque falle
      }
      window.location.href = "../auth/login.html";
    });
  });

  async function requireSession(expectedRole) {
    try {
      const res = await window.API.get("me");
      const user = res.user;
      if (!user) {
        window.location.href = "../auth/login.html";
        return null;
      }
      if (expectedRole && user.rol !== expectedRole) {
        const redirects = {
          admin: "../admin/dashboard.html",
          medico: "../medico/dashboard.html",
          paciente: "../paciente/dashboard.html",
        };
        window.location.href = redirects[user.rol] || "../auth/login.html";
        return null;
      }
      updateSidebarUser(user);
      return user;
    } catch (_) {
      window.location.href = "../auth/login.html";
      return null;
    }
  }

  // ─────────────────────────────────────────────────────────────
  // Modal compartido de reprogramación
  // ─────────────────────────────────────────────────────────────

  function setupRescheduleDialog(onSuccess) {
    const dialog = byId("reschedule-dialog");
    const form = byId("reschedule-form");
    if (!dialog || !form) return null;

    const closeBtn = byId("close-reschedule");
    const cancelBtn = byId("cancel-reschedule");
    const dateInput = byId("reschedule-date");
    const timeSelect = byId("reschedule-time");
    const reasonInput = byId("reschedule-reason");
    const alertBox = byId("reschedule-alert");
    const submitBtn = form.querySelector('button[type="submit"]');

    let currentCitaId = null;
    let currentMedicoId = null;

    const tomorrow = new Date(Date.now() + 86400000).toISOString().split("T")[0];
    if (dateInput) dateInput.setAttribute("min", tomorrow);

    if (closeBtn) closeBtn.addEventListener("click", () => dialog.close());
    if (cancelBtn) cancelBtn.addEventListener("click", () => dialog.close());

    async function loadSlots() {
      const fecha = dateInput.value;
      if (!currentMedicoId || !fecha) {
        timeSelect.innerHTML = '<option value="">Selecciona una fecha</option>';
        return;
      }
      timeSelect.innerHTML = '<option value="">Cargando horarios...</option>';
      timeSelect.disabled = true;
      try {
        const res = await window.API.get("horarios-disponibles", {
          id_medico: currentMedicoId,
          fecha,
        });
        const slots = res.horarios || [];
        if (!slots.length) {
          timeSelect.innerHTML = '<option value="">Sin horarios disponibles ese día</option>';
        } else {
          timeSelect.innerHTML =
            '<option value="">Seleccionar hora...</option>' +
            slots.map((h) => `<option value="${escapeHtml(h)}">${escapeHtml(h)}</option>`).join("");
        }
      } catch (err) {
        timeSelect.innerHTML = '<option value="">No se pudieron cargar horarios</option>';
        showAlert(alertBox, err.message, false);
      } finally {
        timeSelect.disabled = false;
      }
    }

    if (dateInput) dateInput.addEventListener("change", loadSlots);

    form.addEventListener("submit", async (event) => {
      event.preventDefault();
      hideAlert(alertBox);
      if (!currentCitaId || !dateInput.value || !timeSelect.value) {
        showAlert(alertBox, "Selecciona una fecha y una hora disponible.", false);
        return;
      }
      if (submitBtn) submitBtn.disabled = true;
      try {
        await window.API.post("cita-reprogramar", {
          id_cita: currentCitaId,
          fecha: dateInput.value,
          hora: timeSelect.value,
          motivo: reasonInput ? reasonInput.value : "",
        });
        dialog.close();
        if (typeof onSuccess === "function") await onSuccess();
      } catch (err) {
        showAlert(alertBox, err.message, false);
      } finally {
        if (submitBtn) submitBtn.disabled = false;
      }
    });

    return {
      open(citaId, medicoId) {
        currentCitaId = Number(citaId);
        currentMedicoId = Number(medicoId);
        form.reset();
        hideAlert(alertBox);
        timeSelect.innerHTML = '<option value="">Selecciona una fecha</option>';
        dialog.showModal();
      },
    };
  }

  // ─────────────────────────────────────────────────────────────
  // Modal de completar consulta (Médico)
  // ─────────────────────────────────────────────────────────────

  function setupCompleteDialog(onSuccess) {
    const dialog = byId("complete-dialog");
    const form = byId("complete-form");
    if (!dialog || !form) return null;

    const closeBtn = byId("close-complete");
    const cancelBtn = byId("cancel-complete");
    const notesInput = byId("complete-notes");
    const alertBox = byId("complete-alert");
    const submitBtn = form.querySelector('button[type="submit"]');

    let currentCitaId = null;

    if (closeBtn) closeBtn.addEventListener("click", () => dialog.close());
    if (cancelBtn) cancelBtn.addEventListener("click", () => dialog.close());

    form.addEventListener("submit", async (event) => {
      event.preventDefault();
      hideAlert(alertBox);
      if (!currentCitaId) return;
      if (submitBtn) submitBtn.disabled = true;
      try {
        await window.API.post("cita-atender", {
          id_cita: currentCitaId,
          estado: "completada",
          notas_medico: notesInput ? notesInput.value : "",
        });
        dialog.close();
        if (typeof onSuccess === "function") await onSuccess();
      } catch (err) {
        showAlert(alertBox, err.message, false);
      } finally {
        if (submitBtn) submitBtn.disabled = false;
      }
    });

    return {
      open(citaId) {
        currentCitaId = Number(citaId);
        form.reset();
        hideAlert(alertBox);
        dialog.showModal();
      },
    };
  }

  // ─────────────────────────────────────────────────────────────
  // 1. AUTENTICACIÓN: Login y Registro
  // ─────────────────────────────────────────────────────────────

  const loginForm = byId("login-form");
  if (loginForm) {
    const errorDiv = byId("error-message");
    const params = new URLSearchParams(window.location.search);
    if (params.get("registered") === "1") {
      showAlert(errorDiv, "Cuenta creada correctamente. Ya puedes iniciar sesión.", true);
    }

    loginForm.addEventListener("submit", async (event) => {
      event.preventDefault();
      hideAlert(errorDiv);

      const email = byId("email").value.trim();
      const password = byId("password").value;
      const submitBtn = loginForm.querySelector('button[type="submit"]');

      if (!email || !password) {
        showAlert(errorDiv, "Por favor, completa todos los campos.", false);
        return;
      }

      if (submitBtn) submitBtn.disabled = true;
      try {
        const res = await window.API.post("login", { email, password });
        window.location.href = res.redirect || "../paciente/dashboard.html";
      } catch (err) {
        showAlert(errorDiv, err.message, false);
      } finally {
        if (submitBtn) submitBtn.disabled = false;
      }
    });
  }

  const registerForm = byId("register-form");
  if (registerForm) {
    const errorDiv = byId("error-message");

    registerForm.addEventListener("submit", async (event) => {
      event.preventDefault();
      hideAlert(errorDiv);

      const nombre = byId("name").value.trim();
      const dni = byId("dni").value.trim();
      const telefono = byId("tel").value.trim();
      const email = byId("email").value.trim();
      const password = byId("password").value;
      const submitBtn = registerForm.querySelector('button[type="submit"]');

      if (password.length < 6) {
        showAlert(errorDiv, "La contraseña debe tener al menos 6 caracteres.", false);
        return;
      }

      if (submitBtn) submitBtn.disabled = true;
      try {
        await window.API.post("register", { nombre, dni, telefono, email, password });
        window.location.href = "login.html?registered=1";
      } catch (err) {
        showAlert(errorDiv, err.message, false);
      } finally {
        if (submitBtn) submitBtn.disabled = false;
      }
    });
  }

  // ─────────────────────────────────────────────────────────────
  // 2. VISTAS DE PACIENTE
  // ─────────────────────────────────────────────────────────────

  const page = document.body.dataset.page || "";

  if (page === "paciente-dashboard") {
    (async () => {
      const user = await requireSession("paciente");
      if (!user) return;
      try {
        const data = await window.API.get("paciente-dashboard");
        const firstName = (data.user.nombre || "").split(" ")[0] || "Paciente";
        const greeting = byId("patient-greeting");
        if (greeting) greeting.textContent = `Hola, ${firstName}`;

        if (byId("stat-proximas")) byId("stat-proximas").textContent = data.metricas.citas_proximas;
        if (byId("stat-completadas")) byId("stat-completadas").textContent = data.metricas.citas_completadas;
        if (byId("stat-canceladas")) byId("stat-canceladas").textContent = data.metricas.citas_canceladas;

        const list = byId("upcoming-appointments-list");
        if (list) {
          const proximas = data.proximas || [];
          if (!proximas.length) {
            renderEmptyList(list, "No tienes citas próximas registradas.");
          } else {
            list.innerHTML = proximas
              .map((c) => {
                const chip = formatDateChip(c.fecha);
                return `
                  <div class="list-item">
                    <div class="date-chip" aria-hidden="true">
                      <span class="date-chip-day">${escapeHtml(chip.day)}</span>
                      <span class="date-chip-month">${escapeHtml(chip.month)}</span>
                    </div>
                    <div class="list-item-body">
                      <p class="list-item-title">${escapeHtml(c.nombre_medico)}</p>
                      <p class="list-item-meta">${escapeHtml(c.especialidad)} · ${escapeHtml(formatTime(c.hora))}</p>
                      <p class="list-item-text">${escapeHtml(c.motivo)}</p>
                    </div>
                    ${statusBadgeHtml(c.estado)}
                  </div>`;
              })
              .join("");
          }
        }
      } catch (err) {
        const list = byId("upcoming-appointments-list");
        if (list) renderEmptyList(list, err.message);
      }
    })();
  }

  if (page === "paciente-citas") {
    (async () => {
      const user = await requireSession("paciente");
      if (!user) return;

      const upcomingBox = byId("patient-upcoming-list");
      const historyBox = byId("patient-history-list");
      const feedback = byId("citas-feedback");

      async function loadCitas() {
        try {
          const data = await window.API.get("paciente-citas");
          const citas = data.citas || [];
          const activas = citas.filter((c) => ["programada", "confirmada", "reprogramada", "en_curso"].includes(c.estado));
          const historial = citas.filter((c) => ["completada", "cancelada", "no_asistio"].includes(c.estado));

          if (!activas.length) {
            renderEmptyList(upcomingBox, "No tienes citas próximas. Puedes agendar una desde 'Nueva cita'.");
          } else {
            upcomingBox.innerHTML = activas
              .map((c) => {
                const puedeModificar = Number(c.permite_reprogramar_cancelar) === 1;
                const actionsHtml =
                  c.estado === "en_curso"
                    ? ""
                    : `<div class="list-item-actions">
                        <button type="button" class="btn-secondary btn-sm" data-action="reprogramar" data-id="${c.id_cita}" data-medico="${c.id_medico}" ${puedeModificar ? "" : 'title="Requiere 24 h de anticipación"'}>Reprogramar</button>
                        <button type="button" class="btn-secondary btn-sm btn-danger-outline" data-action="cancelar" data-id="${c.id_cita}" ${puedeModificar ? "" : 'title="Requiere 24 h de anticipación"'}>Cancelar</button>
                      </div>`;
                return `
                  <div class="list-item">
                    <div class="list-item-body">
                      <div class="notification-head">
                        <span class="list-item-title">${escapeHtml(c.nombre_medico)}</span>
                        ${statusBadgeHtml(c.estado)}
                      </div>
                      <p class="list-item-meta">${escapeHtml(c.especialidad)}</p>
                      <p class="list-item-text">${escapeHtml(c.motivo)}</p>
                      <p class="item-date">${escapeHtml(c.fecha)} — ${escapeHtml(formatTime(c.hora))}</p>
                    </div>
                    ${actionsHtml}
                  </div>`;
              })
              .join("");
          }

          if (!historial.length) {
            renderEmptyList(historyBox, "Todavía no tienes citas en tu historial.");
          } else {
            historyBox.innerHTML = historial
              .map((c) => {
                const notasHtml = c.notas_medico
                  ? `<p class="list-item-meta"><em>"${escapeHtml(c.notas_medico)}"</em></p>`
                  : "";
                return `
                  <div class="list-item">
                    <div class="list-item-body">
                      <div class="notification-head">
                        <span class="list-item-title">${escapeHtml(c.nombre_medico)}</span>
                        ${statusBadgeHtml(c.estado)}
                      </div>
                      <p class="list-item-meta">${escapeHtml(c.especialidad)}</p>
                      <p class="list-item-text">${escapeHtml(c.motivo)}</p>
                      ${notasHtml}
                      <p class="item-date">${escapeHtml(c.fecha)} — ${escapeHtml(formatTime(c.hora))}</p>
                    </div>
                  </div>`;
              })
              .join("");
          }
        } catch (err) {
          showAlert(feedback, err.message, false);
        }
      }

      const rescheduleModal = setupRescheduleDialog(async () => {
        showAlert(feedback, "Cita reprogramada correctamente.", true);
        await loadCitas();
      });

      upcomingBox.addEventListener("click", async (event) => {
        const btn = event.target.closest("button[data-action]");
        if (!btn) return;
        hideAlert(feedback);

        const action = btn.dataset.action;
        const citaId = Number(btn.dataset.id);

        if (action === "reprogramar" && rescheduleModal) {
          rescheduleModal.open(citaId, Number(btn.dataset.medico));
          return;
        }

        if (action === "cancelar") {
          if (!confirm("¿Estás seguro de que deseas cancelar esta cita?")) return;
          btn.disabled = true;
          try {
            const res = await window.API.post("cita-cancelar", { id_cita: citaId });
            showAlert(feedback, res.message, true);
            await loadCitas();
          } catch (err) {
            showAlert(feedback, err.message, false);
            btn.disabled = false;
          }
        }
      });

      await loadCitas();
    })();
  }

  if (page === "paciente-agendar") {
    (async () => {
      const user = await requireSession("paciente");
      if (!user) return;

      const bookForm = byId("book-form");
      const doctorSelect = byId("doctor");
      const doctorInfoBox = byId("doctor-info");
      const docSpecialty = byId("doc-specialty");
      const docSchedule = byId("doc-schedule");
      const dateInput = byId("date");
      const timeSelect = byId("time");
      const reasonInput = byId("reason");
      const feedback = byId("book-message");

      const tomorrow = new Date(Date.now() + 86400000).toISOString().split("T")[0];
      if (dateInput) dateInput.setAttribute("min", tomorrow);

      let medicosMap = new Map();

      try {
        const res = await window.API.get("medicos");
        const medicos = res.medicos || [];
        medicosMap = new Map(medicos.map((m) => [String(m.id_medico), m]));
        doctorSelect.innerHTML =
          '<option value="">Seleccionar médico...</option>' +
          medicos
            .map((m) => `<option value="${m.id_medico}">${escapeHtml(m.nombre_medico)} — ${escapeHtml(m.especialidad)}</option>`)
            .join("");
      } catch (err) {
        showAlert(feedback, err.message, false);
      }

      async function loadAvailableSlots() {
        const idMedico = doctorSelect.value;
        const fecha = dateInput.value;
        if (!idMedico || !fecha) {
          timeSelect.innerHTML = '<option value="">Selecciona médico y fecha</option>';
          return;
        }
        timeSelect.innerHTML = '<option value="">Cargando horarios...</option>';
        timeSelect.disabled = true;
        try {
          const res = await window.API.get("horarios-disponibles", { id_medico: idMedico, fecha });
          const slots = res.horarios || [];
          if (!slots.length) {
            timeSelect.innerHTML = '<option value="">Sin horarios disponibles ese día</option>';
          } else {
            timeSelect.innerHTML =
              '<option value="">Seleccionar hora...</option>' +
              slots.map((h) => `<option value="${escapeHtml(h)}">${escapeHtml(h)}</option>`).join("");
          }
        } catch (err) {
          timeSelect.innerHTML = '<option value="">Error al cargar horarios</option>';
          showAlert(feedback, err.message, false);
        } finally {
          timeSelect.disabled = false;
        }
      }

      doctorSelect.addEventListener("change", () => {
        const med = medicosMap.get(doctorSelect.value);
        if (med) {
          docSpecialty.textContent = `${med.especialidad} · ${med.consultorio} (${med.duracion_consulta_min} min)`;
          docSchedule.textContent = `Horario: ${med.horarios || "No configurado"}`;
          doctorInfoBox.style.display = "block";
        } else {
          doctorInfoBox.style.display = "none";
        }
        loadAvailableSlots();
      });

      dateInput.addEventListener("change", loadAvailableSlots);

      bookForm.addEventListener("submit", async (event) => {
        event.preventDefault();
        hideAlert(feedback);
        const submitBtn = bookForm.querySelector('button[type="submit"]');
        if (submitBtn) submitBtn.disabled = true;

        try {
          const res = await window.API.post("cita-crear", {
            id_medico: Number(doctorSelect.value),
            fecha: dateInput.value,
            hora: timeSelect.value,
            motivo: reasonInput.value.trim(),
          });
          showAlert(feedback, `${res.message} Redirigiendo a tus citas...`, true);
          bookForm.style.opacity = "0.6";
          setTimeout(() => {
            window.location.href = "mis_citas.html";
          }, 1200);
        } catch (err) {
          showAlert(feedback, err.message, false);
          if (submitBtn) submitBtn.disabled = false;
        }
      });
    })();
  }

  if (page === "paciente-notificaciones") {
    (async () => {
      const user = await requireSession("paciente");
      if (!user) return;

      const list = byId("notifications-list");
      const markAllRead = byId("mark-all-read");
      const prefForm = byId("notif-prefs-form");
      const prefAlert = byId("notif-prefs-alert");

      if (markAllRead) {
        markAllRead.addEventListener("click", () => {
          document.querySelectorAll(".list-item.is-unread").forEach((item) => item.classList.remove("is-unread"));
        });
      }

      try {
        const data = await window.API.get("paciente-notificaciones");
        const items = [];

        (data.proximas || []).forEach((c) => {
          items.push({
            unread: true,
            tone: "primary",
            title: "Recordatorio de próxima cita",
            time: `${c.fecha} · ${formatTime(c.hora)}`,
            text: `Tienes una cita de ${c.especialidad} con ${c.nombre_medico} (${STATUS_META[c.estado]?.label || c.estado}). Motivo: ${c.motivo}.`,
          });
        });

        (data.historial || []).forEach((h) => {
          let tone = "primary";
          if (h.estado_nuevo === "confirmada" || h.estado_nuevo === "completada") tone = "success";
          if (h.estado_nuevo === "cancelada" || h.estado_nuevo === "no_asistio") tone = "danger";
          const label = STATUS_META[h.estado_nuevo]?.label || h.estado_nuevo;
          items.push({
            unread: false,
            tone,
            title: `Cita ${label}`,
            time: String(h.cambiado_en || "").slice(0, 16),
            text: `Tu cita de ${h.especialidad} con ${h.nombre_medico} (${h.fecha} ${formatTime(h.hora)}) pasó a estado ${label}.${h.motivo ? " Motivo: " + h.motivo : ""}`,
          });
        });

        if (!items.length) {
          renderEmptyList(list, "No tienes notificaciones ni movimientos recientes.");
        } else {
          const iconSvg = {
            primary: '<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M18 8A6 6 0 0 0 6 8c0 7-3 9-3 9h18s-3-2-3-9"></path><path d="M13.73 21a2 2 0 0 1-3.46 0"></path></svg>',
            success: '<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"></path><polyline points="22 4 12 14.01 9 11.01"></polyline></svg>',
            danger: '<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"></circle><line x1="15" y1="9" x2="9" y2="15"></line><line x1="9" y1="9" x2="15" y2="15"></line></svg>',
          };
          list.innerHTML = items
            .map(
              (item) => `
              <div class="list-item${item.unread ? " is-unread" : ""}">
                <div class="notification-icon notification-icon--${item.tone}" aria-hidden="true">${iconSvg[item.tone]}</div>
                <div class="list-item-body">
                  <div class="notification-head">
                    <span class="notification-title">${escapeHtml(item.title)}</span>
                    <span class="notification-time">${escapeHtml(item.time)}</span>
                  </div>
                  <p class="list-item-text">${escapeHtml(item.text)}</p>
                </div>
              </div>`
            )
            .join("");
        }

        if (prefForm && data.preferencias) {
          byId("pref-email").checked = Number(data.preferencias.notif_email) === 1;
          byId("pref-whatsapp").checked = Number(data.preferencias.notif_whatsapp) === 1;
          byId("pref-24h").checked = Number(data.preferencias.recordatorio_24h) === 1;
          byId("pref-2h").checked = Number(data.preferencias.recordatorio_2h) === 1;
        }
      } catch (err) {
        renderEmptyList(list, err.message);
      }

      if (prefForm) {
        prefForm.addEventListener("submit", async (event) => {
          event.preventDefault();
          hideAlert(prefAlert);
          const btn = prefForm.querySelector('button[type="submit"]');
          if (btn) btn.disabled = true;
          try {
            const res = await window.API.post("paciente-notificaciones-preferencias", {
              notif_email: byId("pref-email").checked ? 1 : 0,
              notif_whatsapp: byId("pref-whatsapp").checked ? 1 : 0,
              recordatorio_24h: byId("pref-24h").checked ? 1 : 0,
              recordatorio_2h: byId("pref-2h").checked ? 1 : 0,
            });
            showAlert(prefAlert, res.message, true);
          } catch (err) {
            showAlert(prefAlert, err.message, false);
          } finally {
            if (btn) btn.disabled = false;
          }
        });
      }
    })();
  }

  if (page === "paciente-perfil") {
    (async () => {
      const user = await requireSession("paciente");
      if (!user) return;

      const form = byId("patient-profile-form");
      const alertBox = byId("profile-alert");

      try {
        const res = await window.API.get("paciente-perfil");
        const p = res.perfil;
        if (byId("dni")) byId("dni").value = p.dni || "";
        if (byId("nacimiento")) byId("nacimiento").value = p.fecha_nacimiento || "";
        if (byId("nombre")) byId("nombre").value = p.nombre || "";
        if (byId("email")) byId("email").value = p.email || "";
        if (byId("telefono")) byId("telefono").value = p.telefono || "";
        if (byId("genero")) byId("genero").value = p.genero || "";
        if (byId("tipo_sangre")) byId("tipo_sangre").value = p.tipo_sangre || "";
      } catch (err) {
        showAlert(alertBox, err.message, false);
      }

      if (form) {
        form.addEventListener("submit", async (event) => {
          event.preventDefault();
          hideAlert(alertBox);
          const btn = form.querySelector('button[type="submit"]');
          if (btn) btn.disabled = true;
          try {
            const res = await window.API.post("paciente-perfil-actualizar", {
              nombre: byId("nombre").value.trim(),
              email: byId("email").value.trim(),
              telefono: byId("telefono").value.trim(),
              fecha_nacimiento: byId("nacimiento") ? byId("nacimiento").value : null,
              genero: byId("genero") ? byId("genero").value : null,
              tipo_sangre: byId("tipo_sangre") ? byId("tipo_sangre").value : null,
            });
            showAlert(alertBox, res.message, true);
            if (res.perfil) updateSidebarUser({ nombre: res.perfil.nombre });
          } catch (err) {
            showAlert(alertBox, err.message, false);
          } finally {
            if (btn) btn.disabled = false;
          }
        });
      }
    })();
  }

  // ─────────────────────────────────────────────────────────────
  // 3. VISTAS DE MÉDICO
  // ─────────────────────────────────────────────────────────────

  if (page === "medico-dashboard") {
    (async () => {
      const user = await requireSession("medico");
      if (!user) return;
      try {
        const data = await window.API.get("medico-dashboard");
        const perfil = data.perfil || {};
        if (byId("doctor-greeting")) byId("doctor-greeting").textContent = `Hola, ${perfil.nombre || user.nombre}`;
        if (byId("doctor-subtitle")) {
          byId("doctor-subtitle").textContent = `${perfil.especialidad || ""} · ${perfil.consultorio || ""} · ${summarizeHorarios(perfil.horarios)}`;
        }
        if (byId("stat-hoy")) byId("stat-hoy").textContent = data.metricas.citas_hoy;
        if (byId("stat-curso")) byId("stat-curso").textContent = data.metricas.citas_en_curso;
        if (byId("stat-proximas")) byId("stat-proximas").textContent = data.metricas.citas_proximas;
        if (byId("stat-pacientes")) byId("stat-pacientes").textContent = data.metricas.total_pacientes;

        const list = byId("doctor-today-list");
        const citas = data.agenda_hoy || [];
        if (!citas.length) {
          renderEmptyList(list, "No tienes citas programadas para hoy.");
        } else {
          list.innerHTML = citas
            .map(
              (c) => `
              <div class="list-item">
                <span class="item-date">${escapeHtml(formatTime(c.hora))}</span>
                <div class="list-item-body">
                  <p class="list-item-title">${escapeHtml(c.nombre_paciente)}</p>
                  <p class="list-item-meta">${escapeHtml(c.motivo)}</p>
                </div>
                ${statusBadgeHtml(c.estado)}
              </div>`
            )
            .join("");
        }
      } catch (err) {
        const list = byId("doctor-today-list");
        if (list) renderEmptyList(list, err.message);
      }
    })();
  }

  if (page === "medico-agenda" || page === "medico-citas") {
    (async () => {
      const user = await requireSession("medico");
      if (!user) return;

      const list = byId("doctor-citas-list");
      const feedback = byId("doctor-citas-feedback");
      const endpoint = page === "medico-agenda" ? "medico-agenda" : "medico-citas";

      function buildDoctorActions(c) {
        const buttons = [];
        if (["programada", "confirmada", "reprogramada"].includes(c.estado)) {
          buttons.push(`<button type="button" class="btn-primary btn-sm" data-action="iniciar" data-id="${c.id_cita}">Iniciar</button>`);
          buttons.push(`<button type="button" class="btn-secondary btn-sm" data-action="reprogramar" data-id="${c.id_cita}" data-medico="${c.id_medico}">Reprogramar</button>`);
          buttons.push(`<button type="button" class="btn-secondary btn-sm btn-danger-outline" data-action="cancelar" data-id="${c.id_cita}">Cancelar</button>`);
        } else if (c.estado === "en_curso") {
          buttons.push(`<button type="button" class="btn-primary btn-sm" data-action="completar" data-id="${c.id_cita}">Completar</button>`);
        }
        return buttons.length ? `<div class="list-item-actions">${buttons.join("")}</div>` : "";
      }

      async function loadList() {
        try {
          const data = await window.API.get(endpoint);
          const citas = data.citas || [];
          if (!citas.length) {
            renderEmptyList(
              list,
              page === "medico-agenda" ? "No tienes citas programadas para hoy." : "No tienes citas registradas."
            );
            return;
          }

          list.innerHTML = citas
            .map((c) => {
              const notas = c.notas_medico ? `<p class="list-item-meta"><em>Notas: ${escapeHtml(c.notas_medico)}</em></p>` : "";
              if (page === "medico-agenda") {
                return `
                  <div class="list-item">
                    <span class="item-date">${escapeHtml(formatTime(c.hora))}</span>
                    <div class="list-item-body">
                      <div class="notification-head">
                        <span class="list-item-title">${escapeHtml(c.nombre_paciente)}</span>
                        ${statusBadgeHtml(c.estado)}
                      </div>
                      <p class="list-item-text">${escapeHtml(c.motivo)}</p>
                      ${notas}
                    </div>
                    ${buildDoctorActions(c)}
                  </div>`;
              }
              return `
                <div class="list-item">
                  <div class="list-item-body">
                    <div class="notification-head">
                      <span class="list-item-title">${escapeHtml(c.nombre_paciente)}</span>
                      ${statusBadgeHtml(c.estado)}
                    </div>
                    <p class="item-date">${escapeHtml(c.fecha)} · ${escapeHtml(formatTime(c.hora))}</p>
                    <p class="list-item-text">${escapeHtml(c.motivo)}</p>
                    ${notas}
                  </div>
                  ${buildDoctorActions(c)}
                </div>`;
            })
            .join("");
        } catch (err) {
          showAlert(feedback, err.message, false);
        }
      }

      const rescheduleModal = setupRescheduleDialog(async () => {
        showAlert(feedback, "Cita reprogramada correctamente.", true);
        await loadList();
      });

      const completeModal = setupCompleteDialog(async () => {
        showAlert(feedback, "Consulta completada y notas guardadas.", true);
        await loadList();
      });

      list.addEventListener("click", async (event) => {
        const btn = event.target.closest("button[data-action]");
        if (!btn) return;
        hideAlert(feedback);

        const action = btn.dataset.action;
        const citaId = Number(btn.dataset.id);

        if (action === "iniciar") {
          btn.disabled = true;
          try {
            const res = await window.API.post("cita-atender", { id_cita: citaId, estado: "en_curso" });
            showAlert(feedback, res.message, true);
            await loadList();
          } catch (err) {
            showAlert(feedback, err.message, false);
            btn.disabled = false;
          }
          return;
        }

        if (action === "completar" && completeModal) {
          completeModal.open(citaId);
          return;
        }

        if (action === "reprogramar" && rescheduleModal) {
          rescheduleModal.open(citaId, Number(btn.dataset.medico));
          return;
        }

        if (action === "cancelar") {
          if (!confirm("¿Estás seguro de que deseas cancelar esta cita?")) return;
          btn.disabled = true;
          try {
            const res = await window.API.post("cita-cancelar", { id_cita: citaId });
            showAlert(feedback, res.message, true);
            await loadList();
          } catch (err) {
            showAlert(feedback, err.message, false);
            btn.disabled = false;
          }
        }
      });

      await loadList();
    })();
  }

  if (page === "medico-pacientes") {
    (async () => {
      const user = await requireSession("medico");
      if (!user) return;
      const grid = byId("doctor-patients-grid");
      try {
        const data = await window.API.get("medico-pacientes");
        const pacientes = data.pacientes || [];
        if (!pacientes.length) {
          grid.innerHTML = `<div class="card"><div class="list-item"><p class="list-item-meta">Aún no tienes pacientes con citas registradas.</p></div></div>`;
          return;
        }
        grid.innerHTML = pacientes
          .map(
            (p) => `
            <article class="card">
              <div class="card-header profile-card-head">
                <div class="user-avatar" aria-hidden="true">${escapeHtml(getInitials(p.nombre_paciente))}</div>
                <div>
                  <p class="profile-card-name">${escapeHtml(p.nombre_paciente)}</p>
                  <p class="profile-card-meta">DNI ${escapeHtml(p.dni || "-")}</p>
                </div>
              </div>
              <div class="info-grid">
                <div class="info-block">
                  <span class="info-label">Teléfono</span>
                  <span class="info-value">${escapeHtml(p.telefono || "-")}</span>
                </div>
                <div class="info-block">
                  <span class="info-label">Tipo de sangre</span>
                  <span class="info-value">${escapeHtml(p.tipo_sangre || "-")}</span>
                </div>
                <div class="info-block">
                  <span class="info-label">Citas</span>
                  <span class="info-value">${escapeHtml(p.total_citas_con_medico)}</span>
                </div>
                <div class="info-block">
                  <span class="info-label">Última</span>
                  <span class="info-value">${escapeHtml(p.ultima_cita || "-")}</span>
                </div>
              </div>
            </article>`
          )
          .join("");
      } catch (err) {
        grid.innerHTML = `<div class="alert alert--danger">${escapeHtml(err.message)}</div>`;
      }
    })();
  }

  if (page === "medico-perfil") {
    (async () => {
      const user = await requireSession("medico");
      if (!user) return;

      const alertBox = byId("doctor-profile-alert");
      const editForm = byId("doctor-profile-form");
      const scheduleForm = byId("doctor-schedule-form");
      const blockForm = byId("doctor-block-form");
      const exceptionsList = byId("doctor-exceptions-list");

      function renderProfile(p) {
        if (!p) return;
        if (byId("doc-avatar")) byId("doc-avatar").textContent = getInitials(p.nombre);
        if (byId("doc-name")) byId("doc-name").textContent = p.nombre || "";
        if (byId("doc-spec-head")) byId("doc-spec-head").textContent = p.especialidad || "";
        if (byId("doc-email")) byId("doc-email").textContent = p.email || "-";
        if (byId("doc-phone")) byId("doc-phone").textContent = p.telefono || "-";
        if (byId("doc-spec")) byId("doc-spec").textContent = p.especialidad || "-";
        if (byId("doc-room")) byId("doc-room").textContent = `${p.consultorio || "-"} (${p.duracion_consulta_min || 30} min)`;
        if (byId("doc-schedule")) byId("doc-schedule").textContent = summarizeHorarios(p.horarios);

        if (byId("edit-phone")) byId("edit-phone").value = p.telefono || "";
        if (byId("edit-spec")) byId("edit-spec").value = p.id_especialidad || "";
        if (byId("edit-room")) byId("edit-room").value = p.consultorio || "";
        if (byId("edit-duration")) byId("edit-duration").value = p.duracion_consulta_min || 30;

        renderExceptions(p.horarios || []);
      }

      function renderExceptions(horarios) {
        if (!exceptionsList) return;
        const excepciones = horarios.filter((h) => h.tipo === "excepcion");
        if (!excepciones.length) {
          renderEmptyList(exceptionsList, "No tienes fechas bloqueadas registradas.");
          return;
        }
        exceptionsList.innerHTML = excepciones
          .map(
            (ex) => `
            <div class="list-item">
              <div class="list-item-body">
                <p class="list-item-title">${escapeHtml(ex.fecha)} · ${escapeHtml(formatTime(ex.hora_inicio))}–${escapeHtml(formatTime(ex.hora_fin))}</p>
                <p class="list-item-meta">${escapeHtml(ex.motivo || "Bloqueo de agenda")}</p>
              </div>
              <button type="button" class="btn-secondary btn-sm btn-danger-outline" data-delete-exception="${ex.id_horario}">Eliminar</button>
            </div>`
          )
          .join("");
      }

      async function loadProfile() {
        try {
          const data = await window.API.get("medico-perfil");
          const specSelect = byId("edit-spec");
          if (specSelect && Array.isArray(data.especialidades)) {
            specSelect.innerHTML = data.especialidades
              .map((e) => `<option value="${e.id_especialidad}">${escapeHtml(e.nombre)}</option>`)
              .join("");
          }
          renderProfile(data.perfil);
        } catch (err) {
          showAlert(alertBox, err.message, false);
        }
      }

      if (editForm) {
        editForm.addEventListener("submit", async (event) => {
          event.preventDefault();
          hideAlert(alertBox);
          try {
            const res = await window.API.post("medico-perfil-actualizar", {
              telefono: byId("edit-phone").value.trim(),
              id_especialidad: Number(byId("edit-spec").value),
              consultorio: byId("edit-room").value.trim(),
              duracion_consulta_min: Number(byId("edit-duration").value),
            });
            showAlert(alertBox, res.message, true);
            renderProfile(res.perfil);
          } catch (err) {
            showAlert(alertBox, err.message, false);
          }
        });
      }

      if (scheduleForm) {
        scheduleForm.addEventListener("submit", async (event) => {
          event.preventDefault();
          hideAlert(alertBox);
          try {
            const res = await window.API.post("medico-horario-guardar", {
              dia_semana: Number(byId("sched-day").value),
              hora_inicio: byId("sched-start").value,
              hora_fin: byId("sched-end").value,
            });
            showAlert(alertBox, res.message, true);
            await loadProfile();
          } catch (err) {
            showAlert(alertBox, err.message, false);
          }
        });
      }

      if (blockForm) {
        const blockDate = byId("block-date");
        if (blockDate) blockDate.setAttribute("min", new Date().toISOString().split("T")[0]);
        blockForm.addEventListener("submit", async (event) => {
          event.preventDefault();
          hideAlert(alertBox);
          try {
            const res = await window.API.post("medico-bloquear-fecha", {
              fecha: byId("block-date").value,
              hora_inicio: byId("block-start").value,
              hora_fin: byId("block-end").value,
              motivo: byId("block-reason").value.trim(),
            });
            showAlert(alertBox, res.message, true);
            blockForm.reset();
            await loadProfile();
          } catch (err) {
            showAlert(alertBox, err.message, false);
          }
        });
      }

      if (exceptionsList) {
        exceptionsList.addEventListener("click", async (event) => {
          const btn = event.target.closest("button[data-delete-exception]");
          if (!btn) return;
          hideAlert(alertBox);
          try {
            const res = await window.API.post("medico-eliminar-excepcion", {
              id_horario: Number(btn.dataset.deleteException),
            });
            showAlert(alertBox, res.message, true);
            await loadProfile();
          } catch (err) {
            showAlert(alertBox, err.message, false);
          }
        });
      }

      await loadProfile();
    })();
  }

  // ─────────────────────────────────────────────────────────────
  // 4. VISTAS DE ADMINISTRADOR
  // ─────────────────────────────────────────────────────────────

  if (page === "admin-dashboard") {
    (async () => {
      const user = await requireSession("admin");
      if (!user) return;
      try {
        const data = await window.API.get("admin-dashboard");
        if (byId("stat-hoy")) byId("stat-hoy").textContent = data.metricas.citas_hoy;
        if (byId("stat-pendientes")) byId("stat-pendientes").textContent = data.metricas.citas_pendientes;
        if (byId("stat-pacientes")) byId("stat-pacientes").textContent = data.metricas.total_pacientes;
        if (byId("stat-canceladas")) byId("stat-canceladas").textContent = data.metricas.citas_canceladas;

        const recientesBox = byId("admin-recent-citas");
        const recientes = data.citas_recientes || [];
        if (!recientes.length) {
          renderEmptyList(recientesBox, "No hay citas registradas.");
        } else {
          recientesBox.innerHTML = recientes
            .map(
              (c) => `
              <div class="list-item">
                <div class="list-item-body">
                  <p class="list-item-title">${escapeHtml(c.nombre_paciente)}</p>
                  <p class="list-item-meta">${escapeHtml(c.nombre_medico)} · ${escapeHtml(c.fecha)} ${escapeHtml(formatTime(c.hora))}</p>
                </div>
                ${statusBadgeHtml(c.estado)}
              </div>`
            )
            .join("");
        }

        const medicosBox = byId("admin-active-doctors");
        const medicos = data.medicos_activos || [];
        if (!medicos.length) {
          renderEmptyList(medicosBox, "No hay médicos activos.");
        } else {
          medicosBox.innerHTML = medicos
            .map(
              (m) => `
              <div class="list-item">
                <div class="list-item-body">
                  <p class="list-item-title">${escapeHtml(m.nombre_medico)}</p>
                  <p class="list-item-meta">${escapeHtml(m.especialidad)}</p>
                </div>
                <span class="item-date">${escapeHtml(m.citas_hoy)} hoy</span>
              </div>`
            )
            .join("");
        }
      } catch (err) {
        const recientesBox = byId("admin-recent-citas");
        if (recientesBox) renderEmptyList(recientesBox, err.message);
      }
    })();
  }

  if (page === "admin-citas") {
    (async () => {
      const user = await requireSession("admin");
      if (!user) return;

      const tbody = byId("admin-citas-tbody");
      const statusFilter = byId("filter-status");
      const filtersForm = byId("appointment-filters");
      const feedback = byId("admin-citas-feedback");

      const ALL_STATUSES = [
        "programada",
        "confirmada",
        "en_curso",
        "reprogramada",
        "completada",
        "cancelada",
        "no_asistio",
      ];

      async function loadCitas() {
        const estado = statusFilter ? statusFilter.value : "";
        try {
          const data = await window.API.get("admin-citas", { estado });
          const citas = data.citas || [];
          if (!citas.length) {
            tbody.innerHTML = '<tr><td colspan="7" class="appointment-reason">No hay citas para el filtro seleccionado.</td></tr>';
            return;
          }

          tbody.innerHTML = citas
            .map((c) => {
              const idLabel = `C${String(c.id_cita).padStart(3, "0")}`;
              const isTerminal = ["completada", "cancelada", "no_asistio"].includes(c.estado);
              const optionsHtml = ALL_STATUSES.map((st) => {
                const label = STATUS_META[st]?.label || st;
                return `<option value="${st}"${c.estado === st ? " selected" : ""}>${escapeHtml(label)}</option>`;
              }).join("");

              return `
                <tr class="appointment-row" data-id="${c.id_cita}" data-estado="${escapeHtml(c.estado)}">
                  <td class="appointment-id">${escapeHtml(idLabel)}</td>
                  <td class="appointment-patient">${escapeHtml(c.nombre_paciente)}</td>
                  <td class="appointment-doctor">${escapeHtml(c.nombre_medico)}<span>${escapeHtml(c.especialidad)}</span></td>
                  <td class="appointment-date">${escapeHtml(c.fecha)}<br>${escapeHtml(formatTime(c.hora))}</td>
                  <td class="appointment-reason" title="${escapeHtml(c.motivo)}">${escapeHtml(c.motivo)}</td>
                  <td>${statusBadgeHtml(c.estado, "data-status-badge")}</td>
                  <td>
                    <label class="sr-only" for="status-${c.id_cita}">Cambiar estado de la cita ${escapeHtml(idLabel)}</label>
                    <select id="status-${c.id_cita}" class="appointment-status-select" data-status-select data-prev="${escapeHtml(c.estado)}"${isTerminal ? " disabled" : ""}>
                      ${optionsHtml}
                    </select>
                  </td>
                </tr>`;
            })
            .join("");
        } catch (err) {
          showAlert(feedback, err.message, false);
        }
      }

      if (filtersForm) {
        filtersForm.addEventListener("submit", (e) => {
          e.preventDefault();
          loadCitas();
        });
      }
      if (statusFilter) {
        statusFilter.addEventListener("change", loadCitas);
      }

      const remindersBtn = byId("btn-send-reminders");
      if (remindersBtn) {
        remindersBtn.addEventListener("click", async () => {
          hideAlert(feedback);
          const originalText = remindersBtn.textContent;
          remindersBtn.disabled = true;
          remindersBtn.textContent = "Enviando...";
          try {
            const res = await window.API.post("admin-enviar-recordatorios", {});
            const isOk = !(res.errores && res.errores.length > 0);
            showAlert(feedback, res.message, isOk);
          } catch (err) {
            showAlert(feedback, err.message, false);
          } finally {
            remindersBtn.disabled = false;
            remindersBtn.textContent = originalText;
          }
        });
      }

      tbody.addEventListener("change", async (event) => {
        const select = event.target.closest("[data-status-select]");
        if (!select) return;
        hideAlert(feedback);

        const row = select.closest(".appointment-row");
        const citaId = Number(row.dataset.id);
        const prevEstado = select.dataset.prev;
        const nuevoEstado = select.value;

        select.disabled = true;
        try {
          const res = await window.API.post("admin-cita-estado", {
            id_cita: citaId,
            estado: nuevoEstado,
          });
          showAlert(feedback, res.message, true);
          await loadCitas();
        } catch (err) {
          select.value = prevEstado;
          select.disabled = false;
          showAlert(feedback, err.message, false);
        }
      });

      await loadCitas();
    })();
  }

  if (page === "admin-pacientes") {
    (async () => {
      const user = await requireSession("admin");
      if (!user) return;

      const tbody = byId("admin-patients-tbody");
      const feedback = byId("admin-patients-feedback");

      async function loadPacientes() {
        try {
          const data = await window.API.get("admin-pacientes");
          const pacientes = data.pacientes || [];
          if (!pacientes.length) {
            tbody.innerHTML = '<tr><td colspan="7" class="patient-data">No hay pacientes registrados.</td></tr>';
            return;
          }

          tbody.innerHTML = pacientes
            .map((p) => {
              const active = Number(p.activo) === 1;
              const tags = [];
              if (Number(p.notif_email) === 1) tags.push('<span class="notification-tag notification-email">Email</span>');
              if (Number(p.notif_whatsapp) === 1) tags.push('<span class="notification-tag notification-whatsapp">WA</span>');
              const tagsHtml = tags.length ? tags.join("") : '<span class="patient-data">-</span>';

              return `
                <tr class="patient-row" data-estado="${active ? "activo" : "inactivo"}">
                  <td>
                    <div class="patient-cell">
                      <span class="patient-avatar" aria-hidden="true">${escapeHtml(getInitials(p.nombre))}</span>
                      <div class="patient-info">
                        <span class="patient-name">${escapeHtml(p.nombre)}</span>
                        <span class="patient-email">${escapeHtml(p.email)}</span>
                      </div>
                    </div>
                  </td>
                  <td class="patient-data">${escapeHtml(p.dni || "-")}</td>
                  <td class="patient-data">${escapeHtml(p.telefono || "-")}</td>
                  <td class="patient-data">${escapeHtml(p.tipo_sangre || "-")}</td>
                  <td>${tagsHtml}</td>
                  <td><span class="patient-status">${active ? "Activo" : "Inactivo"}</span></td>
                  <td>
                    <button class="patient-toggle${active ? "" : " is-inactive"}" type="button" data-user-id="${p.id_usuario}" data-next="${active ? 0 : 1}">
                      ${active ? "Desactivar" : "Activar"}
                    </button>
                  </td>
                </tr>`;
            })
            .join("");
        } catch (err) {
          showAlert(feedback, err.message, false);
        }
      }

      tbody.addEventListener("click", async (event) => {
        const btn = event.target.closest(".patient-toggle");
        if (!btn) return;
        hideAlert(feedback);
        btn.disabled = true;
        try {
          const res = await window.API.post("admin-usuario-estado", {
            id_usuario: Number(btn.dataset.userId),
            activo: Number(btn.dataset.next),
          });
          showAlert(feedback, res.message, true);
          await loadPacientes();
        } catch (err) {
          showAlert(feedback, err.message, false);
          btn.disabled = false;
        }
      });

      await loadPacientes();
    })();
  }

  if (page === "admin-medicos") {
    (async () => {
      const user = await requireSession("admin");
      if (!user) return;

      const tbody = byId("admin-doctors-tbody");
      const feedback = byId("admin-doctors-feedback");
      const dialog = byId("doctor-dialog");
      const form = byId("doctor-form");
      const dialogAlert = byId("doctor-dialog-alert");
      const specSelect = byId("doctor-specialty-input");
      const openBtn = byId("open-doctor-form");
      const closeBtn = byId("close-doctor-form");
      const cancelBtn = byId("cancel-doctor-form");

      if (openBtn && dialog) {
        openBtn.addEventListener("click", () => {
          hideAlert(dialogAlert);
          dialog.showModal();
        });
      }
      if (closeBtn && dialog) closeBtn.addEventListener("click", () => dialog.close());
      if (cancelBtn && dialog) cancelBtn.addEventListener("click", () => dialog.close());

      async function loadMedicos() {
        try {
          const data = await window.API.get("admin-medicos");
          if (specSelect && Array.isArray(data.especialidades)) {
            specSelect.innerHTML =
              '<option value="">Seleccionar...</option>' +
              data.especialidades
                .map((e) => `<option value="${e.id_especialidad}">${escapeHtml(e.nombre)}</option>`)
                .join("");
          }

          const medicos = data.medicos || [];
          if (!medicos.length) {
            tbody.innerHTML = '<tr><td colspan="7" class="doctor-data">No hay médicos registrados.</td></tr>';
            return;
          }

          tbody.innerHTML = medicos
            .map((m) => {
              const active = Number(m.activo) === 1;
              return `
                <tr class="doctor-row" data-estado="${active ? "activo" : "inactivo"}">
                  <td>
                    <div class="doctor-cell">
                      <span class="doctor-avatar" aria-hidden="true">${escapeHtml(getInitials(m.nombre_medico))}</span>
                      <div class="doctor-info">
                        <span class="doctor-name">${escapeHtml(m.nombre_medico)}</span>
                        <span class="doctor-email">${escapeHtml(m.email)}</span>
                      </div>
                    </div>
                  </td>
                  <td class="doctor-data">${escapeHtml(m.especialidad)}</td>
                  <td class="doctor-data">${escapeHtml(m.telefono || "-")}</td>
                  <td class="doctor-data">${escapeHtml(m.horarios || "Sin horario")}</td>
                  <td class="doctor-count">${escapeHtml(m.total_citas)}</td>
                  <td><span class="doctor-status">${active ? "Activo" : "Inactivo"}</span></td>
                  <td>
                    <button class="doctor-toggle${active ? "" : " is-inactive"}" type="button" data-user-id="${m.id_usuario}" data-next="${active ? 0 : 1}">
                      ${active ? "Desactivar" : "Activar"}
                    </button>
                  </td>
                </tr>`;
            })
            .join("");
        } catch (err) {
          showAlert(feedback, err.message, false);
        }
      }

      tbody.addEventListener("click", async (event) => {
        const btn = event.target.closest(".doctor-toggle");
        if (!btn) return;
        hideAlert(feedback);
        btn.disabled = true;
        try {
          const res = await window.API.post("admin-usuario-estado", {
            id_usuario: Number(btn.dataset.userId),
            activo: Number(btn.dataset.next),
          });
          showAlert(feedback, res.message, true);
          await loadMedicos();
        } catch (err) {
          showAlert(feedback, err.message, false);
          btn.disabled = false;
        }
      });

      if (form) {
        form.addEventListener("submit", async (event) => {
          event.preventDefault();
          hideAlert(dialogAlert);
          const submitBtn = form.querySelector('button[type="submit"]');
          if (submitBtn) submitBtn.disabled = true;

          const fd = new FormData(form);
          try {
            const res = await window.API.post("admin-medico-crear", {
              nombre: String(fd.get("nombre") || "").trim(),
              email: String(fd.get("correo") || "").trim(),
              dni: String(fd.get("dni") || "").trim(),
              telefono: String(fd.get("telefono") || "").trim(),
              id_especialidad: Number(fd.get("id_especialidad") || 0),
              consultorio: String(fd.get("consultorio") || "").trim(),
              duracion_consulta_min: Number(fd.get("duracion_consulta_min") || 30),
              password: String(fd.get("password") || "password").trim(),
              hora_inicio: String(fd.get("hora_inicio") || "08:00"),
              hora_fin: String(fd.get("hora_fin") || "16:00"),
              dias: [2, 3, 4, 5, 6],
            });
            form.reset();
            dialog.close();
            showAlert(feedback, res.message, true);
            await loadMedicos();
          } catch (err) {
            showAlert(dialogAlert, err.message, false);
          } finally {
            if (submitBtn) submitBtn.disabled = false;
          }
        });
      }

      await loadMedicos();
    })();
  }

  if (page === "admin-reportes") {
    (async () => {
      const user = await requireSession("admin");
      if (!user) return;

      const statusList = byId("report-status-bars");
      const specList = byId("report-specialty-bars");
      const doctorsTbody = byId("report-doctors-tbody");
      const filterForm = byId("report-filter-form");
      const startInput = byId("report-start");
      const endInput = byId("report-end");
      const resetBtn = byId("report-reset");
      const exportBtn = byId("report-export-csv");
      const printBtn = byId("report-print");
      const periodLabel = byId("report-period-label");
      const feedback = byId("report-feedback");

      let lastReportData = null;

      async function loadReportes() {
        hideAlert(feedback);
        const fecha_inicio = startInput ? startInput.value : "";
        const fecha_fin = endInput ? endInput.value : "";

        try {
          const data = await window.API.get("admin-reportes", { fecha_inicio, fecha_fin });
          lastReportData = data;

          if (periodLabel) {
            if (fecha_inicio && fecha_fin) {
              periodLabel.textContent = `Período filtrado: ${fecha_inicio} al ${fecha_fin}`;
            } else if (fecha_inicio) {
              periodLabel.textContent = `Período filtrado: desde ${fecha_inicio}`;
            } else if (fecha_fin) {
              periodLabel.textContent = `Período filtrado: hasta ${fecha_fin}`;
            } else {
              periodLabel.textContent = "Mostrando histórico completo";
            }
          }

          const resumen = data.resumen || {};
          const totalCitas = Number(resumen.total_citas || 0);

          if (byId("metric-total-citas")) byId("metric-total-citas").textContent = totalCitas;
          if (byId("metric-pacientes-activos")) byId("metric-pacientes-activos").textContent = resumen.pacientes_activos ?? 0;
          if (byId("metric-medicos-activos")) byId("metric-medicos-activos").textContent = resumen.medicos_activos ?? 0;
          if (byId("metric-tasa")) byId("metric-tasa").textContent = `${Math.round(Number(resumen.tasa_completacion || 0))}%`;

          const estadoCounts = new Map((data.por_estado || []).map((r) => [r.estado, Number(r.total_citas)]));
          const order = ["programada", "confirmada", "en_curso", "completada", "cancelada", "reprogramada", "no_asistio"];
          if (statusList) {
            statusList.innerHTML = order
              .map((estado) => {
                const count = estadoCounts.get(estado) || 0;
                const pct = totalCitas > 0 ? Math.round((count / totalCitas) * 100) : 0;
                const meta = STATUS_META[estado] || { label: estado, bar: "bar-blue" };
                return `
                  <li class="report-bar-row">
                    <span class="report-bar-label">${escapeHtml(meta.label)}</span>
                    <span class="report-bar-track"><span class="report-bar-fill ${meta.bar}${count === 0 ? " zero" : ""}" style="--bar-value:${pct}%"></span></span>
                    <span class="report-bar-value">${count}</span>
                  </li>`;
              })
              .join("");
          }

          if (specList) {
            const specs = data.por_especialidad || [];
            specList.innerHTML = specs
              .map((s) => {
                const count = Number(s.total_citas || 0);
                const pct = totalCitas > 0 ? Math.round((count / totalCitas) * 100) : 0;
                return `
                  <li class="report-bar-row">
                    <span class="report-bar-label">${escapeHtml(s.especialidad)}</span>
                    <span class="report-bar-track"><span class="report-bar-fill bar-blue${count === 0 ? " zero" : ""}" style="--bar-value:${pct}%"></span></span>
                    <span class="report-bar-value">${count}</span>
                  </li>`;
              })
              .join("");
          }

          if (doctorsTbody) {
            const medicos = data.por_medico || [];
            if (!medicos.length) {
              doctorsTbody.innerHTML = '<tr><td colspan="7" class="doctor-data">No hay datos de médicos para este período.</td></tr>';
            } else {
              doctorsTbody.innerHTML = medicos
                .map((m) => {
                  const pct = Math.round(Number(m.tasa_completacion || 0));
                  const badgeClass = pct >= 50 ? "badge-green" : pct > 0 ? "badge-amber" : "badge-gray";
                  return `
                    <tr>
                      <td class="appointment-patient">${escapeHtml(m.nombre_medico)}</td>
                      <td class="doctor-data">${escapeHtml(m.especialidad)}</td>
                      <td class="doctor-count">${escapeHtml(m.total_citas)}</td>
                      <td class="doctor-count">${escapeHtml(m.completadas)}</td>
                      <td class="doctor-count">${escapeHtml(m.activas)}</td>
                      <td class="doctor-count">${escapeHtml(m.canceladas)}</td>
                      <td><span class="badge ${badgeClass}">${pct}%</span></td>
                    </tr>`;
                })
                .join("");
            }
          }
        } catch (err) {
          showAlert(feedback, err.message, false);
        }
      }

      if (filterForm) {
        filterForm.addEventListener("submit", (event) => {
          event.preventDefault();
          loadReportes();
        });
      }

      if (resetBtn) {
        resetBtn.addEventListener("click", () => {
          if (startInput) startInput.value = "";
          if (endInput) endInput.value = "";
          loadReportes();
        });
      }

      if (printBtn) {
        printBtn.addEventListener("click", () => window.print());
      }

      if (exportBtn) {
        exportBtn.addEventListener("click", () => {
          if (!lastReportData) return;
          const esc = (v) => `"${String(v ?? "").replace(/"/g, '""')}"`;
          const rows = [];
          rows.push(["REPORTE GENERAL - CENTRO SALUD"]);
          rows.push(["Periodo", periodLabel ? periodLabel.textContent : "Historico completo"]);
          rows.push([]);
          rows.push(["RESUMEN GENERAL"]);
          rows.push(["Total citas", lastReportData.resumen.total_citas]);
          rows.push(["Pacientes activos", lastReportData.resumen.pacientes_activos]);
          rows.push(["Medicos activos", lastReportData.resumen.medicos_activos]);
          rows.push(["Tasa completacion (%)", `${lastReportData.resumen.tasa_completacion}%`]);
          rows.push([]);
          rows.push(["CITAS POR ESTADO", "TOTAL"]);
          (lastReportData.por_estado || []).forEach((r) => {
            rows.push([STATUS_META[r.estado]?.label || r.estado, r.total_citas]);
          });
          rows.push([]);
          rows.push(["CITAS POR ESPECIALIDAD", "TOTAL"]);
          (lastReportData.por_especialidad || []).forEach((s) => {
            rows.push([s.especialidad, s.total_citas]);
          });
          rows.push([]);
          rows.push(["RENDIMIENTO POR MEDICO", "Especialidad", "Total citas", "Completadas", "Activas", "Canceladas/No asistio", "Completacion (%)"]);
          (lastReportData.por_medico || []).forEach((m) => {
            rows.push([m.nombre_medico, m.especialidad, m.total_citas, m.completadas, m.activas, m.canceladas, `${m.tasa_completacion}%`]);
          });

          const csv = "\uFEFF" + rows.map((r) => r.map(esc).join(",")).join("\r\n");
          const blob = new Blob([csv], { type: "text/csv;charset=utf-8;" });
          const url = URL.createObjectURL(blob);
          const link = document.createElement("a");
          const stamp = new Date().toISOString().slice(0, 10);
          link.href = url;
          link.download = `reporte_citas_${stamp}.csv`;
          document.body.appendChild(link);
          link.click();
          link.remove();
          URL.revokeObjectURL(url);
        });
      }

      await loadReportes();
    })();
  }
});
