export default function showToast(message, variant = "info") {
  const stack = document.getElementById("ppbm-toast");
  const textEl = document.getElementById("ppbm-toast-text");
  const alertEl = document.getElementById("ppbm-toast-alert");
  if (!stack || !textEl || !alertEl) return;

  alertEl.className =
    "alert border text-sm shadow-sm flex items-center gap-2 py-2.5 px-4";
  if (variant === "success") {
    alertEl.classList.add("alert-success", "border-success/40");
  } else if (variant === "error") {
    alertEl.classList.add("alert-error", "border-error/40");
  } else if (variant === "warning") {
    alertEl.classList.add("alert-warning", "border-warning/40");
  } else {
    alertEl.classList.add(
      "bg-base-100",
      "text-base-content",
      "border-base-300",
    );
  }

  textEl.textContent = message;
  stack.classList.remove("hidden");

  window.clearTimeout(window.__ppbmToastTimer);
  window.__ppbmToastTimer = window.setTimeout(() => {
    stack.classList.add("hidden");
  }, 3500);
}
