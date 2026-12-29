<?php
declare(strict_types=1);
namespace WebEngine\Backend\Commerce\Domain\Items;

/**
 * One ingest rule for every item image, shared by the media store, the gallery
 * importer and the public template directory.
 *
 * Artwork that already fits the display budget is kept byte for byte, so nothing
 * is re-encoded twice and no legacy sprite loses quality. Oversized or heavy
 * artwork is downscaled to the configured edge and re-encoded as the smaller of a
 * lossless PNG and a high quality WebP, so no module keeps an HD copy of the
 * same picture and the webshop never renders a multi megabyte sprite.
 */
final class ItemImageNormalizer
{
    /** Longest side kept for a stored item image. */
    public const DEFAULT_MAX_EDGE = 512;
    public const MIN_MAX_EDGE = 64;
    public const MAX_MAX_EDGE = 4096;

    /** A file above this size is re-encoded even when its dimensions already fit. */
    public const DEFAULT_MAX_BYTES = 262144;
    public const MIN_MAX_BYTES = 16384;
    public const MAX_MAX_BYTES = 8388608;

    public const WEBP_QUALITY = 86;
    public const PNG_COMPRESSION = 9;

    /** Formats that can be published without a re-encode. */
    public const PASSTHROUGH_FORMATS = ['png', 'webp', 'gif'];

    private int $maxEdge;
    private int $maxBytes;

    public function __construct(int $maxEdge = self::DEFAULT_MAX_EDGE, int $maxBytes = self::DEFAULT_MAX_BYTES)
    {
        $this->maxEdge = max(self::MIN_MAX_EDGE, min(self::MAX_MAX_EDGE, $maxEdge));
        $this->maxBytes = max(self::MIN_MAX_BYTES, min(self::MAX_MAX_BYTES, $maxBytes));
    }

    public function maxEdge(): int { return $this->maxEdge; }
    public function maxBytes(): int { return $this->maxBytes; }

    /** True when the bytes decode as a supported raster image. */
    public function isImage(string $bytes): bool
    {
        if ($bytes === '') return false;
        $info = $this->probe($bytes);
        if ($info === null || $this->formatFor((int)($info[2] ?? 0)) === null) return false;
        return $this->decode($bytes) !== null;
    }

    /**
     * Normalize one image.
     *
     * @return array{bytes:string,extension:string,mime:string,width:int,height:int,
     *               original_bytes:int,original_width:int,original_height:int,
     *               source_format:string,resized:bool,reencoded:bool}
     */
    public function normalize(string $bytes, ?string $sourceExtension = null): array
    {
        if ($bytes === '') throw new \DomainException('The item image is empty.');
        $info = $this->probe($bytes);
        if ($info === null) throw new \DomainException('The item image could not be read.');
        $width = (int)($info[0] ?? 0);
        $height = (int)($info[1] ?? 0);
        if ($width < 1 || $height < 1) throw new \DomainException('The item image has no usable pixels.');
        $format = $this->formatFor((int)($info[2] ?? 0)) ?? $this->formatFromExtension($sourceExtension);
        if ($format === null) throw new \DomainException('The item image format is not supported.');

        $original = [
            'original_bytes' => strlen($bytes),
            'original_width' => $width,
            'original_height' => $height,
            'source_format' => $format,
        ];
        $oversized = max($width, $height) > $this->maxEdge;
        $heavyweight = strlen($bytes) > $this->maxBytes;
        $publishable = in_array($format, self::PASSTHROUGH_FORMATS, true);

        if (!$oversized && !$heavyweight && $publishable) {
            return $this->unchanged($original, $bytes, $format, $width, $height);
        }

        $reencoded = $this->recode($bytes, $width, $height, $oversized);
        if (!$oversized && $publishable && strlen($reencoded['bytes']) >= strlen($bytes)) {
            // The re-encode did not pay off, so the original picture is kept.
            return $this->unchanged($original, $bytes, $format, $width, $height);
        }
        return $original + [
            'bytes' => $reencoded['bytes'],
            'extension' => $reencoded['extension'],
            'mime' => $this->mimeFor($reencoded['extension']),
            'width' => $reencoded['width'],
            'height' => $reencoded['height'],
            'resized' => $oversized,
            'reencoded' => true,
        ];
    }

