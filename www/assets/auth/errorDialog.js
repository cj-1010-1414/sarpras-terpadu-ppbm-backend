(() => {
  const container = document.getElementById("nette-error-toast");
  const template = document.getElementById("nette-error-toast-template");
  if (!container || !template) return;

  const AUTO_DISMISS_MS = 9000;
  const FADE_MS = 500;
  const timers = new WeakMap();

  function clearCardTimers(card) {
    const entry = timers.get(card);
    if (!entry) return;
    clearTimeout(entry.hideTimer);
    clearTimeout(entry.fadeTimer);
    timers.delete(card);
  }

  function removeCard(card) {
    clearCardTimers(card);
    card.remove();
    if (container.children.length === 0) {
      container.style.display = "none";
    }
  }

  function dismissCard(card, immediate = false) {
    if (!card) return;

    if (immediate) {
      removeCard(card);
      return;
    }

    if (card.dataset.dismissing === "true") return;
    card.dataset.dismissing = "true";
    clearCardTimers(card);

    card.style.opacity = "0";
    card.style.transform = "translateY(-0.5rem)";

    const fadeTimer = setTimeout(() => {
      removeCard(card);
    }, FADE_MS);

    timers.set(card, { hideTimer: null, fadeTimer });
  }

  function clearAll() {
    Array.from(container.children).forEach((card) => {
      clearCardTimers(card);
      card.remove();
    });
    container.style.display = "none";
  }

  function showMessages(messages) {
    clearAll();

    const cards = messages.map((msg) => {
      const card = template.content.firstElementChild.cloneNode(true);
      card.querySelector("[data-nette-message]").textContent = msg;
      container.appendChild(card);
      return card;
    });

    container.style.display = "";
    void container.offsetHeight; // Force reflow so fade-in transitions run reliably

    cards.forEach((card) => {
      card.style.opacity = "1";
      card.style.transform = "translateY(0)";

      const hideTimer = setTimeout(() => {
        dismissCard(card, false);
      }, AUTO_DISMISS_MS);

      timers.set(card, { hideTimer, fadeTimer: null });
    });
  }

  // Close only the clicked card
  container.addEventListener("click", (event) => {
    const closeBtn = event.target.closest("[data-nette-close]");
    if (!closeBtn) return;
    dismissCard(closeBtn.closest("[data-nette-card]"), true);
  });

  if (window.Nette) {
    window.Nette.showFormErrors = function (form, errors) {
      const messages = [];
      const seen = new Set();
      let focusElem = null;

      for (const { element, message } of errors) {
        if (message && !seen.has(message)) {
          seen.add(message);
          messages.push(message);
        }

        if (!focusElem && element && typeof element.focus === "function") {
          focusElem = element;
        }
      }

      if (messages.length > 0) {
        showMessages(messages);
      }

      if (focusElem) {
        focusElem.focus();
      }
    };
  }
})();
