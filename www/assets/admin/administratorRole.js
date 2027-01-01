// Popup dialog atur peran admin
function initAdminRoleModal() {
  const dialog = document.getElementById("modal-role-editor");
  if (!(dialog instanceof HTMLDialogElement)) return;

  const nameEl = dialog.querySelector("[data-role-admin-name]");
  const phoneEl = dialog.querySelector("[data-role-admin-phone]");
  const tierSelect = dialog.querySelector("#role-tier");
  const statusSelect = dialog.querySelector("#role-status");
  const appointedBy = dialog.querySelector("[data-role-appointed-by]");

  document.querySelectorAll("[data-edit-role]").forEach((btn) => {
    btn.addEventListener("click", () => {
      if (nameEl)
        nameEl.textContent = btn.getAttribute("data-admin-name") || "Pengurus";
      if (phoneEl)
        phoneEl.textContent = btn.getAttribute("data-admin-phone") || "-";
      if (tierSelect instanceof HTMLSelectElement)
        tierSelect.value = btn.getAttribute("data-admin-tier") || "admin";
      if (statusSelect instanceof HTMLSelectElement)
        statusSelect.value = btn.getAttribute("data-admin-status") || "aktif";
      if (appointedBy)
        appointedBy.textContent =
          btn.getAttribute("data-appointed-by") || "Super Power Admin Utama";

      const mods = (btn.getAttribute("data-admin-modules") || "").split(",");
      dialog.querySelectorAll("[data-module-perm]").forEach((chk) => {
        if (chk instanceof HTMLInputElement) {
          chk.checked = mods.includes(chk.value);
        }
      });

      const rooms = (btn.getAttribute("data-admin-rooms") || "").split(",");
      dialog.querySelectorAll("[data-room-coord]").forEach((chk) => {
        if (chk instanceof HTMLInputElement) {
          chk.checked = rooms.includes(chk.value);
        }
      });

      dialog.showModal();
    });
  });
}

document.addEventListener("DOMContentLoaded", () => {
  initAdminRoleModal();
});
