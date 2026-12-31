/**
 * Skrip Interaksi Antarmuka — Portal Admin Sarpras PP. Baitul Mukhlasin Malang
 * Catatan arsitektur: tidak ada injeksi template HTML dari JS.
 * Seluruh markup berdiri sendiri di masing-masing file .html.
 */
function showToast(message, variant = "info") {
  const stack = document.getElementById("ppbm-toast");
  const textEl = document.getElementById("ppbm-toast-text");
  const alertEl = document.getElementById("ppbm-toast-alert");
  if (!stack || !textEl || !alertEl) return;

  alertEl.className =
    "alert border text-sm shadow-sm flex items-center gap-2 py-2.5 px-4";
  if (variant === "success") {
    alertEl.classList.add("alert-success", "border-success/40");
  } else if (variant === "error") {
    alertEl.classList.add("alert-error", "border-error/40");
  } else if (variant === "warning") {
    alertEl.classList.add("alert-warning", "border-warning/40");
  } else {
    alertEl.classList.add(
      "bg-base-100",
      "text-base-content",
      "border-base-300",
    );
  }

  textEl.textContent = message;
  stack.classList.remove("hidden");

  window.clearTimeout(window.__ppbmToastTimer);
  window.__ppbmToastTimer = window.setTimeout(() => {
    stack.classList.add("hidden");
  }, 3500);
}

