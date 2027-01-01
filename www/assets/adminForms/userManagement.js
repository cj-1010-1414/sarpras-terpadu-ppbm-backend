function initDeleteUserModal() {
  const dialog = document.getElementById("modal-delete-user");
  const nameEl = document.getElementById("delete-user-name");
  const confirmBtn = document.getElementById("delete-user-confirm");

  if (
    !(dialog instanceof HTMLDialogElement) ||
    !(confirmBtn instanceof HTMLButtonElement)
  ) {
    return;
  }

  let activeSubmitBtn = null;

  document.querySelectorAll("[data-delete-user]").forEach((btn) => {
    btn.addEventListener("click", () => {
      const submitBtn = btn
        .closest("form")
        ?.querySelector("[data-delete-submit]");
      if (!(submitBtn instanceof HTMLButtonElement)) return;

      activeSubmitBtn = submitBtn;
      confirmBtn.disabled = false;

      if (nameEl) {
        nameEl.textContent = btn.getAttribute("data-user-name") || "akun ini";
      }

      dialog.showModal();
    });
  });

  dialog.querySelectorAll("[data-modal-close]").forEach((btn) => {
    btn.addEventListener("click", () => dialog.close());
  });

  // Clears the stored row reference when closed via Batal, Escape, or backdrop click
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
  initDeleteUserModal();
});
