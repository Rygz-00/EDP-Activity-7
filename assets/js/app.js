const API_BASE = "./api";

async function apiRequest(endpoint, options = {}) {
  const response = await fetch(`${API_BASE}/${endpoint}`, {
    credentials: "same-origin",
    headers: {
      "Content-Type": "application/json",
      ...(options.headers || {})
    },
    ...options
  });

  const data = await response.json().catch(() => ({
    success: false,
    message: "Invalid server response."
  }));

  if (!response.ok) {
    throw new Error(data.message || "Request failed.");
  }

  return data;
}

function showMessage(elementId, type, text) {
  const el = document.getElementById(elementId);
  if (!el) {
    return;
  }

  el.className = `message show ${type}`;
  el.textContent = text;
}

function clearMessage(elementId) {
  const el = document.getElementById(elementId);
  if (!el) {
    return;
  }

  el.className = "message";
  el.textContent = "";
}

async function requireAuth() {
  try {
    const result = await apiRequest("session.php", { method: "GET" });
    if (!result.success || !result.loggedIn) {
      window.location.href = "./index.html";
      return null;
    }

    const userName = document.querySelectorAll("[data-user]");
    userName.forEach((node) => {
      node.textContent = result.user.full_name;
    });

    return result.user;
  } catch (error) {
    window.location.href = "./index.html";
    return null;
  }
}

async function logout() {
  await apiRequest("logout.php", { method: "POST" });
  window.location.href = "./index.html";
}
