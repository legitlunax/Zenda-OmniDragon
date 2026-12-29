<?php
declare(strict_types=1);

namespace WebEngine\Backend\Commerce\Media;

use WebEngine\Backend\Commerce\Domain\Items\ItemImageNormalizer;

final class GalleryAssetService
{
    private string $referenceDir;
    private string $cacheDir;
    private string $templateItemsDir;
    private ItemImageNormalizer $normalizer;
    private ?array $memoryCache = null;

    public function __construct(string $referenceDir, string $cacheDir, ?string $templateItemsDir = null, ?ItemImageNormalizer $normalizer = null)
    {
        $this->referenceDir = rtrim(str_replace('\\', '/', $referenceDir), '/');
        $this->cacheDir = rtrim(str_replace('\\', '/', $cacheDir), '/');
        $this->templateItemsDir = $templateItemsDir !== null
            ? rtrim(str_replace('\\', '/', $templateItemsDir), '/')
            : dirname(__DIR__, 5) . '/templates/default/img/items';
        $this->normalizer = $normalizer ?? new ItemImageNormalizer();
    }

    public function normalizer(): ItemImageNormalizer { return $this->normalizer; }

    public function cacheFile(): string
    {
        return $this->cacheDir . '/gallery-index.json';
    }

    public function index(bool $forceRefresh = false): array
    {
        if (!$forceRefresh && $this->memoryCache !== null) {
            return $this->memoryCache;
        }

        $cacheFile = $this->cacheFile();
        if (!$forceRefresh && is_file($cacheFile)) {
            $raw = @file_get_contents($cacheFile);
            if (is_string($raw)) {
                $decoded = json_decode($raw, true);
                if (is_array($decoded) && !empty($decoded['items'])) {
                    $this->memoryCache = $decoded;
                    return $decoded;
                }
            }
        }

        $items = [];
        $collections = [];

        // 1. Auto-discover active webshop item images
        if (is_dir($this->templateItemsDir)) {
            $existingFiles = @scandir($this->templateItemsDir);
            if (is_array($existingFiles)) {
                foreach ($existingFiles as $ef) {
                    if ($ef === '.' || $ef === '..') continue;
                    $ext = strtolower(pathinfo($ef, PATHINFO_EXTENSION));
                    if (!in_array($ext, ['png', 'gif', 'jpg', 'jpeg', 'webp'], true)) continue;
                    if (preg_match('/^([0-9]|1[0-5])_([0-9]+)\.(?:gif|png|jpg|webp)$/i', $ef, $m)) {
                        $items[] = [
                            'p' => '__active__/' . $ef,
                            'n' => $ef,
                            'c' => 'Active WebShop Images',
                            'g' => (int)$m[1],
                            'i' => (int)$m[2],
                        ];
                        $collections['Active WebShop Images'] = ($collections['Active WebShop Images'] ?? 0) + 1;
                    }
                }
            }
        }

        $refDir = is_dir($this->referenceDir) ? $this->referenceDir : null;
        if ($refDir === null && $this->referenceDir === '') {
            foreach ($this->candidateReferenceDirs() as $candidate) {
                if (is_dir($candidate)) {
                    $refDir = $candidate;
                    break;
                }
            }
        }

        if ($refDir === null || !is_dir($refDir)) {
            return ['count' => count($items), 'collections' => array_keys($collections), 'items' => $items];
        }

        // 2. Discover reference webshop directories
        try {
            $rii = new \RecursiveIteratorIterator(
                new \RecursiveDirectoryIterator($refDir, \FilesystemIterator::SKIP_DOTS)
            );

            foreach ($rii as $file) {
                if ($file->isDir()) {
                    continue;
                }
                $ext = strtolower($file->getExtension());
                if (!in_array($ext, ['png', 'gif', 'jpg', 'jpeg', 'webp'], true)) {
                    continue;
                }
                $full = str_replace('\\', '/', $file->getPathname());
                if (!preg_match('/(item|items|Ima_ELEVETH|articulos|NEWSETS|imagenes|images)/i', $full)) {
                    continue;
                }

                $rel = substr($full, strlen($refDir) + 1);
                $parts = explode('/', $rel);
                $coll = $parts[0] ?? 'Other';
                $name = $file->getBasename();

                $cat = -1;
                $idx = -1;

                // Group & Index Detection Conventions
                if (preg_match('/(?:item_images|custom|\bitems?\b)\/([0-9]|1[0-5])\/([0-9]+)\.(?:gif|png|jpg|webp)/i', $rel, $m)) {
                    $cat = (int)$m[1];
                    $idx = (int)$m[2];
                } elseif (preg_match('/\/([0-9]|1[0-5])\/([0-9]+)\.(?:gif|png|jpg|webp)/i', $rel, $m)) {
                    $cat = (int)$m[1];
                    $idx = (int)$m[2];
                } elseif (preg_match('/\/([0-9]|1[0-5])[_-]([0-9]+)\.(?:gif|png|jpg|webp)/i', $rel, $m)) {
                    $cat = (int)$m[1];
                    $idx = (int)$m[2];
                } elseif (preg_match('/^([0-9]|1[0-5])[_-]([0-9]+)\.(?:gif|png|jpg|webp)$/i', $name, $m)) {
                    $cat = (int)$m[1];
                    $idx = (int)$m[2];
                } elseif (preg_match('/^([0-9]{1,5})\.(?:gif|png|jpg|webp)$/i', $name, $m)) {
                    // Standard MU Online WebShop formula: ItemCode = (Group * 512) + Index
                    $code = (int)$m[1];
                    if ($code >= 0 && $code < (16 * 512)) {
                        $cat = intdiv($code, 512);
                        $idx = $code % 512;
                    }
                } elseif (preg_match('/ALAS/i', $rel)) {
                    $cat = 12; // Wings
                } elseif (preg_match('/ARMAS/i', $rel)) {
                    $cat = 0;  // Weapons
                } elseif (preg_match('/ESCUDOS/i', $rel)) {
                    $cat = 6;  // Shields
                } elseif (preg_match('/CASCOS/i', $rel)) {
                    $cat = 7;  // Helms
                } elseif (preg_match('/(?:Gran-Master|Blade-Master|High-Elf|Duel-Master|Lord-Emperor|SUMMONER|PECHOS|ARMADURAS)/i', $rel)) {
                    $cat = 8;  // Armor
                } elseif (preg_match('/PANTALONES/i', $rel)) {
                    $cat = 9;  // Pants
                } elseif (preg_match('/GUANTES/i', $rel)) {
                    $cat = 10; // Gloves
                } elseif (preg_match('/BOTAS/i', $rel)) {
                    $cat = 11; // Boots
                } elseif (preg_match('/(?:JOYAS|JEWELS)/i', $rel)) {
                    $cat = 14; // Jewels
                } elseif (preg_match('/POCIONES/i', $rel)) {
                    $cat = 14; // Potions
                }

                $items[] = [
                    'p' => $rel,
                    'n' => $name,
                    'c' => $coll,
                    'g' => $cat,
                    'i' => $idx,
                ];
                $collections[$coll] = ($collections[$coll] ?? 0) + 1;
            }
        } catch (\Throwable $e) {
            // Ignore scan errors and proceed with whatever was indexed
        }

        $payload = [
            'generated_at' => time(),
            'count' => count($items),
            'collections' => array_keys($collections),
            'items' => $items,
        ];

        if (!is_dir($this->cacheDir)) {
            @mkdir($this->cacheDir, 0700, true);
        }
        $this->publishAtomically($cacheFile, json_encode($payload, JSON_UNESCAPED_SLASHES));

        $this->memoryCache = $payload;
        return $payload;
    }

