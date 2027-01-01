// preview blog (icon mata)
function initBlogPreviewModal() {
  const dialog = document.getElementById("modal-blog-preview");
  if (!(dialog instanceof HTMLDialogElement)) return;

  const titleEl = dialog.querySelector("[data-bp-title]");
  const metaEl = dialog.querySelector("[data-bp-meta]");
  const divEl = dialog.querySelector("[data-bp-div]");
  const bodyEl = dialog.querySelector("[data-bp-body]");

  document.querySelectorAll("[data-blog-preview]").forEach((btn) => {
    btn.addEventListener("click", () => {
      if (titleEl) titleEl.textContent = btn.getAttribute("data-title") || "";
      if (metaEl) metaEl.textContent = btn.getAttribute("data-meta") || "";
      if (divEl) divEl.textContent = btn.getAttribute("data-division") || "";
      if (bodyEl) bodyEl.textContent = btn.getAttribute("data-excerpt") || "";
      dialog.showModal();
    });
  });
}

document.addEventListener("DOMContentLoaded", () => {
  initBlogPreviewModal();
});