function initToastClose() {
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

function initDrawerUx() {
  const drawerToggle = document.getElementById("admin-drawer");
  if (!(drawerToggle instanceof HTMLInputElement)) return;

  document.addEventListener("keydown", (e) => {
    if (e.key === "Escape" && drawerToggle.checked) {
      drawerToggle.checked = false;
    }
  });

  document.querySelectorAll(".drawer-side a").forEach((link) => {
    link.addEventListener("click", () => {
      if (window.innerWidth < 1024) {
        drawerToggle.checked = false;
      }
    });
  });
}

function initModals() {
  document.querySelectorAll("[data-modal-open]").forEach((trigger) => {
    trigger.addEventListener("click", () => {
      const id = trigger.getAttribute("data-modal-open");
      if (!id) return;
      const dialog = document.getElementById(id);
      if (dialog instanceof HTMLDialogElement) {
        dialog.showModal();
      }
    });
  });

  document.querySelectorAll("[data-modal-close]").forEach((btn) => {
    btn.addEventListener("click", () => {
      const dialog = btn.closest("dialog");
      if (dialog instanceof HTMLDialogElement) {
        dialog.close();
      }
    });
  });
}

function initConfirmDelete() {
  const dialog = document.getElementById("modal-confirm-delete");
  const targetName = document.getElementById("confirm-delete-name");
  const confirmBtn = document.getElementById("confirm-delete-submit");

  document.querySelectorAll("[data-confirm-delete]").forEach((btn) => {
    btn.addEventListener("click", () => {
      if (btn.getAttribute("data-locked") === "true") {
        showToast(
          "Terkunci: hanya penulis atau otoritas terkait yang dapat menghapus data ini.",
          "warning",
        );
        return;
      }
      const label = btn.getAttribute("data-item-name") || "entri ini";
      if (targetName) targetName.textContent = label;
      if (dialog instanceof HTMLDialogElement) {
        dialog.showModal();
      }
    });
  });

  if (confirmBtn) {
    confirmBtn.addEventListener("click", () => {
      if (dialog instanceof HTMLDialogElement) dialog.close();
      showToast(
        "Permintaan hapus dikirim (hubungkan ke endpoint backend Nette).",
        "info",
      );
    });
  }
}

function initFilters() {
  const filterScope = document.querySelector("[data-filter-scope]");
  if (!filterScope) return;

  const searchInput = filterScope.querySelector("[data-filter-search]");
  const selects = Array.from(
    filterScope.querySelectorAll("[data-filter-select]"),
  );
  const rows = Array.from(filterScope.querySelectorAll("[data-filter-item]"));
  const emptyState = filterScope.querySelector("[data-filter-empty]");
  const countEl = filterScope.querySelector("[data-filter-count]");
  const resetBtn = filterScope.querySelector("[data-filter-reset]");

  function applyFilters() {
    const q =
      searchInput instanceof HTMLInputElement
        ? searchInput.value.trim().toLowerCase()
        : "";
    const activeFilters = selects
      .map((s) => {
        if (!(s instanceof HTMLSelectElement)) return null;
        return {
          key: s.getAttribute("data-filter-key") || "",
          val: s.value.trim().toLowerCase(),
        };
      })
      .filter((f) => f && f.key && f.val && f.val !== "all");

    let visible = 0;
    rows.forEach((row) => {
      const text = (
        row.getAttribute("data-search-text") ||
        row.textContent ||
        ""
      ).toLowerCase();
      let ok = q === "" || text.includes(q);
      if (ok) {
        for (const f of activeFilters) {
          const itemVal = (
            row.getAttribute(`data-${f.key}`) || ""
          ).toLowerCase();
          if (itemVal !== f.val && !itemVal.split(",").includes(f.val)) {
            ok = false;
            break;
          }
        }
      }
      row.classList.toggle("hidden", !ok);
      if (ok) visible += 1;
    });

    if (emptyState) emptyState.classList.toggle("hidden", visible > 0);
    if (countEl) countEl.textContent = String(visible);
  }

  searchInput?.addEventListener("input", applyFilters);
  selects.forEach((sel) => sel.addEventListener("change", applyFilters));
  resetBtn?.addEventListener("click", () => {
    if (searchInput instanceof HTMLInputElement) searchInput.value = "";
    selects.forEach((sel) => {
      if (sel instanceof HTMLSelectElement) sel.value = "all";
    });
    applyFilters();
  });

  // Tab filter klik cepat
  filterScope.querySelectorAll("[data-filter-tab]").forEach((tab) => {
    tab.addEventListener("click", () => {
      const key = tab.getAttribute("data-filter-tab-key") || "";
      const val = tab.getAttribute("data-filter-tab-value") || "all";
      filterScope.querySelectorAll("[data-filter-tab]").forEach((t) => {
        t.classList.remove("tab-active", "font-semibold");
      });
      tab.classList.add("tab-active", "font-semibold");

      const matchingSelect = filterScope.querySelector(
        `[data-filter-key="${key}"]`,
      );
      if (matchingSelect instanceof HTMLSelectElement) {
        matchingSelect.value = val;
        applyFilters();
        return;
      }
      let visible = 0;
      rows.forEach((row) => {
        const itemVal = (row.getAttribute(`data-${key}`) || "").toLowerCase();
        const ok = val === "all" || itemVal === val.toLowerCase();
        row.classList.toggle("hidden", !ok);
        if (ok) visible += 1;
      });
      if (emptyState) emptyState.classList.toggle("hidden", visible > 0);
      if (countEl) countEl.textContent = String(visible);
    });
  });

  applyFilters();
}

function initImageUploads() {
  document.querySelectorAll("[data-image-input]").forEach((input) => {
    if (!(input instanceof HTMLInputElement)) return;

    const maxBytes = Number(input.getAttribute("data-max-bytes") || 0);
    const previewSel = input.getAttribute("data-preview-target");
    const placeholderSel = input.getAttribute("data-placeholder-target");
    const statusSel = input.getAttribute("data-status-target");
    const preview = previewSel ? document.querySelector(previewSel) : null;
    const placeholder = placeholderSel
      ? document.querySelector(placeholderSel)
      : null;
    const status = statusSel ? document.querySelector(statusSel) : null;

    const initialPreviewSrc =
      preview instanceof HTMLImageElement ? preview.getAttribute("src") : null;
    const initialPreviewHidden = preview
      ? preview.classList.contains("hidden")
      : false;
    const initialPlaceholderHidden = placeholder
      ? placeholder.classList.contains("hidden")
      : false;
    const initialStatusHtml = status ? status.innerHTML : "";
    const initialStatusClass = status ? status.className : "";

    input.addEventListener("change", () => {
      const file = input.files?.[0];
      if (!file) return;

      if (!file.type.startsWith("image/")) {
        if (status) {
          status.textContent =
            "Format file tidak didukung. Gunakan JPG, PNG, atau WebP.";
          status.className = "text-xs text-error mt-1.5 font-medium";
        }
        input.value = "";
        return;
      }

      const sizeKb = (file.size / 1024).toFixed(1);
      if (maxBytes > 0 && file.size > maxBytes) {
        const maxKb = Math.round(maxBytes / 1024);
        if (status) {
          status.textContent = `Ukuran file ${sizeKb} KB melebihi batas ${maxKb} KB. Kompres terlebih dahulu.`;
          status.className = "text-xs text-error mt-1.5 font-medium";
        }
        showToast(
          `Ukuran gambar (${sizeKb} KB) melebihi batas ${maxKb} KB.`,
          "warning",
        );
      } else if (status) {
        status.textContent = `Berkas siap: ${file.name} (${sizeKb} KB).`;
        status.className = "text-xs text-success mt-1.5 font-medium";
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

    input.form?.addEventListener("reset", () => {
      if (preview instanceof HTMLImageElement) {
        if (initialPreviewSrc !== null) {
          preview.setAttribute("src", initialPreviewSrc);
        } else {
          preview.removeAttribute("src");
        }
        preview.classList.toggle("hidden", initialPreviewHidden);
      }
      placeholder?.classList.toggle("hidden", initialPlaceholderHidden);
      if (status) {
        status.innerHTML = initialStatusHtml;
        status.className = initialStatusClass;
      }
    });
  });
}

function initNotifications() {
  const unreadCounters = document.querySelectorAll("[data-unread-count]");
  const markAllBtn = document.getElementById("btn-mark-all-read");

  function refreshCount() {
    const unreadItems = document.querySelectorAll(
      '[data-notif-row][data-read="false"]',
    ).length;
    unreadCounters.forEach((el) => {
      el.textContent = String(unreadItems);
      if (el.hasAttribute("data-hide-zero")) {
        el.classList.toggle("hidden", unreadItems === 0);
      }
    });
  }

  document.querySelectorAll("[data-mark-read]").forEach((btn) => {
    btn.addEventListener("click", () => {
      const row = btn.closest("[data-notif-row]");
      if (!row) return;
      row.setAttribute("data-read", "true");
      row.classList.remove("bg-primary/5", "border-primary/30");
      row.classList.add("bg-base-100", "border-base-300");
      row.querySelector("[data-unread-dot]")?.classList.add("hidden");
      btn.classList.add("hidden");
      refreshCount();
      showToast("Notifikasi ditandai sudah dibaca.", "success");
    });
  });

  markAllBtn?.addEventListener("click", () => {
    document
      .querySelectorAll('[data-notif-row][data-read="false"]')
      .forEach((row) => {
        row.setAttribute("data-read", "true");
        row.classList.remove("bg-primary/5", "border-primary/30");
        row.classList.add("bg-base-100", "border-base-300");
        row.querySelector("[data-unread-dot]")?.classList.add("hidden");
        row.querySelector("[data-mark-read]")?.classList.add("hidden");
      });
    refreshCount();
    showToast("Semua notifikasi ditandai sudah dibaca.", "success");
  });
}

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

function initFormErrorScroll() {
  const errorBox = document.querySelector("[data-form-error]");

  if (errorBox) {
    errorBox.scrollIntoView({ behavior: "smooth", block: "center" });
  }
}

function removeFlashToast(el) {
  const container = el.closest(".toast");
  el.remove();
  if (container && container.children.length === 0) {
    container.remove();
  }
}

function initFlashToasts() {
  document.querySelectorAll("[data-flash-toast]").forEach((el) => {
    const timer = window.setTimeout(() => removeFlashToast(el), 3500);

    const closeBtn = el.querySelector("[data-flash-close]");
    if (closeBtn) {
      closeBtn.addEventListener("click", () => {
        window.clearTimeout(timer);
        removeFlashToast(el);
      });
    }
  });
}

document.addEventListener("DOMContentLoaded", () => {
  initToastClose();
  initDrawerUx();
  initModals();
  initConfirmDelete();
  initFilters();
  initImageUploads();
  initNotifications();
  initAdminRoleModal();
  initCoordinatorLockToggle();
  initBlogPreviewModal();
  initFormErrorScroll();
  initFlashToasts();
});
