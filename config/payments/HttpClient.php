<?php
/**
 * Small cURL helper used by the gateway adapters.
 * All outbound requests verify TLS and never log credentials.
 */

/**
 * @param array<int, string> $headers
 * @return array{status:int, headers:array<string, string>, body:string}
 */
function sf_http_request(string $method, string $url, array $headers = [], ?string $body = null, int $timeout = 20): array
{
    if (!function_exists('curl_init')) {
        throw new RuntimeException('The cURL extension is required for online payments.');
    }

    $ch = curl_init($url);
    if ($ch === false) {
        throw new RuntimeException('Could not initialize the HTTP client.');
    }

    $requestHeaders = array_merge(['Expect:', 'Accept: application/json'], $headers);

    $options = [
        CURLOPT_CUSTOMREQUEST => strtoupper($method),
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HEADER => true,
        CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_CONNECTTIMEOUT => 10,
        CURLOPT_TIMEOUT => $timeout,
        CURLOPT_HTTPHEADER => $requestHeaders,
        CURLOPT_USERAGENT => 'RaySirPay/1.0',
        CURLOPT_SSL_VERIFYPEER => true,
        CURLOPT_SSL_VERIFYHOST => 2,
        CURLOPT_ENCODING => '',
    ];

    if ($body !== null) {
        $options[CURLOPT_POSTFIELDS] = $body;
    }

    curl_setopt_array($ch, $options);

    $rawResponse = curl_exec($ch);
    if ($rawResponse === false) {
        $error = curl_error($ch);
        curl_close($ch);
        throw new RuntimeException('HTTP request failed: ' . $error);
    }

    $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    $headerSize = (int) curl_getinfo($ch, CURLINFO_HEADER_SIZE);
    curl_close($ch);

    $rawHeaders = substr($rawResponse, 0, $headerSize);
    $responseBody = substr($rawResponse, $headerSize);

    $parsedHeaders = [];
    foreach (preg_split('/\r\n|\n|\r/', $rawHeaders) ?: [] as $line) {
        $separator = strpos($line, ':');
        if ($separator === false) {
            continue;
        }
        $name = strtolower(trim(substr($line, 0, $separator)));
        $value = trim(substr($line, $separator + 1));
        if ($name !== '') {
            $parsedHeaders[$name] = $value;
        }
    }

    return [
        'status' => $status,
        'headers' => $parsedHeaders,
        'body' => $responseBody,
    ];
}

/**
 * Decode a JSON object response, failing loudly on malformed payloads.
 *
 * @return array<string, mixed>
 */
function sf_http_json_decode(string $body, string $context): array
{
    try {
        $decoded = json_decode($body, true, 512, JSON_THROW_ON_ERROR);
    } catch (JsonException $e) {
        throw new RuntimeException($context . ' returned invalid JSON.');
    }

    if (!is_array($decoded)) {
        throw new RuntimeException($context . ' returned an unexpected response.');
    }

    return $decoded;
}

/**
 * Extract a short, safe error detail from an API error response.
 *
 * @param array{status:int, headers:array<string, string>, body:string} $response
 */
function sf_http_error_detail(array $response): string
{
    $decoded = json_decode($response['body'], true);
    $detail = '';

    if (is_array($decoded)) {
        if (isset($decoded['error']['message']) && is_string($decoded['error']['message'])) {
            $detail = $decoded['error']['message'];
        } elseif (isset($decoded['errors'][0]['detail']) && is_string($decoded['errors'][0]['detail'])) {
            $detail = $decoded['errors'][0]['detail'];
        } elseif (isset($decoded['errors'][0]['message']) && is_string($decoded['errors'][0]['message'])) {
            $detail = $decoded['errors'][0]['message'];
        } elseif (isset($decoded['message']) && is_string($decoded['message'])) {
            $detail = $decoded['message'];
        }
    }

    if ($detail === '') {
        return 'HTTP ' . (int) $response['status'];
    }

    $detail = preg_replace('/\s+/', ' ', trim($detail)) ?? '';
    return substr($detail, 0, 300);
}

/**
 * Build a Basic Authorization header value.
 */
function sf_http_basic_auth(string $username, string $password = ''): string
{
    return 'Authorization: Basic ' . base64_encode($username . ':' . $password);
}
