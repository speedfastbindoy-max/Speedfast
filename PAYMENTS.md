# Online payments

SpeedFast / RaySirPay keeps manual cashiering as the primary flow and adds
gateway-agnostic hosted checkout links on top of it. No gateway is required at
deploy time: only providers with API and webhook credentials appear in the
staff UI.

## What exists today

- Manual payment form (Cash, Bank Transfer, GCash QR Ph, Maya QR Ph) with an
  optional reference number.
- Hosted payment-link creation from an existing bill, with partial amounts
  allowed up to the outstanding balance.
- Stripe, PayMongo (v2 Checkout Sessions), and Xendit (Payment Sessions in
  `PAYMENT_LINK` mode) adapters behind one interface.
- Verified webhooks as the source of truth. The public return page and status
  endpoint only read local status and never mark a payment as paid.
- Idempotent event storage in `payment_events` (unique `provider` +
  `provider_event_id`) and a unique `(gateway, gateway_txn_id)` index on
  `payments`.
- Shared payment recording in `config/payments/PaymentService.php`, used by both
  manual cashiering and webhook processing. It updates the bill, receipt,
  online checkout, and audit log in one transaction.
- Checkout statuses: `pending`, `paid`, `failed`, `expired`, `cancelled`,
  `review`. `review` is used for amount/currency mismatches, overpayments, and
  other cases that need staff attention.

## Files

```
config/migrations/20261210_online_payments.php  idempotent schema migration
config/payments/
  bootstrap.php                loads the payment library
  HttpClient.php               cURL helper with TLS verification
  PaymentGatewayInterface.php  provider contract
  GatewayRegistry.php          env config, factory, webhook URL helper
  StripeGateway.php            Stripe Checkout adapter
  PayMongoGateway.php          PayMongo v2 Checkout adapter
  XenditGateway.php            Xendit Payment Sessions adapter
  PaymentService.php           sf_record_payment(), receipt/audit/bill logic
  CheckoutStatus.php           shared status labels and public projection
  WebhookProcessor.php         verified event ingestion and reconciliation
handlers/checkout_create.php   staff creates a hosted link
handlers/checkout_cancel.php   staff cancels an unpaid link
handlers/checkout_return.php   public return page (generic status only)
handlers/checkout_status.php   public JSON status endpoint
handlers/payment_webhook.php   gateway webhook endpoint
modules/payments/checkouts.php staff checkout ledger
```

Gateway code lives under `config/`, which the existing `.htaccess` blocks from
web access.

## Setup

1. Apply the migration from the project root:

   ```powershell
   php config/migrations/20261210_online_payments.php
   ```

   It is safe to run repeatedly. It adds the new `payments` columns, indexes,
   and foreign key, and creates `online_checkouts` and `payment_events`.

2. Copy the payment variables from `.env.example` into `.env` and fill in the
   keys for the provider(s) you want to offer.

3. Set `SF_APP_URL` to the absolute public base URL, without a trailing slash.
   Production examples:

   ```dotenv
   SF_APP_URL=https://pay.speedfast.example
   ```

   Local examples:

   ```dotenv
   SF_APP_URL=http://localhost/SPEEDFAST
   ```

   PayMongo and Xendit require HTTPS return URLs in production. Stripe also
   expects publicly reachable return URLs for a live integration. Use a tunnel
   (for example ngrok or Cloudflare Tunnel) or a staging host while testing.

4. Open **Online Checkouts** in the staff navigation. The provider dropdown on
   the Process Payment page only lists providers that have both API and webhook
   credentials configured.

## Webhook endpoints

Register the URL for each provider you enable:

| Provider | Webhook URL | Verification | Events used |
| --- | --- | --- | --- |
| Stripe | `/SPEEDFAST/handlers/payment_webhook.php?provider=stripe` | `Stripe-Signature` HMAC-SHA256 over `timestamp.payload`, 5-minute tolerance | `checkout.session.completed`, `checkout.session.async_payment_succeeded`, `checkout.session.async_payment_failed`, `checkout.session.expired` |
| PayMongo | `/SPEEDFAST/handlers/payment_webhook.php?provider=paymongo` | `Paymongo-Signature` HMAC-SHA256 over `timestamp.payload` | `checkout_session.payment.paid` (other event types are stored and ignored safely) |
| Xendit | `/SPEEDFAST/handlers/payment_webhook.php?provider=xendit` | `x-callback-token` (or matching Basic-auth token) | `payment_session.completed`, `payment_session.expired` |

