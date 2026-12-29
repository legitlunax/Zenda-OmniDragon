<?php
declare(strict_types=1);
namespace WebEngine\Backend\Support;

/** Trusted diagnostic labels only; this context never reads client headers or request data. */
final class RequestContext
{
    private static ?self $active = null;
    private string $requestId;
    private string $moduleName;
    private string $operationName;

    public function __construct(string $module = 'application', string $operation = 'request', ?string $requestId = null)
    {
        $this->requestId = $requestId !== null && preg_match('/^(?:[a-f0-9]{16}|[a-f0-9]{32})$/D', $requestId)
            ? $requestId : bin2hex(random_bytes(8));
        $this->moduleName = self::label($module, 'application');
        $this->operationName = self::label($operation, 'request');
    }

    public static function start(string $module, string $operation, ?string $requestId = null): self
    {
        return self::$active = new self($module, $operation, $requestId);
    }

    public static function current(): ?self { return self::$active; }
    public static function clear(): void { self::$active = null; }

    /** Restore the returned context in finally; includes keep their original variable scope. */
    public static function scope(string $module, string $operation): ?self
    {
        $previous = self::$active;
        self::$active = new self($module, $operation, $previous !== null ? $previous->id() : null);
        return $previous;
    }

    public static function restore(?self $previous): void { self::$active = $previous; }
    public function id(): string { return $this->requestId; }
    public function module(): string { return $this->moduleName; }
    public function operation(): string { return $this->operationName; }

    private static function label(string $value, string $fallback): string
    {
        return preg_match('/^[A-Za-z][A-Za-z0-9_.-]{0,79}$/D', $value) ? $value : $fallback;
    }
}
