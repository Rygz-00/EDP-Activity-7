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

// Theme Handling and Injection
function initTheme() {
  const savedTheme = localStorage.getItem("theme") || "light";
  document.documentElement.setAttribute("data-theme", savedTheme);
  updateThemeButton();
}

function toggleTheme() {
  const currentTheme = document.documentElement.getAttribute("data-theme") || "light";
  const newTheme = currentTheme === "dark" ? "light" : "dark";
  document.documentElement.setAttribute("data-theme", newTheme);
  localStorage.setItem("theme", newTheme);
  updateThemeButton();
}

function updateThemeButton() {
  const themeToggle = document.getElementById("themeToggleBtn");
  if (!themeToggle) return;
  const currentTheme = document.documentElement.getAttribute("data-theme") || "light";
  themeToggle.innerHTML = currentTheme === "dark" ? "☀️ Light Mode" : "🌙 Dark Mode";
}

// Automatically inject the theme toggle button and run initializer
document.addEventListener("DOMContentLoaded", () => {
  initTheme();

  const nav = document.querySelector(".nav");
  if (nav && !document.getElementById("themeToggleBtn")) {
    const btn = document.createElement("a");
    btn.href = "#";
    btn.id = "themeToggleBtn";
    btn.className = "theme-toggle-link";
    btn.style.cursor = "pointer";
    btn.addEventListener("click", (e) => {
      e.preventDefault();
      toggleTheme();
    });

    const logoutBtn = document.getElementById("logoutBtn");
    if (logoutBtn) {
      nav.insertBefore(btn, logoutBtn);
    } else {
      nav.appendChild(btn);
    }
    updateThemeButton();
  } else if (!nav && !document.getElementById("themeToggleBtn")) {
    // If we're on login page or recover password page, inject floating button at top right
    const floatingBtn = document.createElement("button");
    floatingBtn.id = "themeToggleBtn";
    floatingBtn.type = "button";
    floatingBtn.style.position = "fixed";
    floatingBtn.style.top = "20px";
    floatingBtn.style.right = "20px";
    floatingBtn.style.zIndex = "1000";
    floatingBtn.style.padding = "10px 14px";
    floatingBtn.style.borderRadius = "999px";
    floatingBtn.style.cursor = "pointer";
    floatingBtn.style.border = "1px solid var(--border)";
    floatingBtn.style.background = "var(--surface)";
    floatingBtn.style.color = "var(--text)";
    floatingBtn.style.fontWeight = "600";
    floatingBtn.style.boxShadow = "var(--shadow)";
    floatingBtn.style.display = "flex";
    floatingBtn.style.alignItems = "center";
    floatingBtn.style.justifyContent = "center";
    floatingBtn.addEventListener("click", (e) => {
      e.preventDefault();
      toggleTheme();
    });
    document.body.appendChild(floatingBtn);
    updateThemeButton();
  }
});
