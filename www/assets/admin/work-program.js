function initWorkProgramModal() {
  const dialog = document.getElementById("modal-work-program");
  if (!(dialog instanceof HTMLDialogElement)) return;

  const titleEl = dialog.querySelector("[data-wp-modal-title]");
  const nameInput = dialog.querySelector("#wp-name");
  const bidangInput = dialog.querySelector("#wp-bidang");
  const sifatInput = dialog.querySelector("#wp-sifat");
  const skalaInput = dialog.querySelector("#wp-skala");
  const statusInput = dialog.querySelector("#wp-status");
  const divisiInput = dialog.querySelector("#wp-divisi");
  const ruangInput = dialog.querySelector("#wp-ruang");
  const startInput = dialog.querySelector("#wp-start");
  const endInput = dialog.querySelector("#wp-end");
  const budgetInput = dialog.querySelector("#wp-budget");
  const progressInput = dialog.querySelector("#wp-progress");
  const progressVal = dialog.querySelector("#wp-progress-value");
  const descInput = dialog.querySelector("#wp-desc");

  function syncProgress() {
    if (progressInput instanceof HTMLInputElement && progressVal) {
      progressVal.textContent = `${progressInput.value}%`;
    }
  }

  progressInput?.addEventListener("input", syncProgress);

  document.querySelectorAll("[data-wp-new]").forEach((btn) => {
    btn.addEventListener("click", () => {
      if (titleEl) titleEl.textContent = "Tambah Program Kerja Baru";
      if (nameInput instanceof HTMLInputElement) nameInput.value = "";
      if (bidangInput instanceof HTMLSelectElement)
        bidangInput.selectedIndex = 0;
      if (sifatInput instanceof HTMLSelectElement) sifatInput.value = "Rutin";
      if (skalaInput instanceof HTMLSelectElement) skalaInput.value = "Sedang";
      if (statusInput instanceof HTMLSelectElement)
        statusInput.value = "Direncanakan";
      if (divisiInput instanceof HTMLSelectElement)
        divisiInput.selectedIndex = 0;
      if (ruangInput instanceof HTMLSelectElement) ruangInput.selectedIndex = 0;
      if (startInput instanceof HTMLInputElement) startInput.value = "";
      if (endInput instanceof HTMLInputElement) endInput.value = "";
      if (budgetInput instanceof HTMLInputElement) budgetInput.value = "";
      if (progressInput instanceof HTMLInputElement) progressInput.value = "0";
      if (descInput instanceof HTMLTextAreaElement) descInput.value = "";
      syncProgress();
      dialog.showModal();
    });
  });

  document.querySelectorAll("[data-wp-edit]").forEach((btn) => {
    btn.addEventListener("click", () => {
      if (titleEl) titleEl.textContent = "Sunting Program Kerja";
      if (nameInput instanceof HTMLInputElement)
        nameInput.value = btn.getAttribute("data-name") || "";
      if (bidangInput instanceof HTMLSelectElement)
        bidangInput.value = btn.getAttribute("data-bidang") || "";
      if (sifatInput instanceof HTMLSelectElement)
        sifatInput.value = btn.getAttribute("data-sifat") || "Rutin";
      if (skalaInput instanceof HTMLSelectElement)
        skalaInput.value = btn.getAttribute("data-skala") || "Sedang";
      if (statusInput instanceof HTMLSelectElement)
        statusInput.value = btn.getAttribute("data-status") || "Direncanakan";
      if (divisiInput instanceof HTMLSelectElement)
        divisiInput.value = btn.getAttribute("data-divisi") || "";
      if (ruangInput instanceof HTMLSelectElement)
        ruangInput.value = btn.getAttribute("data-ruang") || "";
      if (startInput instanceof HTMLInputElement)
        startInput.value = btn.getAttribute("data-start") || "";
      if (endInput instanceof HTMLInputElement)
        endInput.value = btn.getAttribute("data-end") || "";
      if (budgetInput instanceof HTMLInputElement)
        budgetInput.value = btn.getAttribute("data-budget") || "";
      if (progressInput instanceof HTMLInputElement)
        progressInput.value = btn.getAttribute("data-progress") || "0";
      if (descInput instanceof HTMLTextAreaElement)
        descInput.value = btn.getAttribute("data-desc") || "";
      syncProgress();
      dialog.showModal();
    });
  });
}

document.addEventListener("DOMContentLoaded", () => {
  initWorkProgramModal();
});
