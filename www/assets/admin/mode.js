/**
 * Pengelola Mode Tema (ppbm-light / ppbm-dark)
 * Menyimpan preferensi pengguna di localStorage tanpa FOUC.
 */
const THEME_KEY = "ppbm-theme";
const LIGHT_THEME = "ppbm-light";
const DARK_THEME = "ppbm-dark";

function getPreferredTheme() {
  try {
    const stored = window.localStorage.getItem(THEME_KEY);
    if (stored === LIGHT_THEME || stored === DARK_THEME) {
      return stored;
    }
  } catch {
    // Abaikan jika localStorage diblokir
  }
  return window.matchMedia &&
    window.matchMedia("(prefers-color-scheme: dark)").matches
    ? DARK_THEME
    : LIGHT_THEME;
}

function applyTheme(theme) {
  const safeTheme = theme === DARK_THEME ? DARK_THEME : LIGHT_THEME;
  document.documentElement.setAttribute("data-theme", safeTheme);
  document.querySelectorAll("[data-theme-toggle]").forEach((el) => {
    if (el instanceof HTMLInputElement && el.type === "checkbox") {
      el.checked = safeTheme === DARK_THEME;
    }
    el.setAttribute("aria-pressed", String(safeTheme === DARK_THEME));
    el.setAttribute(
      "title",
      safeTheme === DARK_THEME
        ? "Beralih ke mode terang"
        : "Beralih ke mode gelap",
    );
  });
  document.querySelectorAll("[data-theme-label]").forEach((el) => {
    el.textContent = safeTheme === DARK_THEME ? "Gelap" : "Terang";
  });
}

function toggleTheme() {
  const current =
    document.documentElement.getAttribute("data-theme") || getPreferredTheme();
  const next = current === DARK_THEME ? LIGHT_THEME : DARK_THEME;
  try {
    window.localStorage.setItem(THEME_KEY, next);
  } catch {
    // Abaikan jika localStorage diblokir
  }
  applyTheme(next);
}

function initTheme() {
  applyTheme(getPreferredTheme());
  document.querySelectorAll("[data-theme-toggle]").forEach((btn) => {
    btn.addEventListener("click", (e) => {
      if (btn instanceof HTMLInputElement && btn.type === "checkbox") {
        const next = btn.checked ? DARK_THEME : LIGHT_THEME;
        try {
          window.localStorage.setItem(THEME_KEY, next);
        } catch {
          // Abaikan
        }
        applyTheme(next);
        return;
      }
      e.preventDefault();
      toggleTheme();
    });
  });

  window.addEventListener("storage", (e) => {
    if (
      e.key === THEME_KEY &&
      (e.newValue === LIGHT_THEME || e.newValue === DARK_THEME)
    ) {
      applyTheme(e.newValue);
    }
  });
}

document.addEventListener("DOMContentLoaded", () => {
  initTheme();
});
