<?php
declare(strict_types=1);
namespace WebEngine\Backend\Commerce\Application;

/**
 * The one idempotency key policy of Commerce Core.
 *
 * The ledger replays the original receipt when the same key arrives again,
 * so a key has to identify the purchase intent rather than the attempt. Three
 * places need that rule and used to hold their own copy of it: the two
 * application contracts, and the checkout forms a page renders. They share it
 * here so a key minted by the market and a key minted by a market form are
 * indistinguishable downstream.
 *
 * The shape is the shape the ledger already accepts, so a key that passes
 * here cannot be refused later by the domain.
 */
final class IdempotencyKey
{
    /**
     * The shape the ledger accepts. The domain validates the same shape.
     */
    public const PATTERN = '/\A[A-Za-z0-9_.:-]{8,64}\z/D';

    private function __construct()
    {
    }

    /**
     * A usable key, or null when the value is not one.
     * @param mixed $value
     */
    public static function normalize($value): ?string
    {
        if (!is_string($value)) {
            return null;
        }
        $key = trim($value);
        return preg_match(self::PATTERN, $key) === 1 ? $key : null;
    }

    /**
     * Whether a value is usable as an idempotency key.
     * @param mixed $value
     */
    public static function isValid($value): bool
    {
        return self::normalize($value) !== null;
    }

    /**
     * A fresh key. Every call identifies a different intent.
     */
    public static function mint(string $prefix = 'cc'): string
    {
        return self::prefix($prefix) . '-' . bin2hex(random_bytes(16));
    }

    /**
     * The key of one intent: the supplied key when it is usable, otherwise a
     * new one. A request that carries no key is a first attempt.
     */
    public static function fromInput(array $input, string $prefix = 'cc'): string
    {
        return self::normalize($input['idempotency_key'] ?? null) ?? self::mint($prefix);
    }

    /**
     * A prefix stays inside the shape, so a caller-supplied prefix cannot
     * produce a key the ledger would refuse.
     */
    private static function prefix(string $prefix): string
    {
        $clean = strtolower(trim($prefix));
        $clean = preg_replace('/[^a-z0-9]/', '', $clean) ?? '';
        return $clean === '' ? 'cc' : substr($clean, 0, 16);
    }
}
