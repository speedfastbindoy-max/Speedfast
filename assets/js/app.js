(function () {
  'use strict';

  const onReady = (callback) => {
    if (document.readyState === 'loading') {
      document.addEventListener('DOMContentLoaded', callback, { once: true });
    } else {
      callback();
    }
  };

  const reducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)');
  const desktopSidebar = window.matchMedia('(min-width: 1081px)');
  const focusableSelector = 'a[href], button:not([disabled]), input:not([disabled]), select:not([disabled]), textarea:not([disabled]), [tabindex]:not([tabindex="-1"])';

  const initHeaderScroll = () => {
    const header = document.querySelector('.sf-navbar, .sf-appbar');
    if (!header) return;

    let ticking = false;
    const update = () => {
      header.classList.toggle('is-scrolled', window.scrollY > 8);
      ticking = false;
    };

    update();
    window.addEventListener('scroll', () => {
      if (ticking) return;
      ticking = true;
      window.requestAnimationFrame(update);
    }, { passive: true });
  };

  const initPublicNavigation = () => {
    const toggle = document.querySelector('[data-nav-toggle]');
    const nav = document.getElementById('sfNav');
    if (!toggle || !nav) return;

    const setOpen = (open) => {
      nav.classList.toggle('is-open', open);
      document.body.classList.toggle('sf-public-nav-open', open);
      toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
      toggle.setAttribute('aria-label', open ? 'Close navigation menu' : 'Open navigation menu');
    };

    toggle.addEventListener('click', () => setOpen(!nav.classList.contains('is-open')));
    nav.addEventListener('click', (event) => {
      if (event.target.closest('a')) setOpen(false);
    });
    document.addEventListener('keydown', (event) => {
      if (event.key === 'Escape' && nav.classList.contains('is-open')) {
        setOpen(false);
        toggle.focus();
      }
    });
    window.addEventListener('resize', () => {
      if (desktopSidebar.matches && nav.classList.contains('is-open')) setOpen(false);
    }, { passive: true });
  };

  const initStaffSidebar = () => {
    const sidebar = document.querySelector('[data-sidebar]');
    const toggle = document.querySelector('[data-sidebar-toggle]');
    if (!sidebar || !toggle) return;

    const backdrop = document.querySelector('.sf-sidebar-backdrop');
    let lastFocused = null;

    const setOpen = (open) => {
      sidebar.classList.toggle('is-open', open);
      document.body.classList.toggle('sf-sidebar-open', open);
      toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
      toggle.setAttribute('aria-label', open ? 'Close staff navigation' : 'Open staff navigation');
      if (backdrop) backdrop.hidden = !open;

      if (open) {
        lastFocused = document.activeElement;
        const firstLink = sidebar.querySelector(focusableSelector);
        if (firstLink) window.requestAnimationFrame(() => firstLink.focus({ preventScroll: true }));
      } else if (lastFocused && typeof lastFocused.focus === 'function') {
        lastFocused.focus({ preventScroll: true });
      }
    };

    toggle.addEventListener('click', () => setOpen(!sidebar.classList.contains('is-open')));
    document.querySelectorAll('[data-sidebar-close]').forEach((closer) => {
      closer.addEventListener('click', () => setOpen(false));
    });

    sidebar.addEventListener('click', (event) => {
      if (event.target.closest('a')) setOpen(false);
    });

    document.addEventListener('keydown', (event) => {
      if (!sidebar.classList.contains('is-open')) return;

      if (event.key === 'Escape') {
        event.preventDefault();
        setOpen(false);
        return;
      }

      if (event.key !== 'Tab') return;
      const focusables = Array.from(sidebar.querySelectorAll(focusableSelector)).filter((element) => element.offsetParent !== null);
      if (!focusables.length) return;
      const first = focusables[0];
      const last = focusables[focusables.length - 1];

      if (event.shiftKey && document.activeElement === first) {
        event.preventDefault();
        last.focus();
      } else if (!event.shiftKey && document.activeElement === last) {
        event.preventDefault();
        first.focus();
      }
    });

    desktopSidebar.addEventListener('change', (event) => {
      if (event.matches) setOpen(false);
    });
  };

  const initMenus = () => {
    const triggers = document.querySelectorAll('[data-menu-trigger]');
    if (!triggers.length) return;

    const motion = window.SpeedFastMotion;

    const closeMenu = (trigger, menu, restoreFocus) => {
      if (!menu || menu.hidden) return;
      trigger.setAttribute('aria-expanded', 'false');
      if (motion && typeof motion.animatePopover === 'function') {
        motion.animatePopover(menu, false);
      } else {
        menu.hidden = true;
      }
      if (restoreFocus) trigger.focus({ preventScroll: true });
    };

    triggers.forEach((trigger) => {
      const menuId = trigger.getAttribute('data-menu-trigger');
      const menu = menuId ? document.getElementById(menuId) : null;
      if (!menu) return;

      trigger.addEventListener('click', () => {
        const willOpen = menu.hidden;
        document.querySelectorAll('[data-menu-trigger]').forEach((other) => {
          if (other === trigger) return;
          const otherMenu = document.getElementById(other.getAttribute('data-menu-trigger') || '');
          closeMenu(other, otherMenu, false);
        });

        trigger.setAttribute('aria-expanded', willOpen ? 'true' : 'false');
        if (motion && typeof motion.animatePopover === 'function') {
          motion.animatePopover(menu, willOpen);
        } else {
          menu.hidden = !willOpen;
        }

        if (willOpen) {
          window.requestAnimationFrame(() => {
            const firstItem = menu.querySelector(focusableSelector);
            if (firstItem) firstItem.focus({ preventScroll: true });
          });
        }
      });

      menu.addEventListener('keydown', (event) => {
        if (event.key === 'Escape') {
          event.preventDefault();
          closeMenu(trigger, menu, true);
        }
      });
    });

    document.addEventListener('click', (event) => {
      triggers.forEach((trigger) => {
        const menu = document.getElementById(trigger.getAttribute('data-menu-trigger') || '');
        if (!menu || menu.hidden) return;
        if (trigger.contains(event.target) || menu.contains(event.target)) return;
        closeMenu(trigger, menu, false);
      });
    });

    document.addEventListener('keydown', (event) => {
      if (event.key !== 'Escape') return;
      triggers.forEach((trigger) => {
        const menu = document.getElementById(trigger.getAttribute('data-menu-trigger') || '');
        if (!menu || menu.hidden) return;
        closeMenu(trigger, menu, true);
      });
    });
  };

  const initPasswordToggles = () => {
    document.querySelectorAll('[data-password-toggle]').forEach((button) => {
      const input = document.getElementById(button.getAttribute('data-password-toggle') || '');
      if (!input) return;

      const showLabel = button.getAttribute('data-label-show') || 'Show';
      const hideLabel = button.getAttribute('data-label-hide') || 'Hide';
      button.setAttribute('aria-pressed', 'false');

      button.addEventListener('click', () => {
        const reveal = input.type === 'password';
        input.type = reveal ? 'text' : 'password';
        button.textContent = reveal ? hideLabel : showLabel;
        button.setAttribute('aria-pressed', reveal ? 'true' : 'false');
        input.focus({ preventScroll: true });
      });
    });
  };

  const initLoadingForms = () => {
    document.querySelectorAll('form[data-loading-overlay]').forEach((form) => {
      form.addEventListener('submit', () => {
        if (!form.checkValidity()) return;

        const overlay = document.querySelector(form.getAttribute('data-loading-overlay') || '');
        if (overlay) {
          overlay.classList.add('is-visible');
          overlay.setAttribute('aria-hidden', 'false');
        }

        const submit = form.querySelector('[type="submit"]');
        if (submit) {
          submit.disabled = true;
          submit.setAttribute('aria-disabled', 'true');
        }
      });
    });
  };

  const initConfirmForms = () => {
    document.querySelectorAll('form[data-confirm]').forEach((form) => {
      form.addEventListener('submit', async (event) => {
        event.preventDefault();
        if (!form.reportValidity()) return;

        const message = form.getAttribute('data-confirm') || 'Continue with this action?';
        const title = form.getAttribute('data-confirm-title') || 'Confirm action';
        const confirmLabel = form.getAttribute('data-confirm-button') || 'Confirm';
        const tone = form.getAttribute('data-confirm-tone') || 'primary';
        let confirmed = false;

        if (window.Swal && typeof window.Swal.fire === 'function') {
          const toneColor = tone === 'danger' ? '#f0657d' : (tone === 'success' ? '#34d399' : '#3b82f6');
          const result = await window.Swal.fire({
            title,
            text: message,
            icon: tone === 'danger' ? 'warning' : 'question',
            showCancelButton: true,
            confirmButtonText: confirmLabel,
            cancelButtonText: 'Cancel',
            confirmButtonColor: toneColor,
            cancelButtonColor: '#64748b',
            reverseButtons: true,
            focusCancel: tone === 'danger',
            customClass: {
              popup: 'sf-swal-popup',
              title: 'sf-swal-title',
              htmlContainer: 'sf-swal-text',
              confirmButton: 'sf-swal-confirm',
              cancelButton: 'sf-swal-cancel',
            },
            buttonsStyling: false,
          });
          confirmed = result.isConfirmed;
        } else {
          confirmed = window.confirm(message);
        }

        if (!confirmed) return;

        const submitter = event.submitter || form.querySelector('[type="submit"]');
        if (submitter) {
          submitter.disabled = true;
          submitter.setAttribute('aria-disabled', 'true');
          submitter.innerHTML = '<span class="sf-btn-spinner" aria-hidden="true"></span>Please wait…';
        }
        form.setAttribute('aria-busy', 'true');
        form.submit();
      });
    });
  };

  const initLogin = () => {
    const form = document.getElementById('loginForm');
    if (!form) return;

    const alertBox = document.getElementById('serverAlert');
    const button = document.getElementById('submitBtn');
    const defaultLabel = button ? button.textContent.trim() : 'Sign in';

    const showAlert = (type, message) => {
      if (!alertBox) return;
      alertBox.hidden = false;
      alertBox.className = 'sf-login-alert ' + type;
      alertBox.setAttribute('role', type === 'error' ? 'alert' : 'status');
      alertBox.textContent = message;
    };

    const hideAlert = () => {
      if (!alertBox) return;
      alertBox.hidden = true;
      alertBox.textContent = '';
    };

    form.addEventListener('submit', async (event) => {
      event.preventDefault();
      hideAlert();

      if (!form.reportValidity()) return;

      if (button) {
        button.disabled = true;
        button.textContent = 'Signing in…';
      }

      try {
        const response = await fetch(form.action, {
          method: 'POST',
          body: new FormData(form),
          credentials: 'same-origin',
          headers: {
            Accept: 'application/json',
            'X-Requested-With': 'XMLHttpRequest',
          },
        });

        let payload = null;
        try {
          payload = await response.json();
        } catch (error) {
          payload = null;
        }

        if (response.ok && payload && payload.success) {
          showAlert('success', 'Login successful. Redirecting…');
          window.location.assign(payload.redirect || '/SPEEDFAST/');
          return;
        }

        const message = (payload && payload.message)
          || (response.status === 429
            ? 'Too many attempts. Please wait a moment and try again.'
            : 'Unable to sign in. Please check your details and try again.');
        showAlert('error', message);
      } catch (error) {
        showAlert('error', 'Unable to reach the sign-in service. Please try again.');
      }

      if (button) {
        button.disabled = false;
        button.textContent = defaultLabel;
      }
    });
  };

  const initSweetAlertMotion = () => {
    if (!window.Swal || window.Swal.__sfMotionHooked) return;
    window.Swal.__sfMotionHooked = true;

    const animateExistingPopup = () => {
      if (reducedMotion.matches || !window.gsap) return;
      const popup = document.querySelector('.swal2-popup.swal2-show');
      if (!popup || popup.dataset.sfMotionAnimated === '1') return;
      popup.dataset.sfMotionAnimated = '1';
      window.gsap.fromTo(popup,
        { autoAlpha: 0, y: 16, scale: 0.97 },
        { autoAlpha: 1, y: 0, scale: 1, duration: 0.32, ease: 'power3.out', clearProps: 'transform,opacity,visibility' }
      );
      const backdrop = document.querySelector('.swal2-backdrop-show');
      if (backdrop) {
        window.gsap.fromTo(backdrop, { opacity: 0 }, { opacity: 1, duration: 0.24, ease: 'power2.out' });
      }
    };

    const observer = new MutationObserver(animateExistingPopup);
    observer.observe(document.body, { childList: true, subtree: true });
    animateExistingPopup();
  };

  onReady(() => {
    initPublicNavigation();
    initStaffSidebar();
    initMenus();
    initPasswordToggles();
    initLoadingForms();
    initConfirmForms();
    initLogin();
    initHeaderScroll();
    initSweetAlertMotion();
  });
})();
