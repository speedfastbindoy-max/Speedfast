<?php
/**
 * Load the complete online payment library.
 *
 * This directory is intentionally under config/ so the existing .htaccess
 * rule blocks direct web access to it.
 */

require_once __DIR__ . '/HttpClient.php';
require_once __DIR__ . '/PaymentGatewayInterface.php';
require_once __DIR__ . '/StripeGateway.php';
require_once __DIR__ . '/PayMongoGateway.php';
require_once __DIR__ . '/XenditGateway.php';
require_once __DIR__ . '/GatewayRegistry.php';
require_once __DIR__ . '/CheckoutStatus.php';
require_once __DIR__ . '/PaymentService.php';
require_once __DIR__ . '/WebhookProcessor.php';
