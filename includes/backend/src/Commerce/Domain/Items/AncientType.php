<?php
declare(strict_types=1);
namespace WebEngine\Backend\Commerce\Domain\Items;

/**
 * The ancient option an item carries.
 *
 * Mu Online keeps the ancient option in one byte of the item, and that byte
 * is not a switch. Two native sources agree on the values:
 *
 *  - The GM item table lists every ancient set item with a final column of
 *    5 or 6, and the value varies from piece to piece inside one set.
 *  - The in-game /item command lists the set parameter as 0 none, 5 T1,
 *    6 T2, 9 T1 +10, 10 T2 +10, 20 T3 +5, 24 T4 +5, 36 T3 +10, 40 T4 +10.
 *  - The /make command takes the same value as its eighth parameter:
 *    /make <Group> <item> <level> <skill> <luck> <option> <exe> <set> <socket>
 *
 * Two types are supported here: 5 and 6. Everything else is refused by the
 * choice, so a product, a package member or a custom order cannot carry an
 * ancient option this platform does not know.
 *
 * The byte itself stays structural. A codec still writes whatever byte an
 * item carries, because an item read back from a game database keeps the
 * value it was stored with even when that value is outside this list. What
 * this class owns is the choice, not the layout.
 */
final class AncientType
{
    /** No ancient option. */
    public const NONE = 0;
    /** The first ancient type. */
    public const TIER_ONE = 5;
    /** The second ancient type. */
    public const TIER_TWO = 6;
    /** Every ancient type this platform supports. */
    public const TYPES = [self::TIER_ONE, self::TIER_TWO];

    /**
     * The type an item carries when an ancient option is allowed but no type
     * was chosen.
     *
     * A surface that offers the ancient option and does not ask which type
     * it wants uses this one, so the byte it writes is never a guess.
     */
    public const HIGHEST = self::TIER_TWO;

    /** Whether a value is an ancient option this platform supports. */
    public static function isSupported(int $value): bool
    {
        return $value === self::NONE || in_array($value, self::TYPES, true);
    }

    /**
     * The ancient option a request carries.
     *
     * A switch is not a type. The catalogue used to store a boolean, and a
     * boolean is refused rather than quietly turned into one of the two
     * types, because choosing the type is the operator's decision.
     *
     * @param mixed $value
     * @throws \DomainException when the value is not an ancient option
     */
    public static function normalize($value): int
    {
        if (is_bool($value)) {
            // false is the absence of an option; true is a switch that never
            // said which type the item carried.
            if ($value === false) return self::NONE;
            throw new \DomainException(self::message());
        }
        if ($value === null) return self::NONE;
        if (is_string($value)) {
            $value = trim($value);
            if ($value === '') return self::NONE;
        }
        if (!is_int($value) && !(is_string($value) && preg_match('/\A[0-9]{1,3}\z/D', $value))) {
            throw new \DomainException(self::message());
        }
        $number = (int)$value;
        if (!self::isSupported($number)) {
            throw new \DomainException(self::message());
        }
        return $number;
    }

    /**
     * The tier an ancient type belongs to.
     *
     * A value this platform does not know has no tier: it is reported as
     * unknown rather than guessed at.
     */
    public static function tier(int $value): ?int
    {
        if ($value === self::TIER_ONE) return 1;
        if ($value === self::TIER_TWO) return 2;
        return null;
    }

    /**
     * The name an ancient value is shown under.
     *
     * The value is always part of the name, because the byte is what a
     * GameServer reads. The tier is what the native /item table calls it.
     */
    public static function label(int $value): string
    {
        if ($value === self::NONE) return 'None';
        if ($value === self::TIER_ONE) return 'Type 5 (Tier I)';
        if ($value === self::TIER_TWO) return 'Type 6 (Tier II)';
        return 'Type ' . $value;
    }

    /** The choices an ancient option is offered under. */
    public static function choices(): array
    {
        $choices = [self::NONE => 'None'];
        foreach (self::TYPES as $type) {
            $choices[$type] = self::label($type);
        }
        return $choices;
    }

    /**
     * The short name an ancient value is listed under.
     *
     * Used where a row of options is shown and the byte is what matters.
     */
    public static function summary(int $value): string
    {
        return $value === self::NONE ? 'None' : 'Ancient ' . $value;
    }

    /**
     * The choices an ancient option is offered under, with a stored value
     * this platform does not know kept visible.
     *
     * A value that is not a type is never hidden and never replaced. The
     * operator sees the value the row carries and chooses a real type.
     *
     * @param mixed $current
     * @return array<int,string>
     */
    public static function choicesFor($current): array
    {
        $choices = self::choices();
        $value = is_numeric($current) ? (int)$current : self::NONE;
        if (!isset($choices[$value])) {
            $choices[$value] = 'Unrecognised value (' . $value . ') - choose a type';
        }
        return $choices;
    }

    private static function message(): string
    {
        return 'Choose an ancient option: none, type 5 or type 6.';
    }
}
