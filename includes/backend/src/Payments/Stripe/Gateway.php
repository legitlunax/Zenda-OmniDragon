<?php
declare(strict_types=1);
namespace WebEngine\Backend\Payments\Stripe;

/** Hosted, one-time Checkout. No card details enter the CMS. */
final class Gateway
{
    public static function ready(array $config): bool
    {
        $mode = !empty($config['stripe_test_mode']) ? 'test' : 'live';
        return !empty($config['gateways']['stripe'])
            && is_string($config['stripe_secret_key'] ?? null)
            && preg_match('/\Ask_'.$mode.'_[A-Za-z0-9]+\z/D', $config['stripe_secret_key']) === 1
            && is_string($config['stripe_webhook_secret'] ?? null)
            && preg_match('/\Awhsec_[A-Za-z0-9]+\z/D', $config['stripe_webhook_secret']) === 1;
    }

    /** Explicit store currencies: reject unsupported exponents instead of rounding a different price. */
    public static function minor($price, string $currency): int
    {
        $currency = strtoupper($currency);
        if (!in_array($currency, ['USD','ARS','EUR','BRL','MXN','CLP','COP','PEN','UYU','GBP','CAD','AUD'], true)) {
            throw new \DomainException('This store currency is not supported by Stripe checkout.');
        }
        if (!is_string($price) && !is_int($price) && !is_float($price)) throw new \DomainException('Invalid Stripe price.');
        $value = (string)$price;
        if (!preg_match('/\A([0-9]{1,8})(?:\.([0-9]{1,2}))?\z/D', $value, $parts)) throw new \DomainException('Invalid Stripe price.');
        $fraction = str_pad($parts[2] ?? '', 2, '0');
        if ($currency === 'CLP' && $fraction !== '00') throw new \DomainException('Stripe CLP prices must be whole pesos.');
        $amount = (int)$parts[1] * ($currency === 'CLP' ? 1 : 100) + ($currency === 'CLP' ? 0 : (int)$fraction);
        if ($amount < 1 || $amount > 99999999) throw new \DomainException('Stripe price is outside the supported range.');
        return $amount;
    }

    public static function binding(array $session): string
    {
        if (!is_bool($session['livemode'] ?? null) || !is_string($session['id'] ?? null)
            || !preg_match('/\Acs_'.($session['livemode'] ? 'live' : 'test').'_[A-Za-z0-9]{1,200}\z/D', $session['id'])) {
            throw new \DomainException('Invalid Stripe session identity.');
        }
        $binding = ($session['livemode'] ? 'live:' : 'test:').$session['id'];
        if (strlen($binding) > 100) throw new \DomainException('Stripe session exceeds the store transaction reference capacity.');
        return $binding;
    }

    public static function validateSession(array $session, array $order, bool $testMode, bool $paid = true): string
    {
        $binding = self::binding($session);
        if (($session['object'] ?? null) !== 'checkout.session' || ($session['mode'] ?? null) !== 'payment'
            || $session['livemode'] !== !$testMode || ($order['gateway'] ?? null) !== 'stripe'
            || ($session['client_reference_id'] ?? null) !== ($order['order_token'] ?? null)
            || ($session['metadata']['webengine_order'] ?? null) !== ($order['order_token'] ?? null)
            || !is_int($session['amount_total'] ?? null)
            || $session['amount_total'] !== self::minor($order['price'], (string)$order['currency'])
            || ($session['currency'] ?? null) !== strtolower((string)$order['currency'])
            || ($paid && (($session['status'] ?? null) !== 'complete' || ($session['payment_status'] ?? null) !== 'paid'
                || !is_string($session['payment_intent'] ?? null) || !preg_match('/\Api_[A-Za-z0-9]+\z/D', $session['payment_intent'])))) {
            throw new \DomainException('Stripe payment does not match the saved purchase.');
        }
        return $binding;
    }

    /** Verify exact raw bytes before JSON parsing, runtime boot, or database access. */
    public static function event(string $body, string $signature, string $secret, bool $testMode, ?int $now = null): array
    {
        if (strlen($body) > 1048576 || strlen($signature) > 4096 || !preg_match('/\Awhsec_[A-Za-z0-9]+\z/D', $secret)) throw new \DomainException('Invalid Stripe signature.');
        $timestamp = null; $signatures = [];
        foreach (explode(',', $signature) as $part) {
            $pair = explode('=', trim($part), 2);
            if (count($pair) !== 2) continue;
            if ($pair[0] === 't') {
                if ($timestamp !== null || !preg_match('/\A[0-9]{1,12}\z/D', $pair[1])) throw new \DomainException('Invalid Stripe signature.');
                $timestamp = $pair[1];
            }
            if ($pair[0] === 'v1' && preg_match('/\A[a-f0-9]{64}\z/D', $pair[1])) $signatures[] = $pair[1];
        }
        if ($timestamp === null || abs(($now ?? time()) - (int)$timestamp) > 300) throw new \DomainException('Expired Stripe signature.');
        $expected = hash_hmac('sha256', $timestamp.'.'.$body, $secret);
        $valid = false;
        foreach ($signatures as $candidate) $valid = hash_equals($expected, $candidate) || $valid;
        if (!$valid) throw new \DomainException('Invalid Stripe signature.');
        try { $event = json_decode($body, true, 64, JSON_THROW_ON_ERROR | JSON_BIGINT_AS_STRING); }
        catch (\Throwable $error) { throw new \DomainException('Invalid Stripe event.'); }
        if (!is_array($event) || !is_string($event['id'] ?? null) || !preg_match('/\Aevt_[A-Za-z0-9]+\z/D', $event['id'])
            || !is_string($event['type'] ?? null) || ($event['livemode'] ?? null) !== !$testMode
            || !is_array($event['data']['object'] ?? null) || isset($event['account'])) throw new \DomainException('Invalid Stripe event or mode.');
        return $event;
    }