    public function search(?int $category = null, ?string $collection = null, ?string $query = null, int $limit = 60, int $offset = 0): array
    {
        $data = $this->index();
        $allItems = $data['items'] ?? [];
        $filtered = [];

        $cleanQuery = $query !== null ? strtolower(trim($query)) : '';
        $cleanColl = $collection !== null ? trim($collection) : '';

        // Check if query is looking for exact group:index (e.g., "12:15" or "12-15" or "12_15")
        $exactGroup = null;
        $exactIndex = null;
        if (preg_match('/^(\d{1,2})[-:_](\d{1,4})$/', $cleanQuery, $qm)) {
            $exactGroup = (int)$qm[1];
            $exactIndex = (int)$qm[2];
        }

        foreach ($allItems as $item) {
            if ($category !== null && $category >= 0 && $item['g'] !== $category) {
                continue;
            }
            if ($cleanColl !== '' && strcasecmp($item['c'], $cleanColl) !== 0) {
                continue;
            }
            if ($exactGroup !== null && $exactIndex !== null) {
                if ($item['g'] !== $exactGroup || $item['i'] !== $exactIndex) {
                    continue;
                }
            } elseif ($cleanQuery !== '') {
                $haystack = strtolower($item['n'] . ' ' . $item['p'] . ' ' . $item['c'] . ' ' . ($item['g'] >= 0 ? ('g' . $item['g'] . ' i' . $item['i']) : ''));
                if (strpos($haystack, $cleanQuery) === false) {
                    continue;
                }
            }
            $filtered[] = $item;
        }

        $total = count($filtered);
        $sliced = array_slice($filtered, max(0, $offset), max(1, min(120, $limit)));

        return [
            'total' => $total,
            'items' => $sliced,
            'collections' => $data['collections'] ?? [],
            'category' => $category,
            'limit' => $limit,
            'offset' => $offset,
        ];
    }

