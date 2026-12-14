/**
 * SPEEDFAST motion system
 * A single, page-aware GSAP layer for the public site and staff workspace.
 *
 * Principles:
 * - Transform/opacity only.
 * - One ScrollTrigger batch per motion group.
 * - Content is never permanently hidden by CSS; GSAP sets start states at runtime.
 * - prefers-reduced-motion disables decorative motion and restores content.
 */
(() => {
  'use strict';

  if (window.__sfMotionLoaded) return;
  window.__sfMotionLoaded = true;

  const doc = document;
  const root = doc.documentElement;
  const reduceQuery = window.matchMedia('(prefers-reduced-motion: reduce)');
  const mobileQuery = window.matchMedia('(max-width: 767px)');
  const state = {
    initialized: false,
    context: null,
    media: null,
    progressTrigger: null,
    revealFocusBound: false,
  };

  const onReady = (callback) => {
    if (doc.readyState === 'loading') {
      doc.addEventListener('DOMContentLoaded', callback, { once: true });
    } else {
      callback();
    }
  };

  const getGsap = () => (typeof window.gsap !== 'undefined' ? window.gsap : null);
  const getScrollTrigger = () => (typeof window.ScrollTrigger !== 'undefined' ? window.ScrollTrigger : null);
  const prefersReduced = () => reduceQuery.matches;
  const isMobile = () => mobileQuery.matches;

  const clearMotionStyles = (elements) => {
    elements.forEach((element) => {
      if (!(element instanceof HTMLElement)) return;
      ['opacity', 'visibility', 'transform', 'will-change'].forEach((property) => {
        element.style.removeProperty(property);
      });
    });
  };

  const revealEverything = (scope = doc) => {
    const selectors = [
      '.sf-reveal',
      '.sf-metric-card',
      '.sf-billing-summary-card',
      '.sf-app-count',
      '.sf-report-card',
      '.sf-notification-summary > div',
      '.sf-chart-grid > *',
      '.sf-table-grid > *',
      '.sf-portal-list > *',
      '.sf-data-table tbody tr',
      '.sf-page-heading',
      '.sf-panel',
    ];
    const elements = new Set();
    selectors.forEach((selector) => {
      scope.querySelectorAll(selector).forEach((element) => elements.add(element));
    });
    clearMotionStyles(Array.from(elements));
    // .sf-reveal content is hidden by CSS until .is-visible lands; always
    // set it here so reduced-motion / no-ScrollTrigger paths stay visible
    // once inline styles are cleared.
    scope.querySelectorAll('.sf-reveal').forEach((element) => {
      element.classList.add('is-visible');
    });
  };

  const animatePopover = (element, open) => {
    if (!(element instanceof HTMLElement)) return;
    const gsap = getGsap();
    if (!gsap || prefersReduced()) {
      element.hidden = !open;
      return;
    }

    if (open) {
      element.hidden = false;
      gsap.fromTo(element,
        { autoAlpha: 0, y: -8, scale: 0.98 },
        { autoAlpha: 1, y: 0, scale: 1, duration: 0.24, ease: 'power2.out', overwrite: true, clearProps: 'transform,opacity,visibility' }
      );
      return;
    }

    gsap.to(element, {
      autoAlpha: 0,
      y: -6,
      scale: 0.98,
      duration: 0.16,
      ease: 'power2.in',
      overwrite: true,
      onComplete: () => {
        element.hidden = true;
        gsap.set(element, { clearProps: 'all' });
      },
    });
  };

  const initScrollProgress = (gsap, ScrollTrigger) => {
    const progress = doc.querySelector('[data-scroll-progress] span');
    if (!progress) return;
    gsap.set(progress, { scaleX: 0, transformOrigin: 'left center' });
    state.progressTrigger = gsap.to(progress, {
      scaleX: 1,
      ease: 'none',
      scrollTrigger: {
        trigger: doc.documentElement,
        start: 'top top',
        end: 'bottom bottom',
        scrub: 0.3,
        invalidateOnRefresh: true,
      },
    });
  };

  const initHero = (gsap, ScrollTrigger) => {
    const hero = doc.querySelector('[data-motion-hero]');
    if (!hero) return;

    const q = gsap.utils.selector(hero);
    const titleLines = q('.sf-line-inner');
    const glows = q('[data-hero-glow]');
    const visual = q('[data-hero-visual]')[0];
    const floats = q('[data-hero-float]');
    const mesh = q('[data-hero-mesh]')[0];

    gsap.set(glows, { opacity: 0, scale: 0.65 });
    // Start states use opacity (not autoAlpha) so links stay in the
    // keyboard tab order throughout the entrance.
    gsap.set(q('[data-hero-kicker], [data-hero-copy], [data-hero-actions], [data-hero-points]'), { opacity: 0 });
    gsap.set(titleLines, { yPercent: 112, opacity: 0 });
    if (visual) gsap.set(visual, { opacity: 0, y: isMobile() ? 22 : 34, scale: 0.985 });
    if (floats.length) gsap.set(floats, { opacity: 0, y: 16 });
    if (mesh) gsap.set(mesh, { opacity: 0 });

    const timeline = gsap.timeline({
      defaults: { ease: 'power3.out' },
      delay: 0.06,
    });

    timeline
      .to(glows, { opacity: 1, scale: 1, duration: 1.5, stagger: 0.12 }, 0)
      .to(mesh, { opacity: 1, duration: 1.4 }, 0)
      .to(q('[data-hero-kicker]'), { autoAlpha: 1, y: 0, duration: 0.6 }, 0.08)
      .to(titleLines, { yPercent: 0, opacity: 1, duration: 1.02, stagger: 0.1 }, 0.16)
      .to(q('[data-hero-copy]'), { autoAlpha: 1, y: 0, duration: 0.72 }, 0.48)
      .to(q('[data-hero-actions]'), { autoAlpha: 1, y: 0, duration: 0.62 }, 0.58)
      .to(q('[data-hero-points]'), { autoAlpha: 1, y: 0, duration: 0.62 }, 0.7);

    if (visual) {
      timeline.to(visual, { autoAlpha: 1, y: 0, scale: 1, duration: 1.08 }, 0.3);
    }
    if (floats.length) {
      timeline.to(floats, { autoAlpha: 1, y: 0, duration: 0.7, stagger: 0.1 }, 0.84);
    }

    if (ScrollTrigger && !isMobile()) {
      const parallax = gsap.timeline({
        scrollTrigger: {
          trigger: hero,
          start: 'top top',
          end: 'bottom top',
          scrub: 0.55,
          invalidateOnRefresh: true,
        },
      });

      if (mesh) parallax.to(mesh, { yPercent: 7, ease: 'none' }, 0);
      if (glows[0]) parallax.to(glows[0], { yPercent: 10, ease: 'none' }, 0);
      if (glows[1]) parallax.to(glows[1], { yPercent: -8, ease: 'none' }, 0);
      if (visual) parallax.to(visual, { yPercent: -4, ease: 'none' }, 0);
    }
  };

  const initScrollReveals = (gsap, ScrollTrigger) => {
    const items = gsap.utils.toArray('.sf-reveal').filter((element) => !element.closest('[data-motion-hero]'));
    if (!items.length) return;

    const distance = isMobile() ? 20 : 32;
    const duration = isMobile() ? 0.68 : 0.82;
    const stagger = isMobile() ? 0.06 : 0.075;

    gsap.set(items, { opacity: 0, y: distance, willChange: 'transform, opacity' });

    const reveal = (batch) => {
      gsap.to(batch, {
        autoAlpha: 1,
        y: 0,
        duration,
        stagger,
        ease: 'power3.out',
        overwrite: true,
        onComplete: () => {
          gsap.set(batch, { clearProps: 'transform,opacity,visibility,willChange' });
          batch.forEach((element) => element.classList.add('is-visible'));
        },
      });
    };

    ScrollTrigger.batch(items, {
      start: 'top 98%',
      once: true,
      onEnter: reveal,
    });

  };

  // Keyboard users must never land on a still-hidden animation target.
  // Start states use opacity (not visibility), so targets stay tabbable;
  // when focus arrives, reveal the nearest opacity-0 ancestor on the spot.
  // Bound once for the page's lifetime, on every page type.
  const initFocusRescue = () => {
    if (state.revealFocusBound) return;
    state.revealFocusBound = true;
    doc.addEventListener('focusin', (event) => {
      let element = event.target instanceof Element ? event.target : null;
      while (element && element !== doc.body) {
        if (window.getComputedStyle(element).opacity === '0') {
          element.classList.add('is-visible');
          const gsapNow = getGsap();
          if (gsapNow && !prefersReduced()) {
            gsapNow.to(element, { opacity: 1, y: 0, duration: 0.3, overwrite: true, clearProps: 'transform,opacity,visibility' });
          } else {
            clearMotionStyles([element]);
          }
          break;
        }
        element = element.parentElement;
      }
    }, { passive: true });
  };

  const initAutoInterfaceMotion = (gsap, ScrollTrigger) => {
    const groups = [
      ['.sf-metric-grid', '> *'],
      ['.sf-billing-summary', '> *'],
      ['.sf-app-counts', '> *'],
      ['.sf-notification-summary', '> *'],
      ['.sf-report-grid', '> *'],
      ['.sf-chart-grid', '> *'],
      ['.sf-table-grid', '> *'],
      ['.sf-portal-list', '> *'],
    ];

    const seen = new Set();

    const collect = (containerSelector, childSelector) => {
      const found = [];
      doc.querySelectorAll(containerSelector).forEach((container) => {
        container.querySelectorAll(':scope ' + childSelector).forEach((element) => {
          if (element.closest('[data-motion-hero]')) return;
          if (element.classList.contains('sf-reveal')) return;
          if (seen.has(element)) return;
          seen.add(element);
          found.push(element);
        });
      });
      return found;
    };

    const grouped = [];
    groups.forEach(([container, child]) => grouped.push(collect(container, child)));

    const panelOnly = gsap.utils.toArray('.sf-page .sf-panel').filter((panel) => {
      if (panel.classList.contains('sf-reveal')) return false;
      if (panel.closest('.sf-chart-grid, .sf-table-grid, .sf-report-grid, .sf-portal-list')) return false;
      if (seen.has(panel)) return false;
      seen.add(panel);
      return true;
    });

    const heading = doc.querySelector('.sf-page-heading');
    if (heading && !seen.has(heading)) {
      gsap.from(heading, {
        opacity: 0,
        y: isMobile() ? 14 : 20,
        duration: 0.62,
        ease: 'power3.out',
        clearProps: 'transform,opacity,visibility',
      });
    }

    grouped.forEach((elements) => {
      if (!elements.length) return;
      gsap.set(elements, { opacity: 0, y: isMobile() ? 14 : 20, willChange: 'transform, opacity' });
      ScrollTrigger.batch(elements, {
        start: 'top 96%',
        once: true,
        onEnter: (batch) => {
          gsap.to(batch, {
            autoAlpha: 1,
            y: 0,
            duration: isMobile() ? 0.58 : 0.68,
            stagger: 0.055,
            ease: 'power3.out',
            overwrite: true,
            onComplete: () => {
              gsap.set(batch, { clearProps: 'transform,opacity,visibility,willChange' });
              batch.forEach((element) => element.classList.add('is-visible'));
            },
          });
        },
      });
    });

    if (panelOnly.length) {
      gsap.set(panelOnly, { opacity: 0, y: isMobile() ? 14 : 22 });
      ScrollTrigger.batch(panelOnly, {
        start: 'top 96%',
        once: true,
        onEnter: (batch) => {
          gsap.to(batch, {
            autoAlpha: 1,
            y: 0,
            duration: 0.68,
            stagger: 0.055,
            ease: 'power3.out',
            overwrite: true,
            onComplete: () => {
              gsap.set(batch, { clearProps: 'transform,opacity,visibility' });
              batch.forEach((element) => element.classList.add('is-visible'));
            },
          });
        },
      });
    }

    gsap.utils.toArray('.sf-data-table tbody').forEach((body) => {
      const rows = Array.from(body.querySelectorAll('tr')).slice(0, 14);
      if (!rows.length || body.querySelectorAll('tr').length > 24) return;
      gsap.from(rows, {
        opacity: 0,
        y: 6,
        duration: 0.42,
        stagger: 0.025,
        ease: 'power2.out',
        clearProps: 'transform,opacity,visibility',
        scrollTrigger: {
          trigger: body.closest('.sf-table-scroll, table') || body,
          start: 'top 97%',
          once: true,
        },
      });
    });

    // Footer columns arrive as one quiet batch when the footer nears view.
    const footerBlocks = gsap.utils.toArray('.sf-footer-inner > *, .sf-footer-bottom');
    if (footerBlocks.length) {
      gsap.set(footerBlocks, { opacity: 0, y: isMobile() ? 12 : 18 });
      ScrollTrigger.batch(footerBlocks, {
        start: 'top 96%',
        once: true,
        onEnter: (batch) => {
          gsap.to(batch, {
            autoAlpha: 1,
            y: 0,
            duration: 0.6,
            stagger: 0.07,
            ease: 'power3.out',
            overwrite: true,
            onComplete: () => gsap.set(batch, { clearProps: 'transform,opacity,visibility' }),
          });
        },
      });
    }

    gsap.utils.toArray('.sf-inline-alert, .sf-empty-state').forEach((element) => {
      if (element.closest('[data-motion-hero]')) return;
      gsap.from(element, {
        opacity: 0,
        y: -6,
        duration: 0.45,
        ease: 'power2.out',
        clearProps: 'transform,opacity,visibility',
        scrollTrigger: {
          trigger: element,
          start: 'top 94%',
          once: true,
        },
      });
    });
  };

  const initCounters = (gsap, ScrollTrigger) => {
    const counters = gsap.utils.toArray('[data-counter]');
    if (!counters.length) return;

    counters.forEach((element) => {
      if (!(element instanceof HTMLElement)) return;
      const target = Number(element.dataset.counter);
      if (!Number.isFinite(target)) return;

      const prefix = element.dataset.counterPrefix || '';
      const suffix = element.dataset.counterSuffix || '';
      const decimals = Math.max(0, Math.min(2, Number(element.dataset.counterDecimals || 0)));
      const hasDecimals = target % 1 !== 0;
      const fractionDigits = Number.isFinite(decimals) ? decimals : (hasDecimals ? 2 : 0);

      const format = (value) => prefix + Number(value).toLocaleString('en-PH', {
        minimumFractionDigits: fractionDigits,
        maximumFractionDigits: fractionDigits,
      }) + suffix;

      const play = () => {
        const proxy = { value: 0 };
        gsap.to(proxy, {
          value: target,
          duration: 1.25,
          ease: 'power2.out',
          onUpdate: () => { element.textContent = format(proxy.value); },
          onComplete: () => { element.textContent = format(target); },
        });
      };

      if (!ScrollTrigger) {
        play();
        return;
      }

      ScrollTrigger.create({
        trigger: element,
        start: 'top 92%',
        once: true,
        onEnter: play,
      });
    });
  };

  const initMenuHooks = () => {
    initFocusRescue();
    // Expose a small API so the interaction layer can share easing and reduced-motion rules.
    window.SpeedFastMotion = {
      animatePopover,
      refresh: () => {
        if (getScrollTrigger()) getScrollTrigger().refresh();
      },
      revealAll: revealEverything,
      prefersReducedMotion: prefersReduced,
    };
  };

  const init = () => {
    if (state.initialized) return;
    state.initialized = true;
    initMenuHooks();

    const gsap = getGsap();
    const ScrollTrigger = getScrollTrigger();

    if (!gsap) {
      revealEverything();
      return;
    }

    if (ScrollTrigger) {
      gsap.registerPlugin(ScrollTrigger);
    }

    root.classList.add('motion-ready');

    if (prefersReduced()) {
      revealEverything();
      return;
    }

    state.media = gsap.matchMedia();
    state.media.add('(prefers-reduced-motion: no-preference)', () => {
      if (ScrollTrigger) {
        state.context = gsap.context(() => {
          initScrollProgress(gsap, ScrollTrigger);
          initHero(gsap, ScrollTrigger);
          initScrollReveals(gsap, ScrollTrigger);
          initAutoInterfaceMotion(gsap, ScrollTrigger);
          initCounters(gsap, ScrollTrigger);
        });
      } else {
        state.context = gsap.context(() => {
          initHero(gsap, null);
          initCounters(gsap, null);
          // Without ScrollTrigger there is no scroll reveal: show every
          // CSS-hidden element instead of leaving content invisible.
          revealEverything();
        });
      }

      return () => {
        if (state.context) {
          state.context.revert();
          state.context = null;
        }
      };
    });

    const refresh = () => {
      if (ScrollTrigger) ScrollTrigger.refresh();
    };

    window.addEventListener('load', () => {
      if (doc.fonts && doc.fonts.ready) {
        doc.fonts.ready.then(refresh).catch(refresh);
      } else {
        window.setTimeout(refresh, 250);
      }
    }, { once: true });

    if (reduceQuery.addEventListener) {
      reduceQuery.addEventListener('change', () => {
        if (reduceQuery.matches) revealEverything();
        else window.location.reload();
      }, { passive: true });
    }

    window.addEventListener('pagehide', () => {
      if (state.media) {
        state.media.revert();
        state.media = null;
      }
      if (ScrollTrigger) {
        ScrollTrigger.getAll().forEach((trigger) => trigger.kill());
      }
    }, { once: true });
  };

  onReady(init);
})();
