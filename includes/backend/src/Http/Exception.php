<?php
declare(strict_types=1);
namespace WebEngine\Backend\Http;
final class Exception extends \RuntimeException
{
    public int $status;
    public array $headers;
    public function __construct(int $status, string $message, array $headers = [], ?\Throwable $previous = null) { parent::__construct($message, 0, $previous); $this->status = $status; $this->headers = $headers; }
}
