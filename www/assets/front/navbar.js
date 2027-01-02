// --- Theme Switcher ---
const applyTheme = (theme) => {
  document.documentElement.setAttribute("data-theme", theme);
  localStorage.setItem("ppbm-theme", theme);

  const lightIcon = document.getElementById("theme-icon-light");
  const darkIcon = document.getElementById("theme-icon-dark");
  if (lightIcon && darkIcon) {
    lightIcon.classList.toggle("hidden", theme === "ppbm-dark");
    darkIcon.classList.toggle("hidden", theme !== "ppbm-dark");
  }

  document.querySelectorAll("[data-theme-choice]").forEach((btn) => {
    const isActive = btn.dataset.themeChoice === theme;
    const style = btn.dataset.themeStyle;

    if (style === "dropdown") {
      const check = btn.querySelector("[data-theme-check]");
      if (check) check.classList.toggle("hidden", !isActive);
      btn.classList.toggle("bg-base-200", isActive);
      btn.classList.toggle("font-semibold", isActive);
    } else if (style === "segmented") {
      btn.classList.toggle("btn-primary", isActive);
      btn.classList.toggle("btn-ghost", !isActive);
      btn.classList.toggle("border", !isActive);
      btn.classList.toggle("border-base-300", !isActive);
    }
  });
};

const currentTheme =
  document.documentElement.getAttribute("data-theme") || "ppbm-light";
applyTheme(currentTheme);

document.querySelectorAll("[data-theme-choice]").forEach((btn) => {
  btn.addEventListener("click", () => {
    applyTheme(btn.dataset.themeChoice);
  });
});

// --- Notifications Mark as Read ---
const bellIndicator = document.getElementById("notif-bell-indicator");
const unreadBadge = document.getElementById("notif-unread-badge");
const markAllBtn = document.getElementById("btn-mark-all-read");

const updateNotificationUI = () => {
  const unreadCount = document.querySelectorAll(
    '[data-notification-item][data-read="false"]',
  ).length;

  if (bellIndicator) {
    bellIndicator.textContent = String(unreadCount);
    bellIndicator.classList.toggle("hidden", unreadCount === 0);
  }

  if (unreadBadge) {
    if (unreadCount > 0) {
      unreadBadge.textContent = `${unreadCount} belum dibaca`;
      unreadBadge.classList.add("badge-soft", "badge-primary");
      unreadBadge.classList.remove("badge-ghost");
    } else {
      unreadBadge.textContent = "Semua dibaca";
      unreadBadge.classList.remove("badge-soft", "badge-primary");
      unreadBadge.classList.add("badge-ghost");
    }
  }

  if (markAllBtn) {
    markAllBtn.disabled = unreadCount === 0;
    markAllBtn.classList.toggle("btn-disabled", unreadCount === 0);
  }
};

const markItemAsRead = (item) => {
  if (item.dataset.read === "true") return;
  item.dataset.read = "true";

  item.classList.remove("bg-primary/5", "border-primary");
  item.classList.add("bg-base-100", "border-transparent", "opacity-75");

  const dot = item.querySelector("[data-unread-dot]");
  if (dot) dot.classList.add("hidden");

  const title = item.querySelector("[data-notif-title]");
  if (title) {
    title.classList.remove("font-semibold", "text-base-content");
    title.classList.add("font-medium", "text-base-content/80");
  }

  const btn = item.querySelector("[data-mark-read]");
  if (btn) btn.classList.add("hidden");

  const label = item.querySelector("[data-read-label]");
  if (label) label.classList.remove("hidden");

  updateNotificationUI();
};

document.querySelectorAll("[data-mark-read]").forEach((btn) => {
  btn.addEventListener("click", () => {
    const item = btn.closest("[data-notification-item]");
    if (item) markItemAsRead(item);
  });
});

if (markAllBtn) {
  markAllBtn.addEventListener("click", () => {
    document
      .querySelectorAll('[data-notification-item][data-read="false"]')
      .forEach(markItemAsRead);
  });
}

updateNotificationUI();
