function dismissToast(el) {
  if (el.dataset.dismissing === "true") return;
  el.dataset.dismissing = "true";

  el.classList.add("opacity-0", "-translate-y-2", "pointer-events-none");

  setTimeout(() => {
    const container = el.closest(".toast");
    el.remove();

    if (container && container.children.length === 0) {
      container.remove();
    }
  }, 300);
}

document.querySelectorAll("[data-toast-item]").forEach((el) => {
  const delay = Number(el.dataset.autoDismiss);
  const timer = delay > 0 ? setTimeout(() => dismissToast(el), delay) : null;

  const closeBtn = el.querySelector("[data-dismiss]");
  if (closeBtn) {
    closeBtn.addEventListener("click", () => {
      if (timer) clearTimeout(timer);
      dismissToast(el);
    });
  }
});
