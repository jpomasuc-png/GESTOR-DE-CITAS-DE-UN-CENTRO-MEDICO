(() => {
  const apiUrl = "../../../backend/routes/api.php";
  const message = document.querySelector("#recovery-message");
  const requestForm = document.querySelector("#password-reset-request-form");
  const confirmForm = document.querySelector("#password-reset-confirm-form");

  function showMessage(text, success, resetUrl = "") {
    message.textContent = text;
    if (resetUrl) {
      message.appendChild(document.createElement("br"));
      const link = document.createElement("a");
      link.href = resetUrl;
      link.textContent = "Abrir enlace para restablecer contraseña";
      link.style.fontWeight = "600";
      link.style.textDecoration = "underline";
      message.appendChild(link);
    }
    message.className = `alert ${success ? "alert--success" : "alert--danger"}`;
    message.hidden = false;
  }

  async function submit(action, payload) {
    const response = await fetch(`${apiUrl}?action=${action}`, {
      method: "POST",
      headers: { "Content-Type": "application/json" },
      body: JSON.stringify(payload),
    });
    const result = await response.json();
    if (!response.ok) {
      throw new Error(result.message || "No se pudo completar la solicitud.");
    }
    return result;
  }

  if (requestForm) {
    requestForm.addEventListener("submit", async (event) => {
      event.preventDefault();
      const button = requestForm.querySelector('button[type="submit"]');
      button.disabled = true;

      try {
        const result = await submit("password-reset-request", {
          email: requestForm.elements.email.value,
        });
        showMessage(result.message, true, result.reset_url || "");
      } catch (error) {
        showMessage(error.message || "No se pudo procesar la solicitud. Inténtalo más tarde.", false);
      } finally {
        button.disabled = false;
      }
    });
  }

  if (confirmForm) {
    const token = new URLSearchParams(window.location.search).get("token") || "";
    if (token) {
      window.history.replaceState(null, "", window.location.pathname);
    } else {
      confirmForm.hidden = true;
      showMessage("El enlace de recuperación no es válido o ya venció.", false);
    }

    confirmForm.addEventListener("submit", async (event) => {
      event.preventDefault();
      const password = confirmForm.elements.password.value;
      const confirmation = confirmForm.elements["password-confirm"].value;
      if (password !== confirmation) {
        showMessage("Las contraseñas no coinciden.", false);
        return;
      }

      const button = confirmForm.querySelector('button[type="submit"]');
      button.disabled = true;
      try {
        const result = await submit("password-reset-confirm", { token, password });
        confirmForm.hidden = true;
        showMessage(result.message, true);
      } catch (error) {
        showMessage(error.message || "No se pudo restablecer la contraseña. Inténtalo más tarde.", false);
      } finally {
        button.disabled = false;
      }
    });
  }
})();
