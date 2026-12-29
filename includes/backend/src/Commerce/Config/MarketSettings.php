<?php
declare(strict_types=1);
namespace WebEngine\Backend\Commerce\Config;

/**
 * Player Item Market configuration: one vocabulary, one owner.
 *
 * The market kept its defaults in the constructor of the service, where
 * nobody could read them, nothing refused a malformed one, and a typo in a
 * key was silently ignored. They live here now, so the values have an
 * owner, a configuration that is not a configuration is refused before the
 * market is built, and a consumer that reads the market's limits reads the
 * same numbers the market uses.
 *
 * The allowed currencies are deliberately not a default here. Which
 * currencies the market may price in is the currency registry's decision,
 * not a number this class owns. A deployment may name its own list, and
 * then that list is the deployment's declaration.
 */
final class MarketSettings
{
    /** @var array<string,mixed> The market configuration a deployment starts from. */
    public const DEFAULTS = [
        'enabled' => true,
        'check_schema' => true,
        'fee_percent' => 5,
        'min_price' => 1,
        'max_price' => 2000000000,
        'min_duration_days' => 1,
        'max_duration_days' => 30,
        'default_duration_days' => 7,
        'pin_enabled' => true,
    ];

    /** @var array<string,array{min:int,max:int}> The numbers the platform bounds. */
    public const NUMERIC = [
        'fee_percent' => ['min' => 0, 'max' => 100],
        'min_price' => ['min' => 1, 'max' => 2000000000],
        'max_price' => ['min' => 1, 'max' => 2000000000],
        'min_duration_days' => ['min' => 1, 'max' => 365],
        'max_duration_days' => ['min' => 1, 'max' => 365],
        'default_duration_days' => ['min' => 1, 'max' => 365],
    ];

    /** @var array<int,string> The settings that are switches. */
    public const FLAGS = ['enabled', 'check_schema', 'pin_enabled'];

    /**
     * The market configuration a deployment starts from.
     *
     * @return array<string,mixed>
     */
    public static function defaults(): array
    {
        return self::DEFAULTS;
    }

    /**
     * The market configuration, complete and checked.
     *
     * The allowed currencies are returned as null when the deployment named
     * none, which is the market's signal that the currency registry decides.
     *
     * @param array<string,mixed> $config
     * @return array<string,mixed>
     */
    public static function validate(array $config): array
    {
        $unknown = array_diff(array_keys($config), array_keys(self::DEFAULTS), ['allowed_currencies']);
        if ($unknown) {
            throw new \DomainException('Unknown Player Item Market setting: '.implode(', ', $unknown).'.');
        }
        $next = array_replace(self::DEFAULTS, $config);
        foreach (self::FLAGS as $flag) {
            if (!is_bool($next[$flag])) {
                throw new \DomainException('The Player Item Market setting "'.$flag.'" must be a boolean.');
            }
        }
        foreach (self::NUMERIC as $key => $bounds) {
            $value = $next[$key];
            if (!is_int($value) || $value < $bounds['min'] || $value > $bounds['max']) {
                throw new \DomainException('The Player Item Market setting "'.$key.'" must be an integer between '.$bounds['min'].' and '.$bounds['max'].'.');
            }
        }
        if ($next['min_price'] > $next['max_price']) {
            throw new \DomainException('The Player Item Market minimum price cannot be above its maximum price.');
        }
        if ($next['min_duration_days'] > $next['max_duration_days']) {
            throw new \DomainException('The Player Item Market minimum duration cannot be above its maximum duration.');
        }
        if ($next['default_duration_days'] < $next['min_duration_days'] || $next['default_duration_days'] > $next['max_duration_days']) {
            throw new \DomainException('The Player Item Market default duration must be between its minimum and its maximum.');
        }
        $next['allowed_currencies'] = self::currencies($config['allowed_currencies'] ?? null);
        return $next;
    }

    /**
     * The currencies a deployment named, or null when it named none.
     *
     * @param mixed $value
     * @return array<int,string>|null
     */
    public static function currencies($value): ?array
    {
        if ($value === null) {
            return null;
        }
        if (!is_array($value) || count($value) > 32) {
            throw new \DomainException('The Player Item Market currency list must be a list of at most 32 currency codes.');
        }
        $codes = [];
        foreach ($value as $code) {
            if (!is_string($code)) {
                throw new \DomainException('The Player Item Market currency list must hold currency codes.');
            }
            $code = strtoupper(trim($code));
            if (!preg_match('/\A[A-Z][A-Z0-9_]{0,19}\z/D', $code)) {
                throw new \DomainException('The Player Item Market currency list must hold uppercase currency codes.');
            }
            if (!in_array($code, $codes, true)) {
                $codes[] = $code;
            }
        }
        return $codes;
    }
}
