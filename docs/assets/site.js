/*
 * SPEEDFAST static-site behaviour (GitHub Pages).
 *
 * GitHub Pages cannot run PHP/MySQL, so applications submitted here are
 * delivered to the SpeedFast team by email:
 *   1. If APPLICATION_ENDPOINT is set below, the form POSTs JSON there
 *      (e.g. a FormSubmit/Formspree URL or a Google Apps Script web app).
 *   2. Otherwise it falls back to a pre-filled email to SUPPORT_EMAIL
 *      (opens the visitor's mail app — they just press Send), and a copy
 *      of the application is saved in this browser so the visitor can
 *      use the Track page on the same device.
 * To enable direct submission, activate FormSubmit for the support inbox
 * (one confirmation email) and set APPLICATION_ENDPOINT to
 * "https://formsubmit.co/ajax/" + SUPPORT_EMAIL, or paste any endpoint
 * that accepts a JSON POST. No other code changes are needed.
 */
(function () {
  'use strict';

  var APPLICATION_ENDPOINT = '';
  var SUPPORT_EMAIL = 'speedfastbindoy@gmail.com';
  var STORAGE_KEY = 'sf_static_applications_v1';

  document.documentElement.classList.add('js');

  /* Mobile navigation */
  var toggle = document.querySelector('[data-nav-toggle]');
  var nav = document.getElementById('siteNav');
  if (toggle && nav) {
    toggle.addEventListener('click', function () {
      var open = nav.classList.toggle('open');
      toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
    });
    nav.addEventListener('click', function (event) {
      if (event.target.closest('a')) {
        nav.classList.remove('open');
        toggle.setAttribute('aria-expanded', 'false');
      }
    });
  }

  /* Scroll reveals (skipped entirely for reduced motion) */
  var reduced = window.matchMedia('(prefers-reduced-motion: reduce)');
  var revealNodes = document.querySelectorAll('.rv');
  if (!reduced.matches && 'IntersectionObserver' in window && revealNodes.length) {
    var io = new IntersectionObserver(function (entries) {
      entries.forEach(function (entry) {
        if (entry.isIntersecting) {
          entry.target.classList.add('in');
          io.unobserve(entry.target);
        }
      });
    }, { threshold: 0.12, rootMargin: '0px 0px -6% 0px' });
    revealNodes.forEach(function (node) { io.observe(node); });
  } else {
    revealNodes.forEach(function (node) { node.classList.add('in'); });
  }

  function loadApplications() {
    try {
      var raw = window.localStorage.getItem(STORAGE_KEY);
      var parsed = raw ? JSON.parse(raw) : [];
      return Array.isArray(parsed) ? parsed : [];
    } catch (error) {
      return [];
    }
  }

  function saveApplication(application) {
    try {
      var list = loadApplications();
      list.push(application);
      window.localStorage.setItem(STORAGE_KEY, JSON.stringify(list.slice(-20)));
    } catch (error) { /* storage unavailable (private mode): email path still works */ }
  }

  function makeReference() {
    var digits = String(Math.floor(Math.random() * 90000) + 10000);
    return 'ACC-' + new Date().getFullYear() + '-' + digits;
  }

  function planLabel(input) {
    if (!input) return 'Not selected';
    var wrap = input.closest('.plan-opt');
    if (!wrap) return input.value;
    var name = wrap.querySelector('strong');
    var price = wrap.querySelector('em');
    return (name ? name.textContent.trim() + ' ' : '') + (price ? price.textContent.trim() : '');
  }

  /* ---- Apply form ---- */
  var form = document.getElementById('applyForm');
  if (form) {
    var birthdate = document.getElementById('birthdate');
    if (birthdate) birthdate.max = new Date().toISOString().slice(0, 10);

    /* Pre-select a plan from homepage links: apply.html?plan=connected */
    var requested = new URLSearchParams(window.location.search).get('plan');
    if (requested) {
      var radio = form.querySelector('input[name="service_plan"][value="' + requested + '"]');
      if (radio) radio.checked = true;
    }

    form.addEventListener('submit', function (event) {
      event.preventDefault();
      if (!form.reportValidity()) return;

      var data = new FormData(form);
      var planInput = form.querySelector('input[name="service_plan"]:checked');
      var application = {
        reference: makeReference(),
        full_name: (data.get('full_name') || '').toString().trim(),
        contact_no: (data.get('contact_no') || '').toString().trim(),
        email: (data.get('email') || '').toString().trim(),
        birthdate: (data.get('birthdate') || '').toString(),
        address: (data.get('address') || '').toString().trim(),
        plan: planLabel(planInput),
        plan_value: planInput ? planInput.value : '',
        submitted_at: new Date().toISOString(),
        status: 'Received — awaiting administrator review'
      };
      saveApplication(application);

      var summary = [
        'SPEEDFAST service application',
        'Reference: ' + application.reference,
        '',
        'Full name: ' + application.full_name,
        'Contact number: ' + application.contact_no,
        'Email: ' + application.email,
        'Birthdate: ' + application.birthdate,
        'Installation address: ' + application.address,
        'Monthly plan: ' + application.plan
      ].join('\n');

      var subject = 'Service application ' + application.reference + ' — ' + application.plan;
      var mailto = 'mailto:' + SUPPORT_EMAIL +
        '?subject=' + encodeURIComponent(subject) +
        '&body=' + encodeURIComponent(summary + '\n\nSubmitted from the SpeedFast website.');

      var done = document.getElementById('applyDone');
      var refOut = document.getElementById('doneReference');
      var emailBtn = document.getElementById('sendEmailBtn');
      var copyBtn = document.getElementById('copyBtn');
      var sentNote = document.getElementById('sentNote');

      if (refOut) refOut.textContent = application.reference;
      if (emailBtn) emailBtn.setAttribute('href', mailto);
      if (copyBtn) {
        copyBtn.addEventListener('click', function () {
          function fallbackCopy() {
            var area = document.createElement('textarea');
            area.value = summary;
            document.body.appendChild(area);
            area.select();
            try { document.execCommand('copy'); } catch (error) { /* manual copy still possible from the email */ }
            document.body.removeChild(area);
          }
          if (navigator.clipboard && window.isSecureContext) {
            navigator.clipboard.writeText(summary).catch(fallbackCopy);
          } else {
            fallbackCopy();
          }
          copyBtn.textContent = 'Copied ✓';
          window.setTimeout(function () { copyBtn.textContent = 'Copy application details'; }, 1800);
        });
      }

      form.hidden = true;
      if (done) {
        done.hidden = false;
        done.scrollIntoView({ behavior: reduced.matches ? 'auto' : 'smooth', block: 'start' });
      }

      /* Direct submission when an endpoint is configured; any failure
         simply leaves the email button as the delivery path. */
      if (APPLICATION_ENDPOINT && window.fetch) {
        var controller = ('AbortController' in window) ? new AbortController() : null;
        var timer = controller ? window.setTimeout(function () { controller.abort(); }, 9000) : null;
        window.fetch(APPLICATION_ENDPOINT, {
          method: 'POST',
          headers: { 'Content-Type': 'application/json', Accept: 'application/json' },
          body: JSON.stringify(application),
          signal: controller ? controller.signal : undefined
        }).then(function (response) {
          if (timer) window.clearTimeout(timer);
          if (response.ok && sentNote) {
            sentNote.textContent = 'Your application was sent to SpeedFast. Please keep your reference number above.';
            if (emailBtn) emailBtn.hidden = true;
            if (copyBtn) copyBtn.hidden = true;
          }
        }).catch(function () {
          if (timer) window.clearTimeout(timer);
        });
      }
    });
  }

  /* ---- Track form (this-device copies only) ---- */
  var trackForm = document.getElementById('trackForm');
  if (trackForm) {
    trackForm.addEventListener('submit', function (event) {
      event.preventDefault();
      var ref = (document.getElementById('reference').value || '').trim().toUpperCase();
      var email = (document.getElementById('track_email').value || '').trim().toLowerCase();
      var result = document.getElementById('trackResult');
      var notFound = document.getElementById('trackNotFound');
      var match = loadApplications().filter(function (item) {
        return item.reference.toUpperCase() === ref && item.email.toLowerCase() === email;
      })[0];

      if (result) result.hidden = !match;
      if (notFound) notFound.hidden = !!match;
      if (match && result) {
        result.querySelector('[data-ref]').textContent = match.reference;
        result.querySelector('[data-plan]').textContent = match.plan;
        result.querySelector('[data-submitted]').textContent =
          new Date(match.submitted_at).toLocaleString('en-PH', { dateStyle: 'medium', timeStyle: 'short' });
        result.querySelector('[data-name]').textContent = match.full_name;
      }
      if (match && result) result.scrollIntoView({ behavior: reduced.matches ? 'auto' : 'smooth', block: 'nearest' });
    });

    /* Prefill from ?reference= links (e.g. after applying) */
    var prefill = new URLSearchParams(window.location.search).get('reference');
    if (prefill) document.getElementById('reference').value = prefill.toUpperCase();
  }
})();
