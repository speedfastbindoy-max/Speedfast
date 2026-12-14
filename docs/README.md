# SPEEDFAST static site (GitHub Pages)

This folder is a self-contained static version of the public SPEEDFAST
site, made for GitHub Pages. It contains only presentation pages —
`index.html`, `apply.html`, and `track.html` — plus its own CSS/JS/images
under `assets/`. The full PHP/MySQL application (login, billing, payments,
admin) cannot run on GitHub Pages and must be deployed to PHP hosting.

## Publishing on GitHub Pages

1. Push this repository to GitHub.
2. In the repo: **Settings → Pages → Build and deployment → Source:
   Deploy from a branch**.
3. Select branch `main` and folder **`/docs`**, then save.
4. Your site will be at `https://<owner>.github.io/<repo>/`.

Do **not** publish from the repository root: Pages would then serve the
PHP source files as downloads (`.htaccess` rules do not apply on Pages),
and there is no `index.html` at the root for it to show.
Do **not** add an `index.html` to the repo root either — on Apache/PHP
hosting it would shadow `index.php`.

## How applications work on the static site

GitHub Pages cannot accept form submissions to a database, so the apply
form in `apply.html` delivers applications by email:

1. The visitor completes the form and gets a reference number
   (`ACC-<year>-<5 digits>`, same format as the PHP system).
2. The form prepares a pre-filled email to
   `speedfastbindoy@gmail.com` — the visitor just presses **Send** in
   their own mail app. A copy of the details can also be copied manually.
3. The application is also saved in the visitor's browser
   (`localStorage`) so `track.html` can show it on the same device.

### Optional: direct form submission (no email step)

To have applications post straight to a form service instead of opening
the visitor's mail app:

1. Create/activate the endpoint, for example:
   - **FormSubmit:** email `speedfastbindoy@gmail.com` once to activate
     it, then the endpoint is
     `https://formsubmit.co/ajax/speedfastbindoy@gmail.com`, or
   - **Formspree / a Google Apps Script web app** that accepts a JSON POST.
2. In `docs/assets/site.js`, set `APPLICATION_ENDPOINT` to that URL.
3. On a successful submission the form shows "sent" and hides the email
   button automatically. If the endpoint fails or is unreachable, the
   email button remains as the fallback.

SpeedFast staff then process emailed applications as usual: review,
contact the applicant, and create the real account in the PHP system.
Submitting an application never activates service by itself.

## Plans shown

Only the current plans are offered: **Fiber Internet 900 (₱900/month)**
and **Postpaid Plan 1100 (₱1,100/month)**. The retired ₱700 plan remains
in the PHP database only so existing accounts and billing history stay
intact; it is no longer offered to new applicants anywhere (PHP loader,
seed SQL, and this static site).
