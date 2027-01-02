import showToast from "../jsModules/showToast.js";

function angkaKeTerbilang(n) {
  const num = Math.max(0, Math.floor(Number(n) || 0));
  const satuan = [
    "nol",
    "satu",
    "dua",
    "tiga",
    "empat",
    "lima",
    "enam",
    "tujuh",
    "delapan",
    "sembilan",
    "sepuluh",
    "sebelas",
  ];
  if (num < 12) return satuan[num];
  if (num < 20) return `${satuan[num - 10]} belas`;
  if (num < 100) {
    const puluh = Math.floor(num / 10);
    const sisa = num % 10;
    return sisa === 0
      ? `${satuan[puluh]} puluh`
      : `${satuan[puluh]} puluh ${satuan[sisa]}`;
  }
  if (num < 200) {
    const sisa = num - 100;
    return sisa === 0 ? "seratus" : `seratus ${angkaKeTerbilang(sisa)}`;
  }
  if (num < 1000) {
    const ratus = Math.floor(num / 100);
    const sisa = num % 100;
    return sisa === 0
      ? `${satuan[ratus]} ratus`
      : `${satuan[ratus]} ratus ${angkaKeTerbilang(sisa)}`;
  }
  return String(num);
}

function initSpotRepeater() {
  document.querySelectorAll("[data-spot-repeater]").forEach((root) => {
    const list = root.querySelector("[data-spot-list]");
    const tpl = root.querySelector("[data-spot-template]");
    const addBtn = root.querySelector("[data-spot-add]");
    const countEl = root.querySelector("[data-spot-count]");
    const countBadgeEl = root.querySelector("[data-spot-count-badge]");
    const wordEl = root.querySelector("[data-spot-word]");
    const minItems = Math.max(
      0,
      Number(root.getAttribute("data-min-items") || 1),
    );

    if (
      !(list instanceof HTMLElement) ||
      !(tpl instanceof HTMLTemplateElement)
    ) {
      return;
    }

    const initialSnapshot = Array.from(
      list.querySelectorAll("[data-spot-item]"),
    ).map((el) => el.cloneNode(true));

    function sync() {
      const items = Array.from(list.querySelectorAll("[data-spot-item]"));
      items.forEach((item, idx) => {
        const indexEl = item.querySelector("[data-spot-index]");
        if (indexEl) indexEl.textContent = String(idx + 1);

        const isLocked = item.getAttribute("data-spot-locked") === "true";
        const removeBtn = item.querySelector("[data-spot-remove]");
        if (removeBtn instanceof HTMLButtonElement) {
          removeBtn.disabled = isLocked || items.length <= minItems;
        }
      });

      const total = items.length;
      if (countEl) countEl.textContent = String(total);
      if (countBadgeEl) countBadgeEl.textContent = String(total);
      if (wordEl) wordEl.textContent = angkaKeTerbilang(total);
    }

    addBtn?.addEventListener("click", () => {
      const firstEl = tpl.content.firstElementChild;
      if (!firstEl) return;
      const clone = firstEl.cloneNode(true);
      list.appendChild(clone);
      sync();
      const input =
        clone instanceof HTMLElement
          ? clone.querySelector("input[type='text']")
          : null;
      if (input instanceof HTMLElement) input.focus();
    });

    list.addEventListener("click", (e) => {
      const target = e.target;
      if (!(target instanceof Element)) return;
      const removeBtn = target.closest("[data-spot-remove]");
      if (!removeBtn) return;

      const item = removeBtn.closest("[data-spot-item]");
      if (!item || item.getAttribute("data-spot-locked") === "true") return;

      const items = list.querySelectorAll("[data-spot-item]");
      if (items.length <= minItems) return;

      item.remove();
      sync();
    });

    const form = root instanceof HTMLFormElement ? root : root.closest("form");
    form?.addEventListener("reset", () => {
      const restored = initialSnapshot.map((el) => el.cloneNode(true));
      list.replaceChildren(...restored);
      sync();
    });

    sync();
  });
}

