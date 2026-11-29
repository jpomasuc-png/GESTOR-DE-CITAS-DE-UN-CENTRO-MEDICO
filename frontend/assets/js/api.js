(() => {
  const BASE_URL = "../../../backend/routes/api.php";

  async function request(method, action, data = null) {
    let url = `${BASE_URL}?action=${encodeURIComponent(action)}`;
    const options = {
      method,
      credentials: "same-origin",
      headers: {},
    };

    if (method === "GET" && data && typeof data === "object") {
      const params = new URLSearchParams();
      Object.entries(data).forEach(([key, value]) => {
        if (value !== null && value !== undefined && value !== "") {
          params.append(key, String(value));
        }
      });
      const qs = params.toString();
      if (qs) {
        url += `&${qs}`;
      }
    } else if (method === "POST") {
      options.headers["Content-Type"] = "application/json";
      options.body = JSON.stringify(data || {});
    }

    const response = await fetch(url, options);
    let result = {};
    try {
      result = await response.json();
    } catch (_) {
      result = {};
    }

    if (!response.ok) {
      const error = new Error(result.message || "No se pudo completar la solicitud.");
      error.status = response.status;
      error.data = result;
      throw error;
    }

    return result;
  }

  window.API = {
    get: (action, params) => request("GET", action, params),
    post: (action, payload) => request("POST", action, payload),
  };
})();
