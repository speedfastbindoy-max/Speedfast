<?php
/**
 * Gateway configuration and factory.
 *
 * Secrets are read from environment variables loaded from .env.
 * Never commit real keys.
 */

require_once __DIR__ . '/../env.php';
require_once __DIR__ . '/HttpClient.php';
require_once __DIR__ . '/PaymentGatewayInterface.php';
require_once __DIR__ . '/StripeGateway.php';
require_once __DIR__ . '/PayMongoGateway.php';
require_once __DIR__ . '/XenditGateway.php';

function sf_payment_env(string $key): string
{
    $value = getenv($key);
    return is_string($value) ? trim($value) : '';
}

/**
 * Absolute public base URL, used for gateway return URLs and webhook examples.
 */
function sf_app_url(): string
{
    $configured = sf_payment_env('SF_APP_URL');
    if ($configured !== '') {
        return rtrim($configured, '/');
    }

    $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
    $host = isset($_SERVER['HTTP_HOST']) && is_string($_SERVER['HTTP_HOST'])
        ? $_SERVER['HTTP_HOST']
        : 'localhost';

    return $scheme . '://' . $host . '/SPEEDFAST';
}

/**
 * @return array<string, array{label:string, factory:callable}>
 */
function sf_gateway_registry(): array
{
    return [
        'stripe' => [
            'label' => 'Stripe',
            'factory' => static function (): SFPaymentGateway {
                return new SFStripeGateway(
                    sf_payment_env('SF_STRIPE_SECRET_KEY'),
                    sf_payment_env('SF_STRIPE_WEBHOOK_SECRET'),
                    sf_payment_env('SF_STRIPE_API_BASE') ?: 'https://api.stripe.com'
                );
            },
        ],
        'paymongo' => [
            'label' => 'PayMongo',
            'factory' => static function (): SFPaymentGateway {
                $methods = sf_payment_env('SF_PAYMONGO_PAYMENT_METHODS');
                $methodList = $methods !== ''
                    ? array_map('trim', explode(',', $methods))
                    : ['card', 'gcash', 'paymaya', 'qrph'];

                return new SFPayMongoGateway(
                    sf_payment_env('SF_PAYMONGO_SECRET_KEY'),
                    sf_payment_env('SF_PAYMONGO_WEBHOOK_SECRET'),
                    $methodList,
                    sf_payment_env('SF_PAYMONGO_API_BASE') ?: 'https://api.paymongo.com'
                );
            },
        ],
        'xendit' => [
            'label' => 'Xendit',
            'factory' => static function (): SFPaymentGateway {
                return new SFXenditGateway(
                    sf_payment_env('SF_XENDIT_SECRET_KEY'),
                    sf_payment_env('SF_XENDIT_WEBHOOK_TOKEN'),
                    sf_payment_env('SF_XENDIT_AMOUNT_UNIT'),
                    sf_payment_env('SF_XENDIT_API_BASE') ?: 'https://api.xendit.co'
                );
            },
        ],
    ];
}

function sf_gateway(string $provider): SFPaymentGateway
{
    static $cache = [];

    $key = strtolower(trim($provider));
    $registry = sf_gateway_registry();
    if (!isset($registry[$key])) {
        throw new InvalidArgumentException('Unknown payment provider.');
    }

    if (!isset($cache[$key])) {
        $cache[$key] = ($registry[$key]['factory'])();
    }

    return $cache[$key];
}

/**
 * Only providers with both API and webhook credentials are offered to staff.
 *
 * @return array<string, string> provider key => display label
 */
function sf_available_gateways(): array
{
    $available = [];
    foreach (sf_gateway_registry() as $key => $meta) {
        try {
            $gateway = sf_gateway($key);
            if ($gateway->isConfigured()) {
                $available[$key] = $gateway->label();
            }
        } catch (Throwable $e) {
            error_log('[RaySirPay payments] Could not initialize ' . $key . ': ' . $e->getMessage());
        }
    }
    return $available;
}

function sf_gateway_label(string $provider): string
{
    $provider = strtolower(trim($provider));
    $registry = sf_gateway_registry();
    return $registry[$provider]['label'] ?? ucfirst($provider);
}

function sf_payment_webhook_url(string $provider): string
{
    return sf_app_url() . '/handlers/payment_webhook.php?provider=' . rawurlencode($provider);
}
