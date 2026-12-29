<?php
declare(strict_types=1);
namespace WebEngine\Backend\Omniversal\Items;

/**
 * The item codec vocabulary: one canonical identifier per codec and one
 * binary cell width per codec.
 *
 * The codecs themselves live in this package, so the fact that connects an
 * identifier to a cell width belongs here as well. Every consumer that has
 * to answer "how wide is this codec" reads this catalog, so a contract, a
 * setting and a decoder cannot disagree about the width of one codec.
 */
final class ItemCodecCatalog
{
    /** @var array<string,int> The canonical identifier and the cell width of every supported codec. */
    private const WIDTHS = [
        'kayito97k-10' => 10,
        'muemu-16' => 16,
        'mudevs-25' => 25,
        'custom-32' => 32,
    ];

    /** @var array<string,list<string>> Every accepted spelling of a canonical identifier. */
    private const ALIASES = [
        'kayito97k-10' => ['kayito97k-10', 'legacy_10byte', '10', '10byte'],
        'muemu-16' => ['muemu-16', 'extended_16byte', '16', '16byte'],
        'mudevs-25' => ['mudevs-25', 's21_25byte', '25', '25byte', 'mudevs-s21-25byte-v1'],
        'custom-32' => ['custom-32', 'modern_32byte', '32', '32byte', 'muemu16-serial64-tailff-v1',
            'mudevs-s21-32byte-v1', 'modern32-serial64-tailff-v1'],
    ];

    /**
     * The canonical identifier of a codec.
     *
     * An unknown identifier is returned in its normalized spelling instead of
     * being guessed, so a caller can report it as unsupported evidence.
     */
    public static function normalize(string $codecId): string
    {
        $lower = strtolower(trim($codecId));
        foreach (self::ALIASES as $canonical => $aliases) {
            if (in_array($lower, $aliases, true)) return $canonical;
        }
        return $lower;
    }

    /** Whether a codec identifier names a supported codec. */
    public static function isKnown(string $codecId): bool
    {
        return array_key_exists(self::normalize($codecId), self::WIDTHS);
    }

    /**
     * The binary cell width of a codec.
     *
     * An unsupported codec has no width, so the caller fails closed instead of
     * reading a cell size that no codec implements.
     */
    public static function width(string $codecId): int
    {
        $canonical = self::normalize($codecId);
        if (!array_key_exists($canonical, self::WIDTHS)) {
            throw new \DomainException('Unknown codec byte width for: ' . $codecId);
        }
        return self::WIDTHS[$canonical];
    }

    /** @return array<string,int> Every supported codec and its cell width. */
    public static function widths(): array
    {
        return self::WIDTHS;
    }
}
