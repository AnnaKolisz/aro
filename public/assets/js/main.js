(() => {
  const $ = (s, r = document) => r.querySelector(s);
  const $$ = (s, r = document) => [...r.querySelectorAll(s)];

  // Menu mobilne
  const toggle = $(".nav-toggle");
  const nav = $("#nav");
  if (toggle && nav) {
    const setOpen = (open) => {
      nav.dataset.open = open;
      toggle.setAttribute("aria-expanded", open);
    };
    toggle.addEventListener("click", () => setOpen(nav.dataset.open !== "true"));
    nav.addEventListener("click", (e) => e.target.closest("a") && setOpen(false));
    document.addEventListener("click", (e) => nav.dataset.open === "true" && !e.target.closest(".site-header") && setOpen(false));
    document.addEventListener("keydown", (e) => e.key === "Escape" && setOpen(false));
  }

  // Aktywna pozycja menu
  const path = location.pathname.replace(/index\.html$/, "");
  $$("#nav a").forEach((a) => {
    const url = new URL(a.href);
    if (!url.hash && url.pathname === path && path !== "/") a.setAttribute("aria-current", "page");
  });

  // Ochrona adresu e-mail przed botami
  $$("[data-mail]").forEach((el) => {
    const addr = el.dataset.mail.replace(" [at] ", "@");
    el.href = `mailto:${addr}`;
    el.textContent = addr;
  });

  // Slider w sekcji hero
  const hero = $("[data-slider]");
  if (hero) {
    const slides = $$(".hero__slide", hero);
    const dots = $(".hero__dots", hero);
    let index = 0;
    let timer;
    const show = (i) => {
      index = (i + slides.length) % slides.length;
      slides.forEach((s, n) => s.classList.toggle("is-active", n === index));
      $$("button", dots).forEach((b, n) => b.setAttribute("aria-current", n === index));
    };
    const play = () => {
      if (matchMedia("(prefers-reduced-motion: reduce)").matches) return;
      clearInterval(timer);
      timer = setInterval(() => show(index + 1), 6000);
    };
    slides.forEach((_, n) => {
      const b = document.createElement("button");
      b.type = "button";
      b.setAttribute("aria-label", `Slajd ${n + 1}`);
      b.addEventListener("click", () => {
        show(n);
        play();
      });
      dots.append(b);
    });
    hero.dataset.ready = "";
    show(0);
    play();
  }

  // Lightbox w galerii i certyfikatach
  const box = $("#lightbox");
  const items = box ? $$("[data-full]") : [];
  if (box && items.length) {
    const img = $("img", box);
    const counter = $(".lightbox__counter", box);
    let current = 0;
    let lastTrigger = null;

    const preload = (i) => {
      const item = items[(i + items.length) % items.length];
      if (item) new Image().src = item.dataset.full;
    };

    const open = (i) => {
      current = (i + items.length) % items.length;
      const nextSrc = items[current].dataset.full;
      const nextAlt = items[current].dataset.alt || "";
      if (img.getAttribute("src") !== nextSrc) {
        img.dataset.loading = "";
        img.src = nextSrc;
      }
      img.alt = nextAlt;
      if (img.complete) delete img.dataset.loading;
      if (counter) counter.textContent = `${current + 1} / ${items.length}`;
      if (!box.open) box.showModal();
      preload(current + 1);
      preload(current - 1);
    };

    img.addEventListener("load", () => delete img.dataset.loading);
    img.addEventListener("error", () => delete img.dataset.loading);

    items.forEach((el, i) =>
      el.addEventListener("click", () => {
        lastTrigger = el;
        open(i);
      })
    );
    $(".lightbox__btn--prev", box).addEventListener("click", () => open(current - 1));
    $(".lightbox__btn--next", box).addEventListener("click", () => open(current + 1));
    $(".lightbox__btn--close", box).addEventListener("click", () => box.close());
    box.addEventListener("click", (e) => !e.target.closest("img, button") && box.close());
    box.addEventListener("close", () => lastTrigger?.focus({ preventScroll: true }));
    box.addEventListener("keydown", (e) => {
      if (e.key === "ArrowLeft") open(current - 1);
      if (e.key === "ArrowRight") open(current + 1);
    });

    let touchStart = null;
    box.addEventListener(
      "touchstart",
      (e) => {
        if (e.touches.length !== 1 || (window.visualViewport?.scale || 1) > 1.05) {
          touchStart = null;
          return;
        }
        touchStart = { x: e.touches[0].clientX, y: e.touches[0].clientY };
      },
      { passive: true }
    );
    box.addEventListener("touchcancel", () => (touchStart = null), { passive: true });
    box.addEventListener(
      "touchend",
      (e) => {
        if (!touchStart || e.changedTouches.length !== 1) return;
        const dx = e.changedTouches[0].clientX - touchStart.x;
        const dy = e.changedTouches[0].clientY - touchStart.y;
        touchStart = null;
        if (Math.abs(dx) > 40 && Math.abs(dx) > Math.abs(dy) * 1.3) {
          open(dx < 0 ? current + 1 : current - 1);
        } else if (dy > 70 && Math.abs(dy) > Math.abs(dx) * 1.5) {
          box.close();
        }
      },
      { passive: true }
    );
  }

  // Przycisk "do góry"
  const top = $(".back-top");
  if (top) {
    addEventListener("scroll", () => (top.toggleAttribute("data-visible", scrollY > 600)), { passive: true });
  }

  // Formularz kontaktowy
  const form = $("#contact-form");
  if (form) {
    const status = $(".form-status", form);
    const button = $("button[type=submit]", form);
    const tokenField = $("[name=token]", form);
    const endpoint = form.action;

    // Cloudflare Turnstile ładuje się tylko, gdy w formularzu podano klucz witryny
    const siteKey = form.dataset.turnstileKey;
    if (siteKey) {
      const widget = $(".turnstile", form);
      widget.className = "cf-turnstile";
      widget.dataset.sitekey = siteKey;
      const s = document.createElement("script");
      s.src = "https://challenges.cloudflare.com/turnstile/v0/api.js";
      s.async = true;
      document.head.append(s);
    }

    const say = (state, text) => {
      status.hidden = false;
      status.dataset.state = state;
      status.textContent = text;
    };

    const loadToken = async () => {
      try {
        const res = await fetch(endpoint, { headers: { Accept: "application/json" } });
        tokenField.value = (await res.json()).token || "";
      } catch {
        tokenField.value = "";
      }
    };
    form.addEventListener("focusin", () => !tokenField.value && loadToken(), { once: true });

    form.addEventListener("submit", async (e) => {
      e.preventDefault();
      if (!form.reportValidity()) return;
      if (!tokenField.value) await loadToken();
      button.disabled = true;
      say("ok", "Wysyłanie…");
      try {
        const res = await fetch(endpoint, {
          method: "POST",
          body: new FormData(form),
          headers: { Accept: "application/json" },
        });
        const data = await res.json();
        if (res.ok && data.ok) {
          say("ok", "Dziękujemy! Wiadomość została wysłana.");
          form.reset();
          tokenField.value = "";
          window.turnstile?.reset();
        } else {
          say("error", data.error || "Nie udało się wysłać wiadomości. Zadzwoń: 505 976 975.");
          tokenField.value = "";
          loadToken();
        }
      } catch {
        say("error", "Błąd połączenia. Spróbuj ponownie lub zadzwoń: 505 976 975.");
      } finally {
        button.disabled = false;
      }
    });
  }
})();
