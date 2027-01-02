function initDeleteReportModal() {
  const dialog = document.getElementById("modal-delete-csr");
  const nameEl = document.getElementById("delete-csr-name");
  const confirmBtn = document.getElementById("delete-csr-confirm");

  if (
    !(dialog instanceof HTMLDialogElement) ||
    !(confirmBtn instanceof HTMLButtonElement)
  ) {
    return;
  }

  let activeSubmitBtn = null;

  document.querySelectorAll("[data-delete-csr]").forEach((btn) => {
    btn.addEventListener("click", () => {
      const submitBtn = btn
        .closest("form")
        ?.querySelector("[data-delete-csr-submit]");
      if (!(submitBtn instanceof HTMLButtonElement)) return;

      activeSubmitBtn = submitBtn;
      confirmBtn.disabled = false;

      if (nameEl) {
        nameEl.textContent =
          btn.getAttribute("data-item-name") || "laporan ini";
      }

      dialog.showModal();
    });
  });

  dialog.querySelectorAll("[data-modal-close]").forEach((btn) => {
    btn.addEventListener("click", () => dialog.close());
  });

  dialog.addEventListener("close", () => {
    activeSubmitBtn = null;
  });

  confirmBtn.addEventListener("click", () => {
    const targetBtn = activeSubmitBtn;
    if (!targetBtn) {
      dialog.close();
      return;
    }

    confirmBtn.disabled = true;
    activeSubmitBtn = null;
    dialog.close();
    targetBtn.click();
  });
}

document.addEventListener("DOMContentLoaded", () => {
  initDeleteReportModal();
});