    public static function checkoutUrl($url): string
    {
        if (!is_string($url) || !filter_var($url, FILTER_VALIDATE_URL)) throw new \RuntimeException('Invalid Stripe checkout URL.');
        $parts = parse_url($url);
        if (($parts['scheme'] ?? '') !== 'https' || ($parts['host'] ?? '') !== 'checkout.stripe.com'
            || isset($parts['user']) || isset($parts['pass']) || isset($parts['port']) || preg_match('/[\x00-\x20\x7f]/', $url)) throw new \RuntimeException('Invalid Stripe checkout URL.');
        return $url;
    }

    private array $config;
    private $transport;
    public function __construct(array $config, ?callable $transport = null) { $this->config = $config; $this->transport = $transport; }

    public function request(string $method, string $path, array $data = [], string $idempotency = ''): array
    {
        // Disabling new checkouts must not strand refunds for existing purchases.
        $credentials = $this->config;
        $credentials['gateways']['stripe'] = true;
        if (!in_array($method, ['GET','POST'], true) || !preg_match('~\A/v1/(?:checkout/sessions(?:/cs_(?:test|live)_[A-Za-z0-9]+)?|payment_intents/pi_[A-Za-z0-9]+)\z~D', $path)
            || !self::ready($credentials) || ($method === 'POST' && !self::ready($this->config))) throw new \DomainException('Stripe is not configured for this request.');
        $headers = ['Authorization: Bearer '.$this->config['stripe_secret_key'], 'Content-Type: application/x-www-form-urlencoded', 'Accept: application/json'];
        if ($idempotency !== '') {
            if (!preg_match('/\A[a-zA-Z0-9_-]{1,200}\z/D', $idempotency)) throw new \DomainException('Invalid Stripe request key.');
            $headers[] = 'Idempotency-Key: '.$idempotency;
        }
        $body = http_build_query($data, '', '&', PHP_QUERY_RFC3986);
        if ($this->transport !== null) {
            [$status, $response] = ($this->transport)($method, 'https://api.stripe.com'.$path, $headers, $body);
        } else {
            $curl = curl_init('https://api.stripe.com'.$path);
            if ($curl === false) throw new \RuntimeException('Stripe transport is unavailable.');
            try {
                $response = '';
                curl_setopt_array($curl, [CURLOPT_CUSTOMREQUEST=>$method, CURLOPT_HTTPHEADER=>$headers,
                    CURLOPT_FOLLOWLOCATION=>false, CURLOPT_SSL_VERIFYPEER=>true, CURLOPT_SSL_VERIFYHOST=>2,
                    CURLOPT_CONNECTTIMEOUT=>5, CURLOPT_TIMEOUT=>20,
                    CURLOPT_WRITEFUNCTION=>static function($handle, string $chunk) use (&$response): int {
                        if (strlen($response) + strlen($chunk) > 1048576) return 0;
                        $response .= $chunk; return strlen($chunk);
                    }]);
                if ($method === 'POST') curl_setopt($curl, CURLOPT_POSTFIELDS, $body);
                if (curl_exec($curl) === false) throw new \RuntimeException('Stripe could not be reached. Please retry.');
                $status = (int)curl_getinfo($curl, CURLINFO_HTTP_CODE);
            } finally { curl_close($curl); }
        }
        if ($status < 200 || $status >= 300 || !is_string($response) || strlen($response) > 1048576) throw new \RuntimeException('Stripe request failed. Please retry or contact support.');
        try { $result = json_decode($response, true, 64, JSON_THROW_ON_ERROR | JSON_BIGINT_AS_STRING); }
        catch (\Throwable $error) { throw new \RuntimeException('Invalid Stripe response.'); }
        if (!is_array($result)) throw new \RuntimeException('Invalid Stripe response.');
        return $result;
    }

    public function create(array $order, string $base): array
    {
        $base = \WebEngine\Backend\Payments\CallbackUrls::resolve('', $base);
        if (parse_url($base, PHP_URL_SCHEME) !== 'https') throw new \DomainException('Configure an HTTPS Site Base URL for Stripe.');
        $token = $order['order_token'] ?? '';
        if (!is_string($token) || !preg_match('/\A[a-f0-9]{64}\z/D', $token)) throw new \DomainException('Invalid Stripe purchase.');
        $metadata = ['webengine_order'=>$token];
        return $this->request('POST', '/v1/checkout/sessions', [
            'mode'=>'payment', 'payment_method_types'=>['card'], 'client_reference_id'=>$token, 'metadata'=>$metadata,
            'adaptive_pricing'=>['enabled'=>'false'],
            'payment_intent_data'=>['metadata'=>$metadata],
            'line_items'=>[['price_data'=>['currency'=>strtolower($order['currency']), 'unit_amount'=>self::minor($order['price'], $order['currency']),
                'product_data'=>['name'=>$order['product_name']]], 'quantity'=>1]],
            'success_url'=>rtrim($base, '/').'/usercp/vipshop/?stripe=success',
            'cancel_url'=>rtrim($base, '/').'/usercp/vipshop/?stripe=cancel',
        ], 'vipstore-stripe-'.(!empty($this->config['stripe_test_mode']) ? 'test-' : 'live-').$token);
    }
}