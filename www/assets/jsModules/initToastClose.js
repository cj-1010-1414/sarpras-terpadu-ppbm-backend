export default function initToastClose() {
  document.querySelectorAll("[data-toast-close]").forEach((btn) => {
    btn.addEventListener("click", () => {
      document.getElementById("ppbm-toast")?.classList.add("hidden");
    });
  });

  document.querySelectorAll("[data-toast-trigger]").forEach((btn) => {
    btn.addEventListener("click", () => {
      const msg =
        btn.getAttribute("data-toast-message") || "Aksi berhasil dijalankan.";
      const variant = btn.getAttribute("data-toast-variant") || "success";
      showToast(msg, variant);
    });
  });
}
