<?php
declare(strict_types=1);
namespace WebEngine\Backend\Http;
final class Response
{
    public int $status;
    public array $payload;
    public array $headers;
    public function __construct(array $payload, int $status = 200, array $headers = []) { $this->payload = $payload; $this->status = $status; $this->headers = $headers; }
    public static function data($data, int $status = 200): self { return new self(['data' => $data], $status); }
    public function send(string $requestId, bool $head = false): void
    {
        try {
            $body = json_encode($this->payload, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        } catch (\JsonException $error) {
            // A payload that cannot be encoded is a server fault, not a client
            // fault. The answer is a JSON error the caller can read: an
            // unparseable body hides the fault and makes a caller retry a
            // write that already committed.
            $this->status = 500;
            $body = json_encode(['error'=>['status'=>500,'message'=>'An internal error occurred.','request_id'=>$requestId]], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
            if (!is_string($body)) { $body = '{"error":{"status":500,"message":"An internal error occurred."}}'; }
        }
        http_response_code($this->status);
        foreach (array_merge(['Content-Type' => 'application/json; charset=utf-8', 'Cache-Control' => 'no-store', 'X-Request-ID' => $requestId, 'X-Content-Type-Options' => 'nosniff', 'X-Frame-Options' => 'DENY', 'Referrer-Policy' => 'same-origin'], $this->headers) as $key => $value) header($key . ': ' . $value);
        if (!$head) echo $body;
    }
}
