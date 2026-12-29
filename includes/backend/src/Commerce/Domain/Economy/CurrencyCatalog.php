<?php
declare(strict_types=1);
namespace WebEngine\Backend\Commerce\Domain\Economy;

/**
 * The single currency vocabulary of Commerce Core.
 *
 * Commerce Core's Currencies page owns the registry: every currency the
 * economy, the Player Market and the Webshop may use is declared there with
 * its physical mapping and its active flag. Custom coins carry the title of
 * the backend currency they are bound to, so no shop coin is ever named in
 * source code and adding a currency never needs a code change.
 *
 * Consumers read the catalog; they never merge a second, parallel list.
 */
final class CurrencyCatalog
{
    /**
     * Native MU currencies and their display titles.
     *
     * These are structural to every MU Online schema (warehouse and
     * character money), not optional shop coins, so their presentation is
     * declared once here instead of in every consumer.
     */
    public const NATIVE_TITLES = [
        'ZEN' => 'Zen',
        'CHAR_ZEN' => 'Character Zen',
    ];

    /** @var array<string,array<string,mixed>> Registry keyed by uppercase code. */
    private array $registry = [];

    /** @param array<string,array<string,mixed>> $registry Commerce Core currency registry. */
    public function __construct(array $registry = [])
    {
        foreach ($registry as $code => $entry) {
            if (!is_string($code) || !is_array($entry)) {
                continue;
            }
            $normalized = strtoupper(trim($code));
            if ($normalized === '') {
                continue;
            }
            $this->registry[$normalized] = $entry;
        }
    }

    /** @return array<string,array<string,mixed>> Every registered currency. */
    public function registry(): array
    {
        return $this->registry;
    }

    /**
     * Registered currencies the deployment has enabled.
     *
     * @return array<string,array{code:string,name:string,owner:string,database:string,table:string,column:string,maximum:int,default:bool,is_native:bool}>
     */
    public function active(): array
    {
        $active = [];
        foreach ($this->registry as $code => $entry) {
            if (empty($entry['active'])) {
                continue;
            }
            $active[$code] = $this->describe($code, $entry);
        }
        return $active;
    }

    /**
     * Every registered currency, enabled or not.
     *
     * @return array<string,array{code:string,name:string,owner:string,database:string,table:string,column:string,maximum:int,default:bool,is_native:bool}>
     */
    public function all(): array
    {
        $all = [];
        foreach ($this->registry as $code => $entry) {
            $all[$code] = $this->describe($code, $entry);
        }
        return $all;
    }

    /**
     * Enabled currencies as code => "Label (CODE)", ready for a selector.
     *
     * @return array<string,string>
     */
    public function choices(): array
    {
        $choices = [];
        foreach ($this->active() as $code => $meta) {
            $choices[$code] = $meta['name'] . ' (' . $code . ')';
        }
        return $choices;
    }

    /**
     * Currency a store prices in when nothing else is chosen.
     *
     * The Currencies page can mark one enabled currency as the store
     * default. Otherwise the first enabled currency is used, so a store is
 * never left without a price currency.
     */
    public function defaultCode(): ?string
    {
        $active = $this->active();
        foreach ($active as $code => $meta) {
            if ($meta['default']) {
                return $code;
            }
        }
        $first = array_key_first($active);
        return $first !== null ? (string)$first : null;
    }

    /** Enabled currency codes, comma separated. */
    public function activeCodes(): string
    {
        $codes = implode(',', array_map('strval', array_keys($this->active())));
        return $codes !== '' ? $codes : 'ZEN';
    }

    /** True when the code is registered and enabled. */
    public function isActive(string $code): bool
    {
        $code = strtoupper(trim($code));
        return $code !== '' && !empty($this->registry[$code]['active']);
    }

    /**
     * A declaration narrowed to the currencies this registry has active.
     *
     * The registry is the ceiling. A deployment may narrow the set of
     * currencies its market prices in, but it may never widen it: the
     * currency provider reads and moves a currency only through this
     * registry, so a currency that is not declared active cannot be
     * settled. A market that priced in one would accept a listing, escrow
     * the item, and then be unable to complete the sale.
     *
     * The kept currencies keep the declaration's order, because the order
     * is the deployment's own. The refused ones are reported instead of
     * being silently dropped: an operator who declares a currency that is
     * not active has to be able to see that it was refused.
     *
     * @param array<int,string>|null $declared The currencies a deployment named, or null when it named none.
     * @return array{allowed:array<int,string>,refused:array<int,string>} The currencies kept, and the ones the registry did not allow.
     */
    public function narrow(?array $declared): array
    {
        $active = array_keys($this->active());
        if ($declared === null) {
            return ['allowed' => $active, 'refused' => []];
        }
        $allowed = [];
        $refused = [];
        foreach ($declared as $code) {
            if (!is_string($code)) {
                continue;
            }
            $code = strtoupper(trim($code));
            if ($code === '') {
                continue;
            }
            if (in_array($code, $active, true)) {
                if (!in_array($code, $allowed, true)) {
                    $allowed[] = $code;
                }
                continue;
            }
            if (!in_array($code, $refused, true)) {
                $refused[] = $code;
            }
        }
        return ['allowed' => $allowed, 'refused' => $refused];
    }

    /**
     * Display title of a currency.
     *
     * Custom coins use the title of the backend currency they are bound to;
     * native currencies use their declared native title.
     */
    public function label(string $code): string
    {
        $code = strtoupper(trim($code));
        $entry = $this->registry[$code] ?? null;
        if (is_array($entry)) {
            $title = trim((string)($entry['title'] ?? ''));
            if ($title !== '') {
                return $title;
            }
        }
        return self::NATIVE_TITLES[$code] ?? $code;
    }

    /**
     * @param array<string,mixed> $entry
     * @return array{code:string,name:string,owner:string,database:string,table:string,column:string,maximum:int,default:bool,is_native:bool}
     */
    private function describe(string $code, array $entry): array
    {
        return [
            'code' => $code,
            'name' => $this->label($code),
            'owner' => (string)($entry['owner'] ?? 'account'),
            'database' => (string)($entry['database'] ?? 'game'),
            'table' => (string)($entry['table'] ?? ''),
            'column' => (string)($entry['column'] ?? ''),
            'maximum' => (int)($entry['maximum'] ?? 2000000000),
            'default' => !empty($entry['default']),
            'is_native' => !empty($entry['is_native']) || isset(self::NATIVE_TITLES[$code]),
        ];
    }
}
