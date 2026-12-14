<?php
/**
 * Contract implemented by every hosted-checkout payment provider.
 *
 * Adapters only translate between this application and the provider.
 * Business rules (bill balances, receipts, audit logs) live in
 * config/payments/PaymentService.php.
 */
interface SFPaymentGateway
{
    public function provider(): string;

    public function label(): string;

    /**
     * A gateway is only offered when both API and webhook verification
     * credentials are present, so a link can never be created that we
     * cannot later confirm.
     */
    public function isConfigured(): bool;

    /**
     * Create a hosted checkout page for a bill.
     *
     * @param array{
     *   bill_id:int,
     *   reference:string,
     *   amount_cents:int,
     *   currency:string,
     *   description:string,
     *   customer_name:string,
     *   customer_email:string,
     *   account_number:string
     * } $checkout
     * @return array{session_id:string, checkout_url:string, expires_at:?string}
     */
    public function createCheckout(array $checkout): array;

    /**
     * Best-effort remote cancellation of an unpaid hosted checkout.
     */
    public function expireCheckout(string $sessionId): void;

    /**
     * Verify a webhook request before its payload is trusted.
     *
     * @param array<string, string> $headers Lowercase header names.
     */
    public function verifyWebhook(string $rawBody, array $headers): bool;

    /**
     * Translate a trusted provider webhook into a normalized event.
     *
     * kind is one of: paid, failed, expired, ignored.
     *
     * @param array<string, string> $headers Lowercase header names.
     * @return array{
     *   event_id:string,
     *   event_name:string,
     *   kind:string,
     *   checkout_reference:?string,
     *   session_id:?string,
     *   transaction_id:?string,
     *   amount_cents:?int,
     *   currency:?string,
     *   paid_at:?string,
     *   livemode:?bool
     * }
     */
    public function parseWebhook(string $rawBody, array $headers): array;
}
