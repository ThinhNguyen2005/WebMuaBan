(() => {
  const isSaveData = () => navigator.connection?.saveData === true;
  const hero = document.querySelector("[data-hero]");
  if (hero) {
    const slides = [...hero.querySelectorAll("[data-hero-slide]")];
    const dots = hero.querySelector("[data-hero-dots]");
    const heading = hero.querySelector("[data-hero-title]");
    const subtitle = hero.querySelector("[data-hero-subtitle]");
    const cta = hero.querySelector("[data-hero-cta]");
    const defaultTitleMarkup = heading?.innerHTML;
    const defaultSubtitle = subtitle?.textContent;
    const defaultCta = cta?.innerHTML;
    let active = 0;
    let slideTimeline;
    const reduceMotion = matchMedia("(prefers-reduced-motion: reduce)");
    const show = (index, animate = true) => {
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
        cta.innerHTML = productSlide
          ? 'Xem sản phẩm <span aria-hidden="true">↗</span>'
          : defaultCta;
      }
      dots
        ?.querySelectorAll("button")
        .forEach((dot, i) =>
          dot.setAttribute("aria-current", i === active ? "true" : "false"),
        );
      slideTimeline?.kill();
      if (animate && window.gsap && !reduceMotion.matches && !isSaveData()) {
        const copy = [heading, subtitle].filter(Boolean);
        if (copy.length) {
          slideTimeline = gsap.timeline({ defaults: { ease: "power2.out", overwrite: "auto" } });
          slideTimeline.fromTo(copy, { y: 4, autoAlpha: 0.8 }, {
            y: 0,
            autoAlpha: 1,
            duration: 0.25,
            clearProps: "transform,opacity,visibility",
          });
        }
      }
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
      let y = 0;
      const artwork = hero.querySelector(".gh-hero-art");
      artwork?.addEventListener(
        "touchstart",
        (event) => {
          x = event.changedTouches[0].clientX;
          y = event.changedTouches[0].clientY;
        },
        { passive: true },
      );
      artwork?.addEventListener(
        "touchend",
        (event) => {
          const delta = event.changedTouches[0].clientX - x;
          const verticalDelta = event.changedTouches[0].clientY - y;
          if (Math.abs(delta) > 45 && Math.abs(delta) > Math.abs(verticalDelta) * 1.2) {
            event.preventDefault();
            show(active + (delta < 0 ? 1 : -1));
          }
        },
        { passive: false },
      );
      artwork?.addEventListener("touchcancel", () => { x = 0; y = 0; }, { passive: true });
      hero.addEventListener("keydown", (event) => {
        if (event.altKey || event.ctrlKey || event.metaKey || event.target.closest("input, textarea, select")) return;
        if (event.key === "ArrowLeft" || event.key === "ArrowRight") {
          event.preventDefault();
          show(active + (event.key === "ArrowRight" ? 1 : -1));
        }
      });
      show(0, false);
    } else hero.querySelector(".gh-hero-controls")?.remove();
    if (window.gsap && reduceMotion.addEventListener) {
      reduceMotion.addEventListener("change", (event) => {
        if (event.matches) {
          slideTimeline?.kill();
          gsap.set([heading, subtitle, cta].filter(Boolean), { clearProps: "transform,opacity,visibility" });
        }
      });
    }
  }
  const marquee = document.querySelector(".gh-marquee");
  const marqueeToggle = marquee?.querySelector("[data-marquee-toggle]");
  const marqueeMotion = matchMedia("(prefers-reduced-motion: reduce)");
  const syncMarqueeMotion = () => {
    const enabled = !marqueeMotion.matches && navigator.connection?.saveData !== true;
    marquee?.classList.toggle("is-running", enabled);
    if (!enabled) marquee?.classList.remove("is-paused");
    if (marqueeToggle) {
      const paused = marquee?.classList.contains("is-paused") || false;
      marqueeToggle.setAttribute("aria-pressed", String(paused));
      marqueeToggle.setAttribute("aria-label", paused ? "Tiếp tục chuyển động" : "Tạm dừng chuyển động");
      marqueeToggle.textContent = paused ? "▶" : "Ⅱ";
    }
  };
  if (marquee && marqueeToggle) {
    syncMarqueeMotion();
    marqueeMotion.addEventListener("change", syncMarqueeMotion);
    navigator.connection?.addEventListener?.("change", syncMarqueeMotion);
    marqueeToggle.addEventListener("click", () => {
      const paused = marquee.classList.toggle("is-paused");
      marqueeToggle.setAttribute("aria-pressed", String(paused));
      marqueeToggle.setAttribute("aria-label", paused ? "Tiếp tục chuyển động" : "Tạm dừng chuyển động");
      marqueeToggle.textContent = paused ? "▶" : "Ⅱ";
    });
  }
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
    let scrollMotion = null;
    const syncScrollMotion = () => {
      if (isSaveData()) {
        if (scrollMotion) {
          scrollMotion.revert();
          scrollMotion = null;
        }
        return;
      }
      if (scrollMotion) return;
      scrollMotion = gsap.matchMedia();
      scrollMotion.add({ reduce: "(prefers-reduced-motion: reduce)", desktop: "(min-width: 701px)", mobile: "(max-width: 700px)" }, ({ conditions }) => {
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
        document.querySelectorAll("[data-reveal-stagger], .gh-criteria, .gh-promotions, .gh-products").forEach((section) => {
          const items = section.matches("[data-reveal-stagger]") ? section.children : section.querySelectorAll(".gh-section-head, .gh-criteria-symbol, .gh-criteria-copy, .gh-promo, .gh-article, .gh-product");
          if (items.length) gsap.fromTo(items, {
            y: 12, opacity: 0.9,
          }, {
            y: 0, opacity: 1, duration: 0.5, stagger: 0.06, ease: "power2.out", immediateRender: false, clearProps: "transform,opacity",
            scrollTrigger: { trigger: section, start: "top 82%", once: true },
          });
        });
        if (title) gsap.fromTo(title, { y: 12, opacity: 0.9 }, {
          y: 0, opacity: 1, duration: 0.55, ease: "power2.out", immediateRender: false, clearProps: "transform,opacity",
          scrollTrigger: { trigger: feature, start: "top 72%", once: true },
        });
      });
    };
    syncScrollMotion();
    navigator.connection?.addEventListener?.("change", syncScrollMotion);
  }
})();