function initPhotoRepeater() {
  document.querySelectorAll("[data-photo-repeater]").forEach((root) => {
    const list = root.querySelector("[data-photo-list]");
    const tpl = root.querySelector("[data-photo-template]");
    const addBtn = root.querySelector("[data-photo-add]");
    const countEl = root.querySelector("[data-photo-count]");
    const emptyEl = root.querySelector("[data-photo-empty]");
    const deletedHolder = root.querySelector("[data-deleted-photos]");
    const minItems = Math.max(
      0,
      Number(root.getAttribute("data-min-items") || 0),
    );

    if (
      !(list instanceof HTMLElement) ||
      !(tpl instanceof HTMLTemplateElement)
    ) {
      return;
    }

    const initialSnapshot = Array.from(
      list.querySelectorAll("[data-photo-item]"),
    ).map((el) => el.cloneNode(true));

    function clearPreview(preview, placeholder) {
      if (preview instanceof HTMLImageElement) {
        preview.removeAttribute("src");
        preview.classList.add("hidden");
      }
      placeholder?.classList.remove("hidden");
    }

    function sync() {
      const items = Array.from(list.querySelectorAll("[data-photo-item]"));
      items.forEach((item, idx) => {
        const indexEl = item.querySelector("[data-photo-index]");
        if (indexEl) indexEl.textContent = String(idx + 1);
        const removeBtn = item.querySelector("[data-photo-remove]");
        if (removeBtn instanceof HTMLButtonElement) {
          const isLocked = removeBtn.hasAttribute("data-photo-locked");
          removeBtn.disabled = isLocked || items.length <= minItems;
        }
      });
      if (countEl) countEl.textContent = String(items.length);
      emptyEl?.classList.toggle("hidden", items.length > 0);
    }

    addBtn?.addEventListener("click", () => {
      const firstEl = tpl.content.firstElementChild;
      if (!firstEl) return;
      const clone = firstEl.cloneNode(true);
      list.appendChild(clone);
      sync();
    });

    list.addEventListener("click", (e) => {
      const target = e.target;
      if (!(target instanceof Element)) return;
      const removeBtn = target.closest("[data-photo-remove]");
      if (!removeBtn || removeBtn.hasAttribute("data-photo-locked")) return;

      const items = list.querySelectorAll("[data-photo-item]");
      if (items.length <= minItems) return;

      const item = removeBtn.closest("[data-photo-item]");
      const existingId = item?.getAttribute("data-existing-photo-id");
      if (existingId && deletedHolder) {
        const input = document.createElement("input");
        input.type = "hidden";
        input.name = "delete_photo_ids[]";
        input.value = existingId;
        deletedHolder.appendChild(input);
      }
      item?.remove();
      sync();
    });

    list.addEventListener("change", (e) => {
      const input = e.target;
      if (
        !(input instanceof HTMLInputElement) ||
        !input.hasAttribute("data-photo-input")
      ) {
        return;
      }

      const item = input.closest("[data-photo-item]");
      if (!item) return;

      const preview = item.querySelector("[data-photo-preview]");
      const placeholder = item.querySelector("[data-photo-placeholder]");
      const status = item.querySelector("[data-photo-status]");
      const maxBytes = Number(input.getAttribute("data-max-bytes") || 0);
      const file = input.files?.[0];

      if (!file) {
        clearPreview(preview, placeholder);
        if (status) {
          status.textContent = "JPG, PNG, atau WebP · Maks. 200 KB.";
          status.className = "text-[11px] text-base-content/60 leading-snug";
        }
        return;
      }

      if (!file.type.startsWith("image/")) {
        input.value = "";
        clearPreview(preview, placeholder);
        if (status) {
          status.textContent =
            "Format file tidak didukung. Gunakan JPG, PNG, atau WebP.";
          status.className = "text-[11px] text-error font-medium leading-snug";
        }
        return;
      }

      const sizeKb = (file.size / 1024).toFixed(1);
      if (maxBytes > 0 && file.size > maxBytes) {
        const maxKb = Math.round(maxBytes / 1024);
        input.value = "";
        clearPreview(preview, placeholder);
        if (status) {
          status.textContent = `Ukuran ${sizeKb} KB melebihi batas ${maxKb} KB.`;
          status.className = "text-[11px] text-error font-medium leading-snug";
        }
        showToast(
          `Ukuran foto (${sizeKb} KB) melebihi batas ${maxKb} KB.`,
          "warning",
        );
        return;
      }

      if (status) {
        status.textContent = `Siap: ${file.name} (${sizeKb} KB).`;
        status.className = "text-[11px] text-success font-medium leading-snug";
      }

      if (preview instanceof HTMLImageElement) {
        const reader = new FileReader();
        reader.onload = (ev) => {
          if (typeof ev.target?.result === "string") {
            preview.src = ev.target.result;
            preview.classList.remove("hidden");
            placeholder?.classList.add("hidden");
          }
        };
        reader.readAsDataURL(file);
      }
    });

    root.closest("form")?.addEventListener("reset", () => {
      if (deletedHolder) deletedHolder.replaceChildren();

      const restored = initialSnapshot.map((el) => el.cloneNode(true));
      list.replaceChildren(...restored);
      sync();
    });

    sync();
  });
}

document.addEventListener("DOMContentLoaded", () => {
  initSpotRepeater();
  initPhotoRepeater();
});
