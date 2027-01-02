const dialog = document.getElementById("photo-lightbox");
const imgEl = document.getElementById("photo-lightbox-img");
const captionEl = document.getElementById("photo-lightbox-caption");

if (dialog && imgEl && captionEl) {
  document.querySelectorAll("[data-lightbox-trigger]").forEach((btn) => {
    btn.addEventListener("click", () => {
      const img = btn.querySelector("img");
      if (!img) return;
      imgEl.src = img.src;
      imgEl.alt = img.alt;
      captionEl.textContent = btn.dataset.caption || img.alt || "";
      dialog.showModal();
    });
  });
}
