<?php
declare(strict_types=1);
namespace WebEngine\Backend\Commerce\Application;

/**
 * The one vault summary vocabulary of Commerce Core.
 *
 * The vault service reports a vault as `vault_id`. Every consumer reads it as
 * `vault_number`, which is also the name the fallback presentations already
 * use. Left alone, the market, the webshop and the Workshop each read a key
 * that is never present and see Vault #0 for every vault on the account: every
 * tab links to vault 0, every checkout offers to deliver to vault 0, and no
 * two vaults can be told apart.
 *
 * Normalising at the boundary fixes that once instead of repeating it, or
 * guessing at it, in every page that shows a vault.
 */
final class VaultSummary
{
    private function __construct()
    {
    }

    /**
     * The same summary, with every vault carrying the name consumers read.
     *
     * Nothing is removed and nothing is overwritten: a caller that wants the
     * service's own `vault_id` still has it, and a summary that already speaks
     * `vault_number` is passed through untouched.
     */
    public static function normalize(array $summary): array
    {
        $vaults = [];
        foreach (self::entries($summary) as $vault) {
            if (!is_array($vault)) {
                continue;
            }
            if (!array_key_exists('vault_number', $vault) && array_key_exists('vault_id', $vault)) {
                $vault['vault_number'] = (int)$vault['vault_id'];
            }
            $vaults[] = $vault;
        }
        $summary['vaults'] = $vaults;
        if (!array_key_exists('active_vault', $summary) && array_key_exists('active_vault_id', $summary)) {
            $summary['active_vault'] = (int)$summary['active_vault_id'];
        }
        return $summary;
    }

    /**
     * The main warehouse of a summary.
     *
     * The main warehouse is the primary vault: the container the account's own
     * storage lives in. A deployment may hold further vaults — the extended
     * warehouse is a different container — and a summary that lists them is
     * still a summary of one account's storage, so a caller that presents one
     * warehouse must be able to ask for the main one on its own.
     *
     * A summary that names no primary vault and no vault zero names no main
     * warehouse. Naming one of the extended vaults as the main one would
     * present the extension as if it were the account's own storage.
     *
     * @return array<string,mixed>|null
     */
    public static function mainWarehouse(array $summary): ?array
    {
        foreach (self::entries(self::normalize($summary)) as $vault) {
            if (!is_array($vault)) {
                continue;
            }
            if (!empty($vault['is_primary'])) {
                return $vault;
            }
            if ((int)($vault['vault_number'] ?? $vault['vault_id'] ?? -1) === 0) {
                return $vault;
            }
        }
        return null;
    }

    /**
     * A summary that holds the main warehouse and nothing else.
     *
     * A page that shows a warehouse shows the main one. The extended
     * warehouse is a different container, so a summary that carries it would
     * offer the player several vaults where one belongs.
     */
    public static function mainWarehouseOnly(array $summary): array
    {
        $summary = self::normalize($summary);
        $main = self::mainWarehouse($summary);
        $summary['vaults'] = $main === null ? [] : [$main];
        return $summary;
    }

    /**
     * The vault numbers of a summary, in the order the service reported them.
     *
     * @return array<int,int>
     */
    public static function numbers(array $summary): array
    {
        $numbers = [];
        foreach (self::normalize($summary)['vaults'] as $vault) {
            if (is_array($vault)) {
                $numbers[] = (int)($vault['vault_number'] ?? 0);
            }
        }
        return $numbers;
    }

    /**
     * The vault a request names, and whether it named one at all.
     *
     * The response side of this vocabulary had an owner and the request side
     * did not, so every call site grew its own rule and the rules disagreed:
     * the market and the webshop read two names, the Workshop read one, and
     * the HTTP warehouse route read a third name that no form in the
     * platform ever sends.
     *
     * Every form in the platform posts `vault_number` and the HTTP contract
     * declares `vault_number`, so that is the canonical name. `vault` is the
     * older name the in-game links still carry, so a request that arrives
     * under it is still a request about a vault rather than a request about
     * nothing.
     *
     * A request that carries both is read under the canonical name: the
     * older alias is a spelling, not a second choice.
     *
     * A null value counts as no value at all, which is what a request that
     * carries an empty field means.
     *
     * @param array<string,mixed> $input
     * @return array{0:mixed,1:bool}
     */
    public static function requested(array $input): array
    {
        if (isset($input['vault_number'])) {
            return [$input['vault_number'], true];
        }
        if (isset($input['vault'])) {
            return [$input['vault'], true];
        }
        return [null, false];
    }

    /**
     * The vault number a request names, when it names a usable one.
     *
     * A request that names no vault, an empty one, the word `auto` or
     * something that is not a number names no vault. The caller is left to
     * decide what an absent vault means, because "the vault I did not
     * choose" and "the vault I chose, which is the primary one" are
     * different answers, and only the caller knows which one it is offering.
     *
     * @param array<string,mixed> $input
     */
    public static function requestedNumber(array $input): ?int
    {
        [$value, $present] = self::requested($input);
        if (!$present || $value === '' || $value === 'auto' || !is_numeric($value)) {
            return null;
        }
        return max(0, (int)$value);
    }

    /**
     * @return array<int,mixed>
     */
    private static function entries(array $summary): array
    {
        $vaults = $summary['vaults'] ?? [];
        return is_array($vaults) ? array_values($vaults) : [];
    }
}
