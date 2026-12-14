# SPEEDFAST / RaySirPay

A PHP and MySQL application for managing fiber-internet subscriptions, service applications, monthly billing, payments, receipts, and customer tracking for SpeedFast Bindoy.

## Features

- Public landing, plan, about, application, and tracking pages
- Staff authentication with Admin and Cashier roles
- Customer and service-account management
- Billing schedules, bills, payments, and receipts
- Online checkout support for Stripe, PayMongo, and Xendit
- Signed webhook processing for payment confirmation
- Email and SMS notification services
- Reports for sales, arrears, and audit activity

## Tech stack

- PHP 8.3+
- MySQL 8 / MariaDB with `utf8mb4`
- Apache 2.4 with `mod_rewrite` and `mod_headers`
- Composer for PHP dependencies
- Tailwind CSS 4 for the compiled stylesheet
- PHPMailer for SMTP email

## Requirements

- PHP extensions: `mysqli`, `openssl`, `mbstring`, `curl`, `fileinfo`
- Composer 2
- Node.js 20+ only when rebuilding CSS
- Apache with `AllowOverride All` enabled for the project directory

## Project structure

```text
.
├── app/                 Application config, services, and email templates
├── assets/              Compiled CSS, JavaScript, and images
├── config/              Database, session helpers, payments, migrations
├── handlers/            Form, login, checkout, and webhook endpoints
├── modules/             Admin and cashier screens
├── src/                 Public pages and shared header/footer
├── storage/             Protected runtime data (logs, backups, uploads)
├── index.php            Public entry point
├── change-password.php  Signed-in staff password change
├── config/speedfast_db.sql  Sanitized schema and service catalog
└── .htaccess            Rewrite and security rules
```

## Local setup

1. Clone the repository and enter the project directory.
2. Install PHP dependencies:

   ```bash
   composer install
   ```

3. Copy the environment template:

   ```bash
   copy .env.example .env
   ```

   On Linux/macOS use `cp .env.example .env`.

4. Set the database values in `.env`. For a first local install you can either:
   - import `config/speedfast_db.sql` into MySQL, or
   - set `SF_DB_AUTO_SETUP=1` and let the app create the database on first connection.

5. Create the first administrator. The schema does not seed default accounts.

   Generate a password hash:

   ```bash
   php -r "echo password_hash('replace-with-a-strong-password', PASSWORD_DEFAULT), PHP_EOL;"
   ```

   Then insert the account using your MySQL client:

   ```sql
   INSERT INTO users (full_name, username, password, role, password_changed)
   VALUES ('Administrator', 'admin', '<paste-the-generated-hash>', 'Admin', 1);
   ```

6. Optional: rebuild the stylesheet after changing Tailwind classes.

   ```bash
   npm ci
   npm run build:css
   ```

7. Open `http://localhost/SPEEDFAST/` in the browser.

## Environment variables

Copy `.env.example` to `.env` and fill in real values. Never commit `.env`.

| Variable | Purpose |
|---|---|
| `SPEEDFAST_DB_HOST` | MySQL host |
| `SPEEDFAST_DB_USER` | MySQL user |
| `SPEEDFAST_DB_PASS` | MySQL password |
| `SPEEDFAST_DB_NAME` | Database name |
| `SF_DB_AUTO_SETUP` | Set to `1` only for a first local install; keep `0` in production |
| `SF_APP_URL` | Public base URL used for gateway return URLs and email links |
| `SF_SMS_MODE` | `simulator` for local development |
| `SF_SMTP_*` | SMTP host, port, encryption, username, password, and sender details |
| `SF_STRIPE_*` | Stripe secret key and webhook signing secret |
| `SF_PAYMONGO_*` | PayMongo secret key and webhook signing secret |
| `SF_XENDIT_*` | Xendit secret key, webhook token, and amount unit |

## Database

The sanitized schema lives at `config/speedfast_db.sql`. It contains:

- 12 application tables
- 15 foreign-key constraints
- Public service-plan reference data
- No customer, staff, payment, or transaction rows

For production, import the schema manually and leave `SF_DB_AUTO_SETUP=0`.

## Email and SMS

- Email settings are read from `SF_SMTP_*` in `.env`.
- The local SMS simulator writes notification records to `storage/logs/` and does not send real SMS.
- Keep `storage/` protected by its existing `.htaccess`.

## Payment gateways

Online checkout keys are read from `.env`. See `PAYMENTS.md` for provider-specific setup, webhook URLs, and signature requirements.

Webhook endpoints:

- Stripe: `/handlers/payment_webhook.php?provider=stripe`
- PayMongo: `/handlers/payment_webhook.php?provider=paymongo`
- Xendit: `/handlers/payment_webhook.php?provider=xendit`

Use HTTPS in production and configure the exact webhook URL and signing secret shown by each provider.

## Production deployment

1. Rotate all SMTP, database, and payment credentials before going live.
2. Set `SF_APP_URL` to the public HTTPS URL without a trailing slash.
3. Keep `SF_DB_AUTO_SETUP=0`; import the schema manually.
4. Run:

   ```bash
   composer install --no-dev --optimize-autoloader
   ```

5. Set the web server document root to the project root and confirm `.htaccess` is honored.
6. Configure PHP for production:
   - `display_errors=Off`
   - `display_startup_errors=Off`
   - `log_errors=On`
   - `expose_php=Off`
   - `session.cookie_httponly=1`
   - `session.cookie_secure=1`
   - `session.cookie_samesite=Lax`
   - `session.use_strict_mode=1`
7. Serve the site over HTTPS and confirm the HSTS header is present.
8. Remove local QA artifacts, database backups, and logs from the deployable tree.
9. Sign in with the manually created administrator account and change its password.
10. Configure and test gateway webhooks before accepting live payments.

## Security notes

- No default staff accounts are included in the schema.
- Secrets belong in `.env`, never in source files.
- `config/`, `app/`, `storage/`, `vendor/`, and local tooling directories are blocked from direct web access.
- The application uses prepared statements, CSRF tokens, output encoding, and signed webhook verification.
- The local login throttle is session-based; add a server-side or edge rate limit for public deployments.

## Troubleshooting

- **Configuration error:** confirm all `SPEEDFAST_DB_*` values exist in `.env`.
- **Database connection failed:** verify MySQL is running, the database exists, and `SF_DB_AUTO_SETUP` matches your setup method.
- **Email not sending:** check `SF_SMTP_*` values and whether the mail provider requires an app-specific password.
- **Styles missing:** run `npm ci && npm run build:css`, then hard-refresh the browser.
- **Payment History blank:** confirm you are signed in as Admin or Cashier and that the `payments` table is reachable.

## License

Proprietary. All rights reserved by SpeedFast Bindoy.
