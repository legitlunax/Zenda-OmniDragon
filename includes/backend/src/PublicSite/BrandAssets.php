<?php
declare(strict_types=1);
namespace WebEngine\Backend\PublicSite;

/** Branding has different budgets from commerce sprites and never passes source bytes through. */
final class BrandAssets
{
    public const MAX_BYTES = 1048576;
    private string $directory;
    public function __construct(string $directory) { $this->directory = rtrim($directory, '/\\'); }

    public static function filename($value): bool
    {
        return is_string($value) && preg_match('/\A[a-f0-9]{64}\.png\z/D', $value) === 1;
    }

    public function upload(string $purpose, array $file): array
    {
        if (($file['error'] ?? null) !== UPLOAD_ERR_OK || !is_int($file['size'] ?? null)
            || $file['size'] < 1 || $file['size'] > self::MAX_BYTES || !is_string($file['tmp_name'] ?? null)
            || !is_uploaded_file($file['tmp_name'])) throw new \DomainException('Select a valid upload of at most 1 MiB.');
        $bytes = @file_get_contents($file['tmp_name'], false, null, 0, self::MAX_BYTES + 1);
        if (!is_string($bytes) || strlen($bytes) !== $file['size']) throw new \DomainException('The upload could not be read.');
        // Client filenames, extensions and MIME declarations never select a storage path or decoder.
        return $this->normalize($purpose, $bytes);
    }

    public function normalize(string $purpose, string $bytes): array
    {
        $limits = ['logo'=>[2048, 2048, 2097152], 'favicon'=>[512, 512, 262144], 'background'=>[4096, 2160, 8388608]];
        if (!isset($limits[$purpose])) throw new \DomainException('Choose a supported asset purpose.');
        if ($bytes === '' || strlen($bytes) > self::MAX_BYTES) throw new \DomainException('Images must be at most 1 MiB.');
        if (!function_exists('imagecreatefromstring') || !class_exists('finfo')) throw new \DomainException('Brand uploads require GD and Fileinfo.');
        $info = @getimagesizefromstring($bytes);
        $allowed = $purpose === 'favicon' ? [IMAGETYPE_PNG=>'image/png'] : [IMAGETYPE_PNG=>'image/png', IMAGETYPE_JPEG=>'image/jpeg', IMAGETYPE_WEBP=>'image/webp'];
        $mime = (new \finfo(FILEINFO_MIME_TYPE))->buffer($bytes);
        if (!is_array($info) || !isset($allowed[$info[2]]) || $allowed[$info[2]] !== $mime) throw new \DomainException('Use PNG for favicons; PNG, JPEG or WebP for other brand images.');
        [$maxWidth, $maxHeight, $maxPixels] = $limits[$purpose];
        if ($info[0] < 1 || $info[1] < 1 || $info[0] > $maxWidth || $info[1] > $maxHeight || $info[0] * $info[1] > $maxPixels) throw new \DomainException('Image dimensions exceed this asset budget.');
        if ($purpose === 'favicon' && ($info[0] !== $info[1] || $info[0] < 16)) throw new \DomainException('Favicons must be square, from 16 to 512 pixels.');
        $memory = ini_get('memory_limit');
        $available = self::iniBytes((string)$memory);
        if ($available > 0 && memory_get_usage(true) + strlen($bytes) * 3 + $info[0] * $info[1] * 10 + 16777216 > $available) throw new \DomainException('Not enough image-processing memory. Use a smaller image.');
        $image = @imagecreatefromstring($bytes);
        if ($image === false) throw new \DomainException('The image is malformed or its decoder is unavailable.');
        ob_start();
        try {
            imagealphablending($image, false); imagesavealpha($image, true);
            if (!imagepng($image, null, 6)) throw new \DomainException('The image could not be encoded.');
            $encoded = (string)ob_get_contents();
        } finally { ob_end_clean(); imagedestroy($image); }
        if (strlen($encoded) > 8388608) throw new \DomainException('The decoded image is too large to publish.');
        return ['filename'=>hash('sha256', $encoded).'.png', 'width'=>$info[0], 'height'=>$info[1], 'bytes'=>$encoded];
    }

    public static function iniBytes(string $value): int
    {
        $value = trim($value);
        if ($value === '-1') return -1;
        $suffix = strtolower(substr($value, -1));
        return (int)((float)$value * (['k'=>1024, 'm'=>1048576, 'g'=>1073741824][$suffix] ?? 1));
    }

    /** Immutable files are published before the single atomic configuration switch. No deletion API. */
    public function publish(array $image): array
    {
        if (!self::filename($image['filename'] ?? null) || !is_string($image['bytes'] ?? null)
            || hash('sha256', $image['bytes']).'.png' !== $image['filename']) throw new \DomainException('Invalid normalized asset.');
        $root = realpath($this->directory);
        if ($root === false || is_link($this->directory) || !is_file($root.'/.htaccess')) throw new \RuntimeException('The brand asset directory is unavailable or unprotected.');
        $path = $root.'/'.$image['filename'];
        if (is_link($path)) throw new \RuntimeException('The brand asset destination is unavailable.');
        if (is_file($path)) {
            if (!hash_equals(substr($image['filename'], 0, 64), (string)hash_file('sha256', $path))) throw new \RuntimeException('An existing brand asset failed its integrity check.');
        } else {
            $temporary = tempnam($root, '.brand-');
            if ($temporary === false) throw new \RuntimeException('Brand asset storage is not writable.');
            try {
                if (file_put_contents($temporary, $image['bytes'], LOCK_EX) !== strlen($image['bytes'])) throw new \RuntimeException('Brand asset storage is not writable.');
                @chmod($temporary, 0644);
                if (!@rename($temporary, $path)) throw new \RuntimeException('The brand asset could not be published.');
            } finally { if (is_file($temporary)) @unlink($temporary); }
        }
        return ['filename'=>$image['filename'], 'width'=>$image['width'], 'height'=>$image['height']];
    }
}