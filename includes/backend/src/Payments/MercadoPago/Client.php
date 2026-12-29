<?php
declare(strict_types=1);
namespace WebEngine\Backend\Payments\MercadoPago;

final class Client
{
    private string $accessToken;
    private ?float $startedAt = null;
    public function __construct(string $accessToken) { $this->accessToken = $accessToken; }
    /** Preserve the combined checkout/webhook time budget across provider requests. */
    public function request($method, $url, $bodyJson = null, $extraHeaders = []): array
    {
        if ($this->startedAt === null) $this->startedAt = microtime(true);
        $remainingMs = (int)((18 - (microtime(true) - $this->startedAt)) * 1000);
        if ($remainingMs < 1000) return [0, null];
        // Credentials may only be sent to the provider API, never a notification URL.
        $parts = is_string($url) ? parse_url($url) : false;
        if (!$parts || ($parts['scheme'] ?? '') !== 'https' || ($parts['host'] ?? '') !== 'api.mercadopago.com'
            || isset($parts['user']) || isset($parts['pass']) || isset($parts['port'])) {
            throw new \InvalidArgumentException('Invalid Mercado Pago API URL.');
        }
        $headers = array_merge(['Content-Type: application/json', 'Authorization: Bearer '.$this->accessToken], $extraHeaders);
        $curl = curl_init();
        curl_setopt_array($curl, [CURLOPT_URL => $url, CURLOPT_CUSTOMREQUEST => strtoupper($method),
            CURLOPT_RETURNTRANSFER => true, CURLOPT_CONNECTTIMEOUT_MS => min(4000, $remainingMs),
            CURLOPT_TIMEOUT_MS => min(8000, $remainingMs), CURLOPT_HTTPHEADER => $headers,
            CURLOPT_SSL_VERIFYPEER => true, CURLOPT_SSL_VERIFYHOST => 2]);
        if ($bodyJson !== null && $bodyJson !== '') curl_setopt($curl, CURLOPT_POSTFIELDS, $bodyJson);
        $result = curl_exec($curl);
        $status = (int)curl_getinfo($curl, CURLINFO_HTTP_CODE);
        curl_close($curl);
        return [$status, json_decode((string)$result, true)];
    }
}
