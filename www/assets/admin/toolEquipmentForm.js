// Fungsi pratinjau di pojok kanan atas
function initCoordinatorLockToggle() {
  const toggleBtn = document.getElementById("toggle-coord-preview");
  const roomSelect = document.getElementById("eq-room-select");
  const roomHidden = document.getElementById("eq-room-hidden");
  const lockBadge = document.getElementById("eq-lock-badge");
  const lockNote = document.getElementById("eq-lock-note");
  if (!toggleBtn || !(roomSelect instanceof HTMLSelectElement)) return;

  function applyState(locked) {
    roomSelect.disabled = locked;
    if (locked && roomHidden instanceof HTMLInputElement) {
      roomSelect.value = roomHidden.value;
    }
    lockBadge?.classList.toggle("hidden", !locked);
    lockNote?.classList.toggle("hidden", !locked);
    toggleBtn.textContent = locked
      ? "Pratinjau: Koordinator Lokasi (Terkunci)"
      : "Pratinjau: Super Power Admin (Bebas Pilih)";
    toggleBtn.setAttribute("data-locked-mode", String(locked));
  }

  toggleBtn.addEventListener("click", () => {
    const currentlyLocked =
      toggleBtn.getAttribute("data-locked-mode") === "true";
    applyState(!currentlyLocked);
  });
}

document.addEventListener("DOMContentLoaded", () => {
  initCoordinatorLockToggle();
});
