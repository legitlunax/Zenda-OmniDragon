<?php
declare(strict_types=1);
namespace WebEngine\Backend\Support;
final class Logger
{
    private string $path;
    private ?RequestContext $context;
    private bool $development;
    private bool $writing = false;

    public function __construct(string $path, ?RequestContext $context = null, bool $development = false)
    {
        $this->path = $path;
        $this->context = $context;
        $this->development = $development;
    }

    /** Compatible error entry point; diagnostics are best effort and never mask the original failure. */
    public function error(string $requestId, \Throwable $exception, array $safeContext = []): void
    {
        $errorId = isset($safeContext['error_id']) && is_string($safeContext['error_id'])
            ? $safeContext['error_id'] : 'UNEXPECTED_ERROR';
        $safeContext['request_id'] = $requestId;
        $this->log('error', $errorId, $safeContext, $exception);
    }

    /** Only trusted operation labels and the documented scalar allowlist belong in safeContext. */
    public function log(string $severity, string $errorId, array $safeContext = [], ?\Throwable $exception = null): void
    {
        if ($this->writing) return;
        try {
            $context = $this->context;
            if ($context === null && class_exists(RequestContext::class)) $context = RequestContext::current();
            $defaults = ['request_id' => 'unknown', 'module' => 'application', 'operation' => 'request'];
            if ($context !== null) {
                $defaults = ['request_id' => $context->id(), 'module' => $context->module(), 'operation' => $context->operation()];
            }
            $data = $this->safeContext($defaults) + ['request_id' => 'unknown', 'module' => 'application', 'operation' => 'request'];
            $data = array_replace($data, $this->safeContext($safeContext));
            $data['error_id'] = preg_match('/^[A-Z][A-Z0-9_]{0,63}$/D', $errorId) ? $errorId : 'UNEXPECTED_ERROR';
            if ($exception !== null) {
                // Messages, previous exceptions and trace arguments can contain SQL, credentials or payloads.
                $class = get_class($exception);
                $data['exception'] = preg_match('/^[A-Za-z_][A-Za-z0-9_\\\\]{0,199}$/D', $class) ? $class : 'Throwable';
                $data['file'] = $this->safeFile($exception->getFile()) ?? 'unknown';
                $data['line'] = $exception->getLine();
                if ($this->development) $data['trace'] = $this->safeTrace($exception);
            }
            $level = in_array($severity, ['info', 'warning', 'error', 'critical'], true) ? $severity : 'error';
            $this->write($level, $data);
        } catch (\Throwable $ignored) {
            // No fallback error_log(), new exception or second writer: logging must not recurse or leak details.
        }
    }

    public function audit(string $action, ?string $actor, string $target, array $safeContext = []): void
    {
        // Retain the existing trusted audit payload and failure contract used by module state changes.
        if (!$this->write('audit', ['action' => $action, 'actor' => $actor, 'target' => $target, 'context' => $safeContext])) {
            throw new \RuntimeException('Could not write backend log.');
        }
    }

    private function safeContext(array $context): array
    {
        $data = [];
        foreach (['request_id', 'reference'] as $key) {
            if (isset($context[$key]) && is_string($context[$key]) && preg_match('/^[A-Za-z0-9][A-Za-z0-9._-]{0,127}$/D', $context[$key])) {
                $data[$key] = $context[$key];
            }
        }
        foreach (['module', 'operation'] as $key) {
            if (isset($context[$key]) && is_string($context[$key])
                && preg_match('/^[A-Za-z][A-Za-z0-9_.-]{0,79}$/D', $context[$key])) {
                $data[$key] = $context[$key];
            }
        }
        if (isset($context['sqlstate']) && is_string($context['sqlstate']) && preg_match('/^[A-Z0-9]{5}$/D', $context['sqlstate'])) {
            $data['sqlstate'] = $context['sqlstate'];
        }
        if (isset($context['file']) && is_string($context['file'])) {
            $file = $this->safeFile($context['file']);
            if ($file !== null) $data['file'] = $file;
        }
        foreach (['line', 'php_severity'] as $key) {
            if (!isset($context[$key]) || (!is_int($context[$key]) && !is_string($context[$key]))) continue;
            $value = (string) $context[$key];
            if (strlen($value) > 10 || !preg_match('/^[0-9]+$/D', $value)) continue;
            $number = (int) $value;
            if ($number < 1 || $number > ($key === 'line' ? 2147483647 : 32767)) continue;
            $data[$key] = $number;
        }
        return $data;
    }

    private function safeFile(string $path): ?string
    {
        $file = basename(str_replace('\\', '/', $path));
        return preg_match('/^[A-Za-z0-9_][A-Za-z0-9_.-]{0,119}$/D', $file) ? $file : null;
    }

    private function safeTrace(\Throwable $exception): array
    {
        $trace = [];
        foreach (array_slice($exception->getTrace(), 0, 20) as $frame) {
            $safe = $this->safeContext(array_intersect_key($frame, ['file' => true, 'line' => true]));
            if ($safe !== []) $trace[] = $safe;
        }
        return $trace;
    }

    private function write(string $level, array $data): bool
    {
        if ($this->writing) return false;
        $this->writing = true;
        try {
            $row = ['at' => gmdate('c'), 'level' => $level] + $data;
            $encoded = json_encode($row, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . PHP_EOL;
            // Suppression plus the write guard also protects against handlers that react to suppressed warnings.
            return @file_put_contents($this->path, $encoded, FILE_APPEND | LOCK_EX) !== false;
        } finally {
            $this->writing = false;
        }
    }
}
