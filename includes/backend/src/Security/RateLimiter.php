<?php
declare(strict_types=1);
namespace WebEngine\Backend\Security;
use WebEngine\Backend\Http\Exception;
final class RateLimiter
{
    private string $directory;
    public function __construct(string $directory) { $this->directory = $directory; }
    public function consume(string $identity, int $max, int $seconds): void
    {
        if ($max < 1 || $seconds < 1) throw new \InvalidArgumentException('Invalid rate limit.');
        if (!is_dir($this->directory) && !mkdir($this->directory, 0700, true) && !is_dir($this->directory)) throw new \RuntimeException('Rate limiter storage unavailable.');
        if (random_int(1, 100) === 1) self::prune($this->directory, max(3600, $seconds * 2));
        $handle = fopen($this->directory . '/' . hash('sha256', $identity) . '.json', 'c+');
        if (!$handle || !flock($handle, LOCK_EX)) throw new \RuntimeException('Rate limiter storage unavailable.');
        try {
            $raw = stream_get_contents($handle); $state = $raw === '' ? null : json_decode($raw, true); $now = time();
            if ($raw !== '' && (!is_array($state) || !isset($state['start'], $state['hits']))) throw new \RuntimeException('Rate limiter state is corrupt.');
            if (!$state || $now >= (int)$state['start'] + $seconds) $state = ['start' => $now, 'hits' => 0];
            if ((int)$state['hits'] >= $max) throw new Exception(429, 'Too many API requests.', ['Retry-After' => (string)max(1, (int)$state['start'] + $seconds - $now)]);
            $state['hits']++; $json = json_encode($state, JSON_THROW_ON_ERROR); rewind($handle);
            if (!ftruncate($handle, 0) || fwrite($handle, $json) !== strlen($json) || !fflush($handle)) throw new \RuntimeException('Could not save rate limiter state.');
        } finally { flock($handle, LOCK_UN); fclose($handle); }
    }
    public static function prune(string $directory, int $maxAgeSeconds = 3600): int
    {
        if (!is_dir($directory)) return 0;
        $pruned = 0;
        $cutoff = time() - max(60, $maxAgeSeconds);
        $files = glob($directory . '/*.json');
        if (!is_array($files)) return 0;
        foreach ($files as $file) {
            $mtime = @filemtime($file);
            if ($mtime !== false && $mtime < $cutoff) {
                if (@unlink($file)) $pruned++;
            }
        }
        return $pruned;
    }
}
