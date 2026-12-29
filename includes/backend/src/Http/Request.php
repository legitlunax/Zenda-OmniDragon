<?php
declare(strict_types=1);
namespace WebEngine\Backend\Http;
final class Request
{
    public string $method;
    public string $path;
    public array $headers;
    public array $data;
    public array $query;
    public string $ip;
    public function __construct(string $method, string $path, array $data = [], array $headers = [], array $query = [], string $ip = '127.0.0.1')
    {
        $this->method = strtoupper($method); $this->path = '/' . trim($path, '/');
        $this->data = $data; $this->headers = array_change_key_case($headers, CASE_LOWER); $this->query = $query; $this->ip = $ip;
    }
    public static function capture(int $maxBytes): self
    {
        $path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
        $marker = strpos($path, '/api/v1');
        if ($marker !== false) {
            $path = substr($path, $marker + strlen('/api/v1'));
        } else {
            $marker = strpos($path, '/api');
            if ($marker === false) throw new Exception(404, 'API route not found.');
            $path = substr($path, $marker + strlen('/api'));
        }
        $headers = function_exists('getallheaders') ? getallheaders() : [];
        $data = $_POST;
        $declared = (int)($_SERVER['CONTENT_LENGTH'] ?? 0);
        if ($declared > $maxBytes) throw new Exception(413, 'Request body is too large.');
        if (stripos($_SERVER['CONTENT_TYPE'] ?? '', 'application/json') === 0) {
            $raw = file_get_contents('php://input', false, null, 0, $maxBytes + 1);
            if ($raw === false || strlen($raw) > $maxBytes) throw new Exception(413, 'Request body is too large.');
            try { $data = json_decode($raw, true, 32, JSON_THROW_ON_ERROR); }
            catch (\JsonException $e) { throw new Exception(400, 'Invalid JSON.'); }
            if (!is_array($data) || substr(ltrim($raw), 0, 1) !== '{') throw new Exception(400, 'Request body must be a JSON object.');
        }
        return new self($_SERVER['REQUEST_METHOD'] ?? 'GET', $path, $data, $headers, $_GET, $_SERVER['REMOTE_ADDR'] ?? 'unknown');
    }
    public function string(string $key): string
    {
        if (!isset($this->data[$key]) || !is_string($this->data[$key])) throw new Exception(422, $key . ' must be a string.');
        return trim($this->data[$key]);
    }
    public function boolean(string $key): bool
    {
        if (!array_key_exists($key, $this->data) || !in_array($this->data[$key], [true,false,1,0,'1','0'], true)) throw new Exception(422, $key . ' must be a boolean.');
        return in_array($this->data[$key], [true,1,'1'], true);
    }
    public function int(string $key, ?int $min = null, ?int $max = null): int
    {
        $value = $this->data[$key] ?? null;
        if (!is_int($value) && !(is_string($value) && preg_match('/^-?\d+$/', trim($value)))) {
            throw new Exception(422, $key . ' must be an integer.');
        }
        if (is_string($value)) {
            $text = trim($value);
            $negative = $text[0] === '-';
            $digits = ltrim($negative ? substr($text, 1) : $text, '0');
            $boundary = $negative ? substr((string)PHP_INT_MIN, 1) : (string)PHP_INT_MAX;
            // Compare magnitudes before casting; an overflowing string would
            // otherwise saturate and be mistaken for a valid boundary value.
            if (strlen($digits) > strlen($boundary)
                || (strlen($digits) === strlen($boundary) && strcmp($digits, $boundary) > 0)) {
                throw new Exception(422, $key . ' must be an integer.');
            }
        }
        $intVal = (int)$value;
        if ($min !== null && $intVal < $min) throw new Exception(422, $key . ' must be at least ' . $min . '.');
        if ($max !== null && $intVal > $max) throw new Exception(422, $key . ' must be at most ' . $max . '.');
        return $intVal;
    }
    public function optionalString(string $key, ?string $default = null): ?string
    {
        if (!array_key_exists($key, $this->data) || $this->data[$key] === null || $this->data[$key] === '') return $default;
        if (!is_string($this->data[$key])) throw new Exception(422, $key . ' must be a string.');
        return trim($this->data[$key]);
    }
    public function optionalInt(string $key, ?int $default = null, ?int $min = null, ?int $max = null): ?int
    {
        if (!array_key_exists($key, $this->data) || $this->data[$key] === null || $this->data[$key] === '') return $default;
        return $this->int($key, $min, $max);
    }

    public function __get(string $name)
    {
        if ($name === 'body') {
            return $this->data;
        }
        return null;
    }

    public function __isset(string $name): bool
    {
        return $name === 'body' && isset($this->data);
    }
}
