<?php
declare(strict_types=1);
namespace WebEngine\Backend\Config;

/** Shared file mechanics only. Callers own serialization, revision policy and audit. */
final class FileUpdate
{
    private string $path;
    private bool $locked = false;
    public function __construct(string $path) { $this->path = $path; }

    public function withinLock(callable $operation, string $lockError, string $directoryError = 'Cannot create module configuration directory.')
    {
        if ($this->locked) throw new \LogicException('Nested file updates are not supported.');
        $directory = dirname($this->path);
        if (!is_dir($directory) && !@mkdir($directory, 0700, true) && !is_dir($directory)) {
            throw new \RuntimeException($directoryError);
        }
        $lock = fopen($this->path.'.lock', 'c');
        if ($lock === false) throw new \RuntimeException($lockError);
        try {
            if (!flock($lock, LOCK_EX)) throw new \RuntimeException($lockError);
            $this->locked = true;
            return $operation($this);
        } finally {
            if ($this->locked) flock($lock, LOCK_UN);
            $this->locked = false;
            fclose($lock);
        }
    }

    /** Same-directory rename, with the existing platform copy fallback; not multi-file atomicity. */
    public function replace(string $contents, string $prefix, string $writeError, string $replaceError, bool $preservePermissions = false): void
    {
        if (!$this->locked) throw new \LogicException('Replacing settings requires the file update lock.');
        $temporary = tempnam(dirname($this->path), $prefix);
        if ($temporary === false) throw new \RuntimeException($writeError);
        try {
            if (file_put_contents($temporary, $contents, LOCK_EX) !== strlen($contents)) throw new \RuntimeException($writeError);
            if ($preservePermissions && is_file($this->path)) @chmod($temporary, fileperms($this->path) & 0777);
            if (!@rename($temporary, $this->path) && !@copy($temporary, $this->path)) throw new \RuntimeException($replaceError);
        } finally {
            if (is_file($temporary)) @unlink($temporary);
        }
    }
}