    /**
     * The picture is kept exactly as it was supplied.
     *
     * @param array<string,mixed> $original
     * @return array<string,mixed>
     */
    private function unchanged(array $original, string $bytes, string $format, int $width, int $height): array
    {
        return $original + [
            'bytes' => $bytes,
            'extension' => $format,
            'mime' => $this->mimeFor($format),
            'width' => $width,
            'height' => $height,
            'resized' => false,
            'reencoded' => false,
        ];
    }

    /**
     * Decode, downscale and re-encode one image.
     *
     * @return array{bytes:string,extension:string,width:int,height:int}
     */
    private function recode(string $bytes, int $width, int $height, bool $resize): array
    {
        if (!function_exists('imagecreatefromstring')) {
            throw new \RuntimeException('The GD extension is required to normalize item images.');
        }
        // The picture is validated here, so a decoder diagnostic must not escape
        // as a warning into the surrounding application.
        set_error_handler(static function (): bool { return true; });
        try {
            $source = $this->decode($bytes);
            if ($source === null) throw new \DomainException('The item image could not be decoded.');
            try {
                $source = $this->preserveTransparency($source, $width, $height);
                if ($resize) {
                    $scale = $this->maxEdge / max($width, $height);
                    $targetWidth = max(1, (int)round($width * $scale));
                    $targetHeight = max(1, (int)round($height * $scale));
                } else {
                    $targetWidth = $width;
                    $targetHeight = $height;
                }
                $canvas = imagecreatetruecolor($targetWidth, $targetHeight);
                if ($canvas === false) throw new \RuntimeException('The item image could not be prepared.');
                try {
                    imagealphablending($canvas, false);
                    imagesavealpha($canvas, true);
                    $clear = imagecolorallocatealpha($canvas, 0, 0, 0, 127);
                    imagefilledrectangle($canvas, 0, 0, $targetWidth, $targetHeight, $clear);
                    if (!imagecopyresampled($canvas, $source, 0, 0, 0, 0, $targetWidth, $targetHeight, $width, $height)) {
                        throw new \RuntimeException('The item image could not be resized.');
                    }
                    $encoded = $this->encodeSmallest($canvas);
                } finally {
                    imagedestroy($canvas);
                }
            } finally {
                imagedestroy($source);
            }
        } finally {
            restore_error_handler();
        }
        return $encoded + ['width' => $targetWidth, 'height' => $targetHeight];
    }

    /**
     * Palette artwork loses its transparent index on some GD releases, so the
     * transparency is restored explicitly before the picture is resampled.
     *
     * @param resource|\GdImage $image
     * @return resource|\GdImage
     */
    private function preserveTransparency($image, int $width, int $height)
    {
        if (imageistruecolor($image)) return $image;
        $transparentIndex = imagecolortransparent($image);
        $transparentRgb = null;
        if ($transparentIndex >= 0) {
            $rgb = imagecolorsforindex($image, $transparentIndex);
            $transparentRgb = [(int)$rgb['red'], (int)$rgb['green'], (int)$rgb['blue']];
        }
        $converted = @imagepalettetotruecolor($image);
        if (is_resource($converted) || $converted instanceof \GdImage) {
            @imagedestroy($image);
            $image = $converted;
        }
        if ($transparentRgb === null) return $image;
        for ($y = 0; $y < $height; $y++) {
            for ($x = 0; $x < $width; $x++) {
                $color = imagecolorat($image, $x, $y);
                if ((($color >> 24) & 0x7F) !== 0) continue;
                if ((($color >> 16) & 0xFF) !== $transparentRgb[0]) continue;
                if ((($color >> 8) & 0xFF) !== $transparentRgb[1]) continue;
                if (($color & 0xFF) !== $transparentRgb[2]) continue;
                imagesetpixel($image, $x, $y, imagecolorallocatealpha($image, $transparentRgb[0], $transparentRgb[1], $transparentRgb[2], 127));
            }
        }
        return $image;
    }