    public function candidateReferenceDirs(): array
    {
        $dirs = [];
        if ($this->referenceDir !== '') {
            $dirs[] = $this->referenceDir;
        }

        // The gallery is published inside the template when the reference
        // folder was moved next to the public artwork, so the browser can
        // show a picture instead of a denied directory.
        $imageRoot = dirname($this->templateItemsDir);
        $dirs[] = $imageRoot . '/itemgallery/WebShop Reference';
        $dirs[] = $imageRoot . '/itemgallery';

        // Relative to class location (includes/backend/src/Commerce/Media/GalleryAssetService.php):
        $dirs[] = dirname(__DIR__, 5) . '/dev/WebShop Reference';
        $dirs[] = dirname(__DIR__, 6) . '/dev/WebShop Reference';
        $dirs[] = dirname(__DIR__, 6) . '/license/private/commercial/website/dev/WebShop Reference';
        $dirs[] = dirname(__DIR__, 6) . '/_references/ZendaMod/license/private/commercial/website/dev/WebShop Reference';
        $dirs[] = dirname(__DIR__, 7) . '/license/private/commercial/website/dev/WebShop Reference';
        $dirs[] = dirname(__DIR__, 7) . '/_references/ZendaMod/license/private/commercial/website/dev/WebShop Reference';

        // Sibling / parent lookups relative to configured referenceDir:
        if ($this->referenceDir !== '') {
            $dirs[] = dirname($this->referenceDir) . '/WebShop Reference';
            $dirs[] = dirname($this->referenceDir, 2) . '/dev/WebShop Reference';
            $dirs[] = dirname($this->referenceDir, 2) . '/WebShop Reference';
            $dirs[] = dirname($this->referenceDir, 2) . '/license/private/commercial/website/dev/WebShop Reference';
            $dirs[] = dirname($this->referenceDir, 3) . '/license/private/commercial/website/dev/WebShop Reference';
            $dirs[] = dirname($this->referenceDir, 4) . '/license/private/commercial/website/dev/WebShop Reference';
        }

        // WebEngine backend root candidates if available:
        if (function_exists('backend')) {
            try {
                $bRoot = backend()->root();
                $dirs[] = $bRoot . '/dev/WebShop Reference';
                $dirs[] = dirname($bRoot) . '/license/private/commercial/website/dev/WebShop Reference';
                $dirs[] = dirname($bRoot, 2) . '/license/private/commercial/website/dev/WebShop Reference';
            } catch (\Throwable $t) {}
        }

        // Web server DOCUMENT_ROOT candidates if available:
        if (isset($_SERVER['DOCUMENT_ROOT']) && is_dir((string)$_SERVER['DOCUMENT_ROOT'])) {
            $doc = rtrim(str_replace('\\', '/', (string)$_SERVER['DOCUMENT_ROOT']), '/');
            $dirs[] = $doc . '/dev/WebShop Reference';
            $dirs[] = $doc . '/website/dev/WebShop Reference';
            $dirs[] = $doc . '/license/private/commercial/website/dev/WebShop Reference';
        }

        return $dirs;
    }

