<?php
declare(strict_types=1);
namespace WebEngine\Backend\Commerce\Application;

/** Read-only browse input rules; never used to validate a commerce mutation. */
final class BrowseInput
{
    public static function firstText(array $input, array $keys): ?string
    {
        foreach ($keys as $key) {
            $value = $input[$key] ?? null;
            if (is_string($value) && trim($value) !== '') return trim($value);
        }
        return null;
    }

    /** Preserve scalar coercion while refusing compound values and booleans. */
    public static function positiveInt($value, int $default, ?int $maximum = null): int
    {
        if (!is_string($value) && !is_int($value) && !is_float($value)) return $default;
        $number = max(1, (int)$value);
        return $maximum === null ? $number : min($maximum, $number);
    }
}