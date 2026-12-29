<?php
declare(strict_types=1);
namespace WebEngine\Backend\Commerce\Media;

use WebEngine\Backend\Commerce\Domain\Items\ItemImageNormalizer;

/**
 * Publishes item artwork into the public template image directory.
 *
 * Every module that stores an item image goes through this publisher, so one
 * address always keeps one file: a re-upload replaces the previous artwork
 * instead of leaving a shadowed HD copy behind, and the published picture is
 * always the normalized one that the media store recorded.
 */
final class ItemImagePublisher
{
    /** Raster extensions that may hold the same item address. */
    public const RASTER_EXTENSIONS = ['png', 'webp', 'gif', 'jpg', 'jpeg'];

    private string $directory;
    private ItemImageNormalizer $normalizer;

    public function __construct(string $directory, ?ItemImageNormalizer $normalizer = null)
    {
        $this->directory = rtrim(str_replace('\\', '/', $directory), '/');
        $this->normalizer = $normalizer ?? new ItemImageNormalizer();
    }

    public function directory(): string { return $this->directory; }
    public function normalizer(): ItemImageNormalizer { return $this->normalizer; }

    /**
     * Normalize the artwork and publish it under the deterministic item address.
     *
     * @return array{path:string,filename:string,extension:string,mime:string,width:int,height:int,
     *               bytes:int,resized:bool,reencoded:bool}
     */
    public function publish(int $group, int $index, string $bytes, ?string $extension = null): array
    {
        return $this->publishNormalized($group, $index, $this->normalizer->normalize($bytes, $extension));
    }

    /**
     * Publish artwork that was already normalized by the media store.
     *
     * @param array<string,mixed> $normalized
     * @return array{path:string,filename:string,extension:string,mime:string,width:int,height:int,
     *               bytes:int,resized:bool,reencoded:bool}
     */
    public function publishNormalized(int $group, int $index, array $normalized): array
    {
        if ($group < 0 || $group > 255 || $index < 0 || $index > 65535) {
            throw new \DomainException('Choose a valid item image address.');
        }
        $bytes = (string)($normalized['bytes'] ?? '');
        $extension = strtolower((string)($normalized['extension'] ?? ''));
        if ($bytes === '' || !in_array($extension, self::RASTER_EXTENSIONS, true)) {
            throw new \DomainException('The item image could not be published because it is not a supported picture.');
        }
        $root = realpath($this->directory);
        if ($root === false || !is_dir($root) || is_link($this->directory)) {
            throw new \RuntimeException('The public item image directory is unavailable.');
        }
        $filename = $group . '_' . $index . '.' . $extension;
        $destination = $root . DIRECTORY_SEPARATOR . $filename;
        if (is_link($destination)) throw new \RuntimeException('The public item image path is unsafe.');
        $temporary = tempnam($root, '.item-image-');
        if ($temporary === false) throw new \RuntimeException('The item image could not be published.');
        try {
            if (file_put_contents($temporary, $bytes, LOCK_EX) !== strlen($bytes)) {
                throw new \RuntimeException('The item image could not be published.');
            }
            if (!@rename($temporary, $destination)) {
                throw new \RuntimeException('The item image could not be published.');
            }
        } finally {
            if (is_file($temporary)) @unlink($temporary);
        }
        $this->removeShadowed($root, $group, $index, $extension);
        \WebEngine\Backend\Commerce\Domain\Items\ItemImageResolver::invalidateDeploymentAssets();
        return [
            'path' => $destination,
            'filename' => $filename,
            'extension' => $extension,
            'mime' => (string)($normalized['mime'] ?? 'application/octet-stream'),
            'width' => (int)($normalized['width'] ?? 0),
            'height' => (int)($normalized['height'] ?? 0),
            'bytes' => strlen($bytes),
            'resized' => (bool)($normalized['resized'] ?? false),
            'reencoded' => (bool)($normalized['reencoded'] ?? false),
        ];
    }

    /** Remove the raster files of the same address that the published file shadows. */
    private function removeShadowed(string $root, int $group, int $index, string $extension): void
    {
        foreach (self::RASTER_EXTENSIONS as $candidate) {
            if ($candidate === $extension) continue;
            $shadow = $root . DIRECTORY_SEPARATOR . $group . '_' . $index . '.' . $candidate;
            if (is_file($shadow) && !is_link($shadow)) @unlink($shadow);
        }
    }
}
