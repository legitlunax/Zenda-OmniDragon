<?php
declare(strict_types=1);
namespace WebEngine\Backend\Integrity;

/**
 * Content identity for reviewed text sources.
 *
 * A checkout decides its own line endings (core.autocrlf, editor settings, or
 * the packaging tool that produced an archive), so the same reviewed source can
 * reach a developer machine, a CI runner or a deployed server as LF or CRLF.
 * Content identity therefore folds CRLF and lone CR to LF: one reviewed
 * baseline holds for every checkout, while a real content change still changes
 * the digest. The Commerce Core migrator already treated both conventions as
 * the same migration; this class makes that rule the single authority.
 */
final class CanonicalContent
{
    /** Fold CRLF and lone CR to LF so a checkout's line endings do not change content identity. */
    public static function canonicalize(string $content): string
    {
        return str_replace(["\r\n", "\r"], "\n", $content);
    }

    /** The reviewed digest of canonical content. */
    public static function digest(string $content): string
    {
        return hash('sha256', self::canonicalize($content));
    }

    /** The reviewed digest of a file's canonical content; null when it cannot be read. */
    public static function fileDigest(string $path): ?string
    {
        if (!is_file($path) || !is_readable($path)) return null;
        $contents = @file_get_contents($path);
        return $contents === false ? null : self::digest($contents);
    }

    /**
     * True when a digest recorded under any line-ending convention matches this
     * content. Used where the recorded value predates this authority and may
     * have been produced from an LF or a CRLF copy of the same source.
     */
    public static function matchesRecordedDigest(string $content, string $digest): bool
    {
        $canonical = self::canonicalize($content);
        $crlf = str_replace("\n", "\r\n", $canonical);
        foreach ([hash('sha256', $content), hash('sha256', $canonical), hash('sha256', $crlf)] as $candidate) {
            if (hash_equals($candidate, $digest)) return true;
        }
        return false;
    }
}