    public function resolvePath(string $relativePath): ?string
    {
        if (strpos($relativePath, '__active__/') === 0) {
            $sub = substr($relativePath, 11);
            $base = realpath($this->templateItemsDir);
            if ($base === false || !is_dir($base)) {
                return null;
            }
            $cleanRel = str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $sub);
            $full = realpath($base . DIRECTORY_SEPARATOR . $cleanRel);
            if ($full === false || !is_file($full) || is_link($full)) {
                return null;
            }
            $normFull = str_replace('\\', '/', $full);
            $normBase = rtrim(str_replace('\\', '/', $base), '/') . '/';
            $isPrefix = (DIRECTORY_SEPARATOR === '\\')
                ? (strncasecmp($normFull, $normBase, strlen($normBase)) === 0)
                : (strncmp($normFull, $normBase, strlen($normBase)) === 0);
            if (!$isPrefix) {
                return null;
            }
            return $full;
        }

        $cleanRel = str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $relativePath);
        foreach ($this->candidateReferenceDirs() as $candidate) {
            $base = realpath($candidate);
            if ($base === false || !is_dir($base)) {
                continue;
            }
            $full = realpath($base . DIRECTORY_SEPARATOR . $cleanRel);
            if ($full === false || !is_file($full) || is_link($full)) {
                continue;
            }
            $normFull = str_replace('\\', '/', $full);
            $normBase = rtrim(str_replace('\\', '/', $base), '/') . '/';
            $isPrefix = (DIRECTORY_SEPARATOR === '\\')
                ? (strncasecmp($normFull, $normBase, strlen($normBase)) === 0)
                : (strncmp($normFull, $normBase, strlen($normBase)) === 0);
            if ($isPrefix) {
                return $full;
            }
        }

        return null;
    }

    public function stream(string $relativePath): void
    {
        while (ob_get_level()) {
            ob_end_clean();
        }
        $path = $this->resolvePath($relativePath);
        if ($path === null) {
            http_response_code(404);
            header('Content-Type: text/plain; charset=utf-8');
            echo 'Gallery image not found.';
            exit;
        }

        $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));
        $mimes = [
            'png' => 'image/png',
            'gif' => 'image/gif',
            'jpg' => 'image/jpeg',
            'jpeg' => 'image/jpeg',
            'webp' => 'image/webp',
        ];
        $mime = $mimes[$ext] ?? 'application/octet-stream';

        if (function_exists('header_remove')) {
            header_remove('Content-Type');
            header_remove('Cache-Control');
            header_remove('Pragma');
            header_remove('Expires');
        }

        $mtime = @filemtime($path) ?: time();
        $size = @filesize($path) ?: 0;
        $etag = '"' . md5($path . $mtime . $size) . '"';

        header('Content-Type: ' . $mime);
        header('Cache-Control: public, max-age=86400');
        header('ETag: ' . $etag);
        header('Last-Modified: ' . gmdate('D, d M Y H:i:s', $mtime) . ' GMT');

        $ifNoneMatch = isset($_SERVER['HTTP_IF_NONE_MATCH']) ? trim($_SERVER['HTTP_IF_NONE_MATCH']) : null;
        $ifModifiedSince = isset($_SERVER['HTTP_IF_MODIFIED_SINCE']) ? @strtotime($_SERVER['HTTP_IF_MODIFIED_SINCE']) : false;

        if ($ifNoneMatch === $etag || ($ifModifiedSince !== false && $ifModifiedSince >= $mtime)) {
            http_response_code(304);
            exit;
        }

        header('Content-Length: ' . (string)$size);

        if (session_status() === PHP_SESSION_ACTIVE) {
            session_write_close();
        }

        readfile($path);
        exit;
    }

    public function applyToItem(int $group, int $index, string $relativePath, ?callable $mediaUploader = null): array
    {
        if ($group < 0 || $group > 255 || $index < 0 || $index > 65535) {
            throw new \DomainException('Choose a valid item image address.');
        }

        $path = $this->resolvePath($relativePath);
        if ($path === null) {
            throw new \DomainException('The selected gallery asset does not exist or is invalid.');
        }

        $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));
        if (!in_array($ext, ['png', 'gif', 'jpg', 'jpeg', 'webp'], true)) {
            throw new \DomainException('Unsupported image extension.');
        }

        $bytes = @file_get_contents($path);
        if (!is_string($bytes) || strlen($bytes) < 1 || strlen($bytes) > 16777216) {
            throw new \RuntimeException('The gallery asset could not be read.');
        }

        // Store to templates/default/img/items/ using the shared ingest rule, so a
        // gallery import never publishes the high definition original.
        if (!is_dir($this->templateItemsDir)) {
            @mkdir($this->templateItemsDir, 0755, true);
        }
        $normalized = null;
        if ($this->normalizer->isImage($bytes)) {
            $normalized = $this->normalizer->normalize($bytes, $ext);
            $bytes = $normalized['bytes'];
        }
        $destExt = $normalized !== null ? (string)$normalized['extension'] : $ext;
        if ($normalized !== null) {
            $published = (new \WebEngine\Backend\Commerce\Media\ItemImagePublisher($this->templateItemsDir, $this->normalizer))->publishNormalized($group, $index, $normalized);
            $destFile = (string)$published['path'];
        } else {
            $destFile = $this->templateItemsDir . DIRECTORY_SEPARATOR . $group . '_' . $index . '.' . $destExt;
            $this->publishAtomically($destFile, $bytes);
        }

        // Also sync to sibling template items directories if present
        $siblingDirs = [
            dirname($this->templateItemsDir, 5) . '/website/templates/default/img/items',
            dirname($this->templateItemsDir, 2) . '/license/private/commercial/website/templates/default/img/items',
        ];
        foreach ($siblingDirs as $sDir) {
            if (is_dir($sDir) && realpath($sDir) !== realpath($this->templateItemsDir)) {
                $this->publishAtomically($sDir . DIRECTORY_SEPARATOR . $group . '_' . $index . '.' . $destExt, $bytes);
            }
        }

        // Also upload through media uploader if available
        $mediaResult = null;
        if ($mediaUploader !== null) {
            $mediaResult = $mediaUploader($bytes, $destExt, $group, $index);
        }

        return [
            'ok' => true,
            'group' => $group,
            'index' => $index,
            'filename' => basename($path),
            'extension' => $destExt,
            'destination' => $destFile,
            'normalized' => $normalized !== null,
            'resized' => $normalized !== null ? (bool)$normalized['resized'] : false,
            'width' => $normalized !== null ? (int)$normalized['width'] : 0,
            'height' => $normalized !== null ? (int)$normalized['height'] : 0,
            'bytes' => strlen($bytes),
            'media' => $mediaResult,
        ];
    }

    /**
     * Publish a generated file so a reader never observes a truncated file.
     *
     * The direct write truncated the target before writing it, so a reader that
     * arrived mid-write saw a partial index, and an interrupted write left an
     * unusable file behind. Writing beside the target and renaming it keeps the
     * previous complete file readable until the new one is whole. The rename is
     * retried because Windows refuses to replace a file another process still
     * holds open, and the previous in-place write is kept as the fallback so a
     * file is never silently dropped.
     */
    private function publishAtomically(string $file, string $contents): bool
    {
        $temp = $file . '.tmp.' . bin2hex(random_bytes(8));
        if (@file_put_contents($temp, $contents, LOCK_EX) === false) {
            @unlink($temp);
            return false;
        }
        for ($attempt = 0; $attempt < 5; $attempt++) {
            if (@rename($temp, $file)) {
                return true;
            }
            usleep(20000);
        }
        @unlink($temp);
        return (bool)@file_put_contents($file, $contents, LOCK_EX);
    }
}

