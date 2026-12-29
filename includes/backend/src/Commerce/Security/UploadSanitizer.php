<?php
declare(strict_types=1);
namespace WebEngine\Backend\Commerce\Security;

/** Uploaded definitions are data; the original upload name never becomes a path. */
final class UploadSanitizer
{
    public const MAX_BYTES = 8388608;
    /** High definition artwork is accepted on input and downscaled on ingest. */
    public const MAX_IMAGE_BYTES = 16777216;
    public const MAX_IMAGE_EDGE = 4096;
    private $uploaded;
    public function __construct(?callable $uploadedFileVerifier = null) { $this->uploaded = $uploadedFileVerifier ?? 'is_uploaded_file'; }

    public function inspect(array $upload, string $kind): array
    {
        if (!in_array($kind, ['definition', 'image'], true)) throw new \InvalidArgumentException('Unknown upload kind.');
        $path = $upload['tmp_name'] ?? null; $name = $upload['name'] ?? null;
        if (($upload['error'] ?? null) !== UPLOAD_ERR_OK || !is_string($path) || !is_string($name) || !($this->uploaded)($path) || !is_file($path) || is_link($path)) {
            throw new \DomainException('Choose a valid uploaded file.');
        }
        clearstatcache(true,$path);$size = filesize($path);
        $maxBytes = $kind === 'image' ? self::MAX_IMAGE_BYTES : self::MAX_BYTES;
        if (!is_int($size) || $size < 1 || $size > $maxBytes) throw new \DomainException($kind === 'image'
            ? 'Images must contain between 1 byte and 16 MiB.'
            : 'Uploads must contain between 1 byte and 8 MiB.');
        $extension = strtolower(pathinfo($name, PATHINFO_EXTENSION));
        $mime = (new \finfo(FILEINFO_MIME_TYPE))->file($path);
        $allowed = $kind === 'definition'
            ? ['txt' => ['text/plain', 'application/octet-stream'], 'xml' => ['text/plain', 'text/xml', 'application/xml']]
            : ['png' => ['image/png'], 'webp' => ['image/webp'], 'gif' => ['image/gif']];
        if (!isset($allowed[$extension]) || !in_array($mime, $allowed[$extension], true)) throw new \DomainException('The file extension and detected content type must match an allowed format.');
        $bytes = file_get_contents($path);
        if (!is_string($bytes) || strlen($bytes) !== $size) throw new \RuntimeException('The uploaded file could not be read.');
        if ($kind === 'definition') {
            if (strpos($bytes, "\0") !== false || preg_match('/<\?(?:php|=)|<!DOCTYPE|<!ENTITY/i', $bytes)) throw new \DomainException('Definitions cannot contain executable code, DTDs, entities or binary data.');
        } else {
            $image = @getimagesize($path);
            if (!is_array($image) || ($image['mime'] ?? '') !== $mime || $image[0] < 1 || $image[1] < 1 || $image[0] > self::MAX_IMAGE_EDGE || $image[1] > self::MAX_IMAGE_EDGE) {
                throw new \DomainException('Item images must be valid PNG/WebP/GIF files no larger than ' . self::MAX_IMAGE_EDGE . ' pixels per side.');
            }
            // Refuse polyglots even when an image decoder accepts their header.
            if (preg_match('/<\?(?:php|=)/i', $bytes)) throw new \DomainException('The image contains executable content.');
        }
        return ['bytes' => $bytes, 'extension' => $extension, 'mime' => $mime, 'sha256' => hash('sha256', $bytes)];
    }

    public function storeImage(array $upload, string $directory, int $group, int $index): array
    {
        if ($group < 0 || $group > 255 || $index < 0 || $index > 65535) throw new \DomainException('Choose a valid item image address.');
        $image = $this->inspect($upload, 'image');
        $root = realpath($directory);
        if ($root === false || !is_dir($root) || is_link($directory)) throw new \RuntimeException('The managed item-image directory is unavailable.');
        $filename = $group.'_'.$index.'.'.$image['extension']; $destination = $root.DIRECTORY_SEPARATOR.$filename;
        if (is_link($destination)) throw new \RuntimeException('The managed image path is unsafe.');
        $temporary = tempnam($root, '.image-');
        if ($temporary === false) throw new \RuntimeException('The item image could not be stored.');
        try {
            if (file_put_contents($temporary, $image['bytes'], LOCK_EX) !== strlen($image['bytes']) || !rename($temporary, $destination)) throw new \RuntimeException('The item image could not be stored.');
        } finally { if (is_file($temporary)) unlink($temporary); }
        unset($image['bytes']); return $image + ['filename' => $filename];
    }
}