    /**
     * Encode the canvas as PNG and as WebP and keep the smaller representation.
     *
     * @param resource|\GdImage $canvas
     * @return array{bytes:string,extension:string}
     */
    private function encodeSmallest($canvas): array
    {
        $candidates = [];
        $png = $this->capture(static function () use ($canvas) {
            return imagepng($canvas, null, self::PNG_COMPRESSION);
        });
        if ($png !== null) $candidates['png'] = $png;
        if (function_exists('imagewebp')) {
            $webp = $this->capture(static function () use ($canvas) {
                return imagewebp($canvas, null, self::WEBP_QUALITY);
            });
            if ($webp !== null) $candidates['webp'] = $webp;
        }
        if (!$candidates) throw new \RuntimeException('The item image could not be encoded.');
        $extension = (string)array_key_first($candidates);
        $best = $candidates[$extension];
        foreach ($candidates as $candidateExtension => $candidateBytes) {
            if (strlen($candidateBytes) < strlen($best)) {
                $best = $candidateBytes;
                $extension = $candidateExtension;
            }
        }
        return ['bytes' => $best, 'extension' => $extension];
    }

    /** Run an encoder and capture its bytes without leaking the output buffer. */
    private function capture(callable $encoder): ?string
    {
        $level = ob_get_level();
        ob_start();
        set_error_handler(static function (): bool { return true; });
        try {
            $ok = $encoder();
        } catch (\Throwable $error) {
            while (ob_get_level() > $level) ob_end_clean();
            restore_error_handler();
            throw $error;
        }
        restore_error_handler();
        $output = ob_get_clean();
        while (ob_get_level() > $level) ob_end_clean();
        if ($ok === false || !is_string($output)) return null;
        return $output;
    }

    /**
     * Decode a picture without letting a decoder diagnostic escape as a warning.
     *
     * @return resource|\GdImage|null
     */
    private function decode(string $bytes)
    {
        if (!function_exists('imagecreatefromstring')) {
            throw new \RuntimeException('The GD extension is required to normalize item images.');
        }
        set_error_handler(static function (): bool { return true; });
        try {
            $image = imagecreatefromstring($bytes);
        } finally {
            restore_error_handler();
        }
        return $image === false ? null : $image;
    }

    /**
     * Read the picture header without letting a decoder diagnostic escape.
     *
     * @return array<int,mixed>|null
     */
    private function probe(string $bytes): ?array
    {
        set_error_handler(static function (): bool { return true; });
        try {
            $info = getimagesizefromstring($bytes);
        } finally {
            restore_error_handler();
        }
        return is_array($info) ? $info : null;
    }

    private function formatFor(int $type): ?string
    {
        $map = [];
        if (defined('IMAGETYPE_PNG')) $map[IMAGETYPE_PNG] = 'png';
        if (defined('IMAGETYPE_GIF')) $map[IMAGETYPE_GIF] = 'gif';
        if (defined('IMAGETYPE_JPEG')) $map[IMAGETYPE_JPEG] = 'jpg';
        if (defined('IMAGETYPE_WEBP')) $map[IMAGETYPE_WEBP] = 'webp';
        return $map[$type] ?? null;
    }

    private function formatFromExtension(?string $extension): ?string
    {
        $declared = strtolower(trim((string)$extension));
        if ($declared === '') return null;
        if ($declared === 'jpeg') $declared = 'jpg';
        return in_array($declared, ['png', 'gif', 'jpg', 'webp'], true) ? $declared : null;
    }

    private function mimeFor(string $format): string
    {
        $map = ['png' => 'image/png', 'webp' => 'image/webp', 'gif' => 'image/gif', 'jpg' => 'image/jpeg'];
        return $map[$format] ?? 'application/octet-stream';
    }
}
