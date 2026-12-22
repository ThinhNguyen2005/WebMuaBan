(() => {
  const hero = document.querySelector("[data-hero]");
  if (hero) {
    const slides = [...hero.querySelectorAll("[data-hero-slide]")];
    const dots = hero.querySelector("[data-hero-dots]");
    const heading = hero.querySelector("[data-hero-title]");
    const subtitle = hero.querySelector("[data-hero-subtitle]");
    const cta = hero.querySelector("[data-hero-cta]");
    const defaultTitleMarkup = heading?.innerHTML;
    const defaultSubtitle = subtitle?.textContent;
    const defaultCta = cta?.textContent;
    let active = 0;
    const show = (index) => {
      const previous = active;
      const next = (index + slides.length) % slides.length;
      active = next;
      slides.forEach((slide, i) => {
        slide.classList.toggle("is-active", i === active);
        slide.setAttribute("aria-hidden", i === active ? "false" : "true");
        if (slide.matches("a")) slide.inert = i !== active;
      });
      if (heading) {
        if (active === 0) heading.innerHTML = defaultTitleMarkup;
        else if (slides[active].dataset.title) heading.textContent = slides[active].dataset.title;
      }
      if (subtitle) subtitle.textContent = active === 0 ? defaultSubtitle : slides[active].dataset.subtitle || defaultSubtitle;
      if (cta) {
        const productSlide = slides[active].matches("a");
        cta.href = productSlide ? slides[active].href : "#used-goods";
        cta.textContent = productSlide ? "Xem sản phẩm →" : defaultCta;
      }
      dots
        ?.querySelectorAll("button")
        .forEach((dot, i) =>
          dot.setAttribute("aria-current", i === active ? "true" : "false"),
        );
    };
    if (slides.length > 1 && dots) {
      slides.forEach((_, i) => {
        const dot = document.createElement("button");
        dot.type = "button";
        dot.setAttribute("aria-label", `Xem ảnh ${i + 1}`);
        dot.setAttribute("aria-current", i === 0 ? "true" : "false");
        dot.addEventListener("click", () => show(i));
        dots.append(dot);
      });
      hero.querySelector("[data-hero-prev]")?.addEventListener("click", () => {
        show(active - 1);
      });
      hero.querySelector("[data-hero-next]")?.addEventListener("click", () => {
        show(active + 1);
      });
      let x = 0;
      hero.addEventListener(
        "touchstart",
        (event) => {
          x = event.changedTouches[0].clientX;
        },
        { passive: true },
      );
      hero.addEventListener(
        "touchend",
        (event) => {
          const delta = event.changedTouches[0].clientX - x;
          if (Math.abs(delta) > 45) show(active + (delta < 0 ? 1 : -1));
        },
        { passive: true },
      );
      show(0);
    } else hero.querySelector(".gh-hero-controls")?.remove();
  }
  const marquee = document.querySelector(".gh-marquee");
  marquee?.querySelector("[data-marquee-toggle]")?.addEventListener("click", (event) => {
    const paused = marquee.classList.toggle("is-paused");
    event.currentTarget.setAttribute("aria-pressed", String(paused));
    event.currentTarget.setAttribute("aria-label", paused ? "Tiếp tục chuyển động" : "Tạm dừng chuyển động");
    event.currentTarget.textContent = paused ? "▶" : "Ⅱ";
  });
  const rail = document.querySelector("[data-rail]");
  document.querySelectorAll("[data-scroll]").forEach((button) => {
    button.addEventListener("click", () => {
      const target = document.getElementById(button.dataset.target);
      if (target) {
        const card = target.querySelector(".gh-product");
        const gap = parseFloat(getComputedStyle(target).columnGap) || 0;
        target.scrollBy({
          left:
            (button.dataset.scroll === "next" ? 1 : -1) *
            (card ? card.getBoundingClientRect().width + gap : target.clientWidth * 0.75),
          behavior: matchMedia("(prefers-reduced-motion: reduce)").matches
            ? "auto"
            : "smooth",
        });
      }
    });
  });
  if (rail) {
    let startX = 0;
    let startScroll = 0;
    rail.addEventListener("pointerdown", (event) => {
      startX = event.clientX;
      startScroll = rail.scrollLeft;
    });
    rail.addEventListener("pointermove", (event) => {
      if (event.buttons === 1)
        rail.scrollLeft = startScroll - (event.clientX - startX);
    });
  }
  const feature = document.querySelector("[data-feature]");
  const image = feature?.querySelector("[data-feature-image]");
  const title = feature?.querySelector("[data-feature-title]");
  if (window.gsap && window.ScrollTrigger) {
    gsap.registerPlugin(ScrollTrigger);
    const motion = gsap.matchMedia();
    motion.add({ reduce: "(prefers-reduced-motion: reduce)", desktop: "(min-width: 701px)", mobile: "(max-width: 700px)" }, ({ conditions }) => {
      if (conditions.reduce) return;
      if (image && conditions.desktop) gsap.to(image, {
        yPercent: -5, rotation: 3, ease: "none",
        scrollTrigger: { trigger: feature, start: "top bottom", end: "bottom top", scrub: 0.7 },
      });
      const storyImage = document.querySelector(".gh-story > img");
      if (storyImage && conditions.desktop) gsap.to(storyImage, {
        yPercent: -4, ease: "none",
        scrollTrigger: { trigger: storyImage.closest(".gh-story"), start: "top bottom", end: "bottom top", scrub: 0.8 },
      });
      const heroCopy = document.querySelector(".gh-hero-copy");
      if (heroCopy) gsap.from(heroCopy.querySelectorAll(".gh-kicker, h1, .gh-lede, .gh-pathways"), {
        y: 18, opacity: 0, duration: 0.65, stagger: 0.08, ease: "power2.out",
        scrollTrigger: { trigger: heroCopy, start: "top 88%", once: true },
      });
      document.querySelectorAll("[data-reveal-stagger], .gh-criteria, .gh-promotions, .gh-products").forEach((section) => {
        const items = section.matches("[data-reveal-stagger]") ? section.children : section.querySelectorAll(".gh-section-head, .gh-criteria-symbol, .gh-criteria-copy, .gh-promo, .gh-article, .gh-product");
        if (items.length) gsap.from(items, {
          y: 26, opacity: 0, duration: 0.7, stagger: 0.09, ease: "power2.out",
          scrollTrigger: { trigger: section, start: "top 82%", once: true },
        });
      });
      if (title) gsap.fromTo(title, { y: 24, opacity: 0 }, {
        y: 0, opacity: 1, duration: 0.8, ease: "power2.out",
        scrollTrigger: { trigger: feature, start: "top 72%", once: true },
      });
    });
  } else if (image && !matchMedia("(prefers-reduced-motion: reduce)").matches) {
    let frame = 0;
    const update = () => {
      cancelAnimationFrame(frame);
      frame = requestAnimationFrame(() => {
        const section = image.closest(".gh-feature").getBoundingClientRect();
        const progress = Math.max(
          -1,
          Math.min(
            1,
            (window.innerHeight - section.top) /
              (window.innerHeight + section.height) -
              0.5,
          ),
        );
        image.style.transform = `rotate(${progress * 8 - 5}deg) translateY(${progress * -12}px)`;
      });
    };
    addEventListener("scroll", update, { passive: true });
    addEventListener("resize", update, { passive: true });
    update();
  }
})();
