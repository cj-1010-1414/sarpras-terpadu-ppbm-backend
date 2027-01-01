// Untuk mengulang field textarea
function initRepeaters() {
  document.querySelectorAll("[data-repeater]").forEach((group) => {
    const list = group.querySelector("[data-repeater-list]");
    const tpl = group.querySelector("[data-repeater-template]");
    const addBtn = group.querySelector("[data-repeater-add]");
    const countEl = group.querySelector("[data-repeater-count]");
    const minItems = Math.max(
      0,
      Number(group.getAttribute("data-min-items") || 1),
    );

    if (
      !(list instanceof HTMLElement) ||
      !(tpl instanceof HTMLTemplateElement)
    ) {
      return;
    }

    const initialSnapshot = Array.from(
      list.querySelectorAll("[data-repeater-item]"),
    ).map((el) => el.cloneNode(true));

    function sync() {
      const items = Array.from(list.querySelectorAll("[data-repeater-item]"));
      items.forEach((item, idx) => {
        const indexEl = item.querySelector("[data-repeater-index]");
        if (indexEl) indexEl.textContent = String(idx + 1);
        const removeBtn = item.querySelector("[data-repeater-remove]");
        if (removeBtn instanceof HTMLButtonElement) {
          removeBtn.disabled = items.length <= minItems;
        }
      });
      if (countEl) countEl.textContent = String(items.length);
    }

    addBtn?.addEventListener("click", () => {
      const firstEl = tpl.content.firstElementChild;
      if (!firstEl) return;
      const clone = firstEl.cloneNode(true);
      list.appendChild(clone);
      sync();
      const field =
        clone instanceof HTMLElement
          ? clone.querySelector("textarea, input")
          : null;
      if (field instanceof HTMLElement) field.focus();
    });

    list.addEventListener("click", (e) => {
      const target = e.target;
      if (!(target instanceof Element)) return;
      const removeBtn = target.closest("[data-repeater-remove]");
      if (!removeBtn) return;
      const items = list.querySelectorAll("[data-repeater-item]");
      if (items.length <= minItems) return;
      removeBtn.closest("[data-repeater-item]")?.remove();
      sync();
    });

    group.closest("form")?.addEventListener("reset", () => {
      const restored = initialSnapshot.map((el) => el.cloneNode(true));
      list.replaceChildren(...restored);
      sync();
    });

    sync();
  });
}

// Menghitung koordinator yang dipilih
function initCoordinatorPicker() {
  document.querySelectorAll("[data-coord-picker]").forEach((picker) => {
    const searchInput = picker.querySelector("[data-coord-search]");
    const items = Array.from(picker.querySelectorAll("[data-coord-item]"));
    const countEl = picker.querySelector("[data-coord-count]");
    const emptyEl = picker.querySelector("[data-coord-empty]");

    function syncCount() {
      const checked = picker.querySelectorAll(
        "[data-coord-checkbox]:checked",
      ).length;
      if (countEl) countEl.textContent = String(checked);
    }

    function filterItems() {
      const q =
        searchInput instanceof HTMLInputElement
          ? searchInput.value.trim().toLowerCase()
          : "";
      let visible = 0;
      items.forEach((item) => {
        const text = (
          item.getAttribute("data-search-text") ||
          item.textContent ||
          ""
        ).toLowerCase();
        const ok = q === "" || text.includes(q);
        item.classList.toggle("hidden", !ok);
        if (ok) visible += 1;
      });
      emptyEl?.classList.toggle("hidden", visible > 0);
    }

    picker.addEventListener("change", (e) => {
      if (
        e.target instanceof HTMLInputElement &&
        e.target.hasAttribute("data-coord-checkbox")
      ) {
        syncCount();
      }
    });

    searchInput?.addEventListener("input", filterItems);

    picker.closest("form")?.addEventListener("reset", () => {
      window.setTimeout(() => {
        if (searchInput instanceof HTMLInputElement) searchInput.value = "";
        filterItems();
        syncCount();
      }, 0);
    });

    syncCount();
  });
}

document.addEventListener("DOMContentLoaded", () => {
  initRepeaters();
  initCoordinatorPicker();
});
