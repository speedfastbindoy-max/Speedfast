(() => {
  'use strict';

  const onReady = (callback) => {
    if (document.readyState === 'loading') {
      document.addEventListener('DOMContentLoaded', callback, { once: true });
    } else {
      callback();
    }
  };

  const reducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)');

  const initHeaderScroll = () => {
    const header = document.querySelector('.sf-navbar');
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

  const initScrollReveal = () => {
    const items = Array.from(document.querySelectorAll('.sf-reveal'));
    if (!items.length) return;

    const clearReveal = (element) => {
      Array.from(element.classList)
        .filter((name) => name === 'is-visible' || name.startsWith('sf-reveal'))
        .forEach((name) => element.classList.remove(name));
    };

    const reveal = (element) => {
      element.classList.add('is-visible');

      const styles = window.getComputedStyle(element);
      const delay = (Number.parseFloat(styles.transitionDelay) || 0) * 1000;
      const duration = (Number.parseFloat(styles.transitionDuration) || 0) * 1000;

      window.setTimeout(() => clearReveal(element), delay + duration + 140);
    };

    if (reducedMotion.matches) {
      items.forEach(clearReveal);
      return;
    }

    if (!('IntersectionObserver' in window)) {
      items.forEach(reveal);
      return;
    }

    const observer = new IntersectionObserver((entries) => {
      entries.forEach((entry) => {
        if (!entry.isIntersecting) return;
        observer.unobserve(entry.target);
        reveal(entry.target);
      });
    }, {
      threshold: 0.1,
      rootMargin: '0px 0px -40px 0px',
    });

    items.forEach((element) => observer.observe(element));

    document.addEventListener('focusin', (event) => {
      const item = event.target.closest('.sf-reveal');
      if (!item || item.classList.contains('is-visible')) return;
      observer.unobserve(item);
      reveal(item);
    });
  };

  const initNavigation = () => {
    const toggle = document.querySelector('[data-nav-toggle]');
    const nav = document.getElementById('sfNav');
    if (!toggle || !nav) return;

    const setOpen = (open) => {
      nav.classList.toggle('is-open', open);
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
          const toneColor = tone === 'danger' ? '#c7374f' : (tone === 'success' ? '#16865e' : '#2867ee');
          const result = await window.Swal.fire({
            title,
            text: message,
            icon: tone === 'danger' ? 'warning' : 'question',
            showCancelButton: true,
            confirmButtonText: confirmLabel,
            cancelButtonText: 'Cancel',
            confirmButtonColor: toneColor,
            cancelButtonColor: '#687891',
            reverseButtons: true,
            focusCancel: tone === 'danger',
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

  onReady(() => {
    initNavigation();
    initPasswordToggles();
    initLoadingForms();
    initConfirmForms();
    initLogin();
    initHeaderScroll();
    initScrollReveal();
  });
})();