The Admin-only **Webhook endpoints for gateway setup** section on the Online
Checkouts page shows the exact URLs for the providers that are configured.

Important:

- A payment is only recorded after a valid signature/token is verified.
- Duplicate deliveries return `200` without creating another payment.
- Unknown references are stored as ignored events and still return `200` so
  providers do not retry forever.
- Transient processing failures return `5xx` so the provider retries.

## Provider notes

### Stripe

- API: `POST /v1/checkout/sessions`, `expires_at` is one hour from creation.
- Expiry: `POST /v1/checkout/sessions/{id}/expire`.
- Amounts are sent in cents.
- Use the signing secret for the exact webhook endpoint you registered.

### PayMongo

- API: `POST /v2/checkout_sessions` with Basic auth (`secret_key:`).
- Expiry: `POST /v1/checkout_sessions/{id}/expire`.
- Amounts are sent in cents. Line-item currency is `PHP`.
- `SF_PAYMONGO_PAYMENT_METHODS` defaults to `card,gcash,paymaya,qrph`.
- PayMongo does not send a checkout-expiry webhook. The app marks stale pending
  checkouts as `expired` locally (on Online Checkouts, the public return page,
  and the status endpoint). A late payment webhook still records the payment if
  the customer completes an expired link.

### Xendit

- API: `POST /sessions` with `session_type: PAY` and `mode: PAYMENT_LINK`.
- Cancel: `POST /sessions/{id}/cancel`.
- `expires_at` must be at least 10 minutes in the future; the adapter uses 24
  hours.
- Webhooks have no native event ID, so the adapter derives a deterministic
  synthetic ID from event name, session ID, updated timestamp, and status.
- **Amount unit is intentionally gated.** Set `SF_XENDIT_AMOUNT_UNIT` to
  `minor` (cents) or `major` (pesos) only after confirming the value in the
  Xendit sandbox. Until then, Xendit is not offered to staff.

## Reconciliation rules

- `sf_record_payment()` locks the bill and payment row, sums existing payments,
  and updates the bill balance exactly like manual cashiering.
- The online amount is compared with the checkout amount. A mismatch (or a
  currency mismatch) moves the checkout to `review` and does not record a
  payment automatically.
- If an online payment exceeds the remaining balance, only the outstanding
  balance is recorded and the checkout is marked `review` with a note for a
  refund or credit.
- If the bill was already fully paid before the online payment arrived, the
  checkout is marked `review` instead of creating an overpayment.
- A second distinct payment transaction on the same checkout is also flagged
  for review instead of being silently discarded.

## Manual testing

1. Run the migration and configure one provider with sandbox credentials.
2. Sign in as Admin or Cashier, search for an unpaid bill, and create a payment
   link from the online panel.
3. Open the hosted checkout and complete a sandbox payment.
4. Confirm the webhook arrives (gateway dashboard or local request log), the
   checkout becomes `Paid`, the bill balance updates, and a receipt appears in
   Payment History.

For local signature testing, generate a request with the provider's documented
signature scheme and post it to the webhook URL with the matching secret in
`.env`. Never use live keys for local tests.

## Security notes

- Secrets are read from `.env` only. `.env`, `config/`, and SQL/Markdown files
  are blocked from web access by `.htaccess`.
- All gateway requests verify TLS certificates.
- Webhook payloads are stored for audit but are never trusted before signature
  verification.
- `audit_log.user_id` is `NOT NULL`; webhook processing uses the checkout
  creator or an Admin fallback.
- The public return page and status endpoint expose only generic status, the
  payment reference, and the provider label. They do not expose amount, bill,
  customer, or gateway transaction data.
- Staff should share only the hosted checkout URL. Never collect card details
  through chat, email, or the application itself.

## Linting

```powershell
php -l config/payments/HttpClient.php
php -l config/payments/PaymentGatewayInterface.php
php -l config/payments/StripeGateway.php
php -l config/payments/PayMongoGateway.php
php -l config/payments/XenditGateway.php
php -l config/payments/GatewayRegistry.php
php -l config/payments/CheckoutStatus.php
php -l config/payments/PaymentService.php
php -l config/payments/WebhookProcessor.php
php -l handlers/checkout_create.php
php -l handlers/checkout_cancel.php
php -l handlers/checkout_return.php
php -l handlers/checkout_status.php
php -l handlers/payment_webhook.php
php -l modules/payments/checkouts.php
```
