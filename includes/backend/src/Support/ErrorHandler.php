<?php
declare(strict_types=1);
namespace WebEngine\Backend\Support;

/** Observe PHP failures; protocol-specific catches continue to own their responses. */
final class ErrorHandler
{
    private static ?self $installed = null;
    private Logger $logger;
    private string $path;
    private bool $active = true;
    private bool $reporting = false;
    private array $previousIni;
    private int $previousReporting;
    private \SplObjectStorage $reported;
    private ?string $reportedRequestId = null;

    private function __construct(string $root, bool $development)
    {
        $this->path = $root . '/includes/logs/backend.jsonl';
        $this->logger = new Logger($this->path, null, $development);
        $this->previousIni = [];
        foreach (['display_errors', 'display_startup_errors', 'log_errors'] as $name) $this->previousIni[$name] = ini_get($name);
        $this->previousReporting = error_reporting();
        $this->reported = new \SplObjectStorage();
    }

    public static function install(string $root, bool $development = false): self
    {
        if (self::$installed !== null) {
            self::configure($development);
            return self::$installed;
        }
        $handler = self::$installed = new self($root, $development);
        if (RequestContext::current() === null) RequestContext::start('backend', 'bootstrap');
        self::configure($development);
        set_error_handler([$handler, 'handleError']);
        set_exception_handler(static function (\Throwable $error) use ($handler): void {
            $handler->handleUncaught($error);
            exit(1);
        });
        register_shutdown_function(static function () use ($handler): void {
            if ($handler->active) $handler->handleShutdown(error_get_last());
        });
        return $handler;
    }

    /** Development adds sanitized trace frames to logs, never raw browser output. */
    public static function configure(bool $development): void
    {
        if (self::$installed !== null) {
            self::$installed->logger = new Logger(self::$installed->path, null, $development);
            ini_set('display_errors', '0');
            ini_set('display_startup_errors', '0');
            // The observer owns logging; native messages may contain bindings, secrets or user data.
            ini_set('log_errors', '0');
            error_reporting(E_ALL);
        }
    }

    /** Explicit opt-in CLI fixtures can remove hooks; shutdown closures then become inert. */
    public static function uninstall(): void
    {
        if (self::$installed === null) return;
        self::$installed->active = false;
        foreach (self::$installed->previousIni as $name => $value) ini_set($name, (string) $value);
        error_reporting(self::$installed->previousReporting);
        restore_error_handler();
        restore_exception_handler();
        self::$installed = null;
    }

    public static function report(\Throwable $error, string $module, string $operation, string $errorId = 'UNEXPECTED_ERROR'): string
    {
        $context = RequestContext::current() ?? RequestContext::start($module, $operation);
        if (self::$installed !== null) {
            $handler = self::$installed;
            if ($handler->reportedRequestId !== $context->id()) {
                $handler->reported = new \SplObjectStorage();
                $handler->reportedRequestId = $context->id();
            }
            if (!$handler->reported->contains($error)) {
                $handler->reported->attach($error);
                $handler->logger->error($context->id(), $error, ['module' => $module, 'operation' => $operation, 'error_id' => $errorId]);
            }
        }
        return $context->id();
    }

    public function handleError(int $severity, string $message, string $file, int $line): bool
    {
        if (!$this->active || !(error_reporting() & $severity)) return false;
        if ($this->reporting) return true;
        $this->reporting = true;
        try {
            $level = in_array($severity, [E_USER_ERROR, E_RECOVERABLE_ERROR], true) ? 'error' : 'warning';
            $this->logger->log($level, 'PHP_RUNTIME_ERROR', ['php_severity' => $severity, 'file' => $file, 'line' => $line]);
        } finally {
            $this->reporting = false;
        }
        // Warnings/notices remain nonthrowing; their original text is deliberately discarded.
        return !in_array($severity, [E_USER_ERROR, E_RECOVERABLE_ERROR], true);
    }

    public function handleUncaught(\Throwable $error): void
    {
        $context = RequestContext::current() ?? RequestContext::start('application', 'request');
        self::report($error, $context->module(), $context->operation());
        $body = 'An internal error occurred. Reference: ' . $context->id();
        if (PHP_SAPI === 'cli') {
            fwrite(STDERR, $body . PHP_EOL);
            return;
        }
        // Never append text to an already-started callback, binary or HTML response.
        if (headers_sent()) return;
        http_response_code(500);
        header('X-Request-ID: ' . $context->id());
        foreach (ob_get_status(true) as $buffer) {
            if (($buffer['buffer_used'] ?? 0) > 0) return;
        }
        header('Content-Type: text/plain; charset=UTF-8');
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'HEAD') echo $body;
    }

    public function handleShutdown(?array $lastError): void
    {
        if (!$this->active || $lastError === null
            || !in_array($lastError['type'] ?? 0, [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR], true)) return;
        $this->logger->log('critical', 'APPLICATION_FATAL_ERROR', [
            'php_severity' => $lastError['type'], 'file' => $lastError['file'] ?? '', 'line' => $lastError['line'] ?? 0,
        ]);
        // Do not clear error_get_last(): the scheduler uses it to skip work after fatal failures.
        // A fatal observer cannot safely replace a partial provider acknowledgment or response body.
    }
}
