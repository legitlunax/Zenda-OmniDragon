<?php
declare(strict_types=1);
namespace WebEngine\Backend\Database\Universal;

use WebEngine\Backend\Game\PublishedAuthority;

/**
 * The descriptor of a currency balance.
 *
 * The currency code is the business identifier of a balance. The identifiers
 * of the balance are the reviewed mapping when an activated draft publishes
 * them, the discovery measurement when the draft is silent about them, and
 * the runtime constants when no discovery is loaded. One owner resolves them,
 * so the read path and the write path cannot disagree.
 */
final class CurrencyMap
{
    /**
     * The connection of a currency domain when no discovery or published
     * connection describes it. A legacy profile publishes the identifiers
     * without the routing, so the deployment keeps where it had them.
     */
    private const DEFAULT_CONNECTIONS = [
        'cashshop' => 'MuOnline',
        'legacy_credits' => 'Me_MuOnline',
        'character' => 'MuOnline',
    ];

    /**
     * The descriptor of a currency.
     *
     * @param array<string,mixed> $mapping The discovery mapping.
     * @return array<string,mixed>|null The descriptor, or null when the currency is unknown.
     */
    public static function descriptor(string $code, array $mapping): ?array
    {
        $code = strtolower(trim($code));
        if ($code === '') return null;
        $entry = SemanticMapper::currencyVocabulary()[$code] ?? null;

        // The reviewed mapping owns the identifiers it publishes.
        if ($entry !== null) {
            $view = ReviewedMapping::view($entry['domain']);
            if ($view !== null && $view['connection'] !== null) {
                $value = $view['columns'][$entry['role']] ?? null;
                $identifier = $view['columns'][$entry['identifier']] ?? null;
                if ($value !== null && $identifier !== null) {
                    return [
                        'code' => $code,
                        'label' => $entry['label'],
                        'scope' => $entry['scope'],
                        'connection' => $view['connection'],
                        'table' => $view['table'],
                        'identifier_column' => $identifier,
                        'value_column' => $value,
                        'authority' => 'draft',
                    ];
                }
            }
        }

        // The discovery measurement answers when the draft is silent.
        $discovered = $mapping['currencies'][$code] ?? null;
        if (is_array($discovered)) return $discovered;

        // The runtime constants answer when no discovery is loaded.
        return self::constantDescriptor($code, $entry);
    }

    /**
     * The descriptor the runtime constants describe.
     *
     * @param array<string,string>|null $entry The currency vocabulary entry.
     * @return array<string,mixed>|null
     */
    private static function constantDescriptor(string $code, ?array $entry): ?array
    {
        if ($entry === null) return null;
        $spec = SemanticMapper::domainSpecifications()[$entry['domain']] ?? null;
        if (!is_array($spec)) return null;
        $tableKey = $spec['constant'] ?? null;
        $roleKey = $spec['columns'][$entry['role']]['constant'] ?? null;
        $identifierKey = $spec['columns'][$entry['identifier']]['constant'] ?? null;
        $values = [];
        foreach ([$tableKey, $roleKey, $identifierKey] as $key) {
            if (!is_string($key) || $key === '') return null;
            // An activated draft owns the identifiers it publishes, so a
            // legacy profile constant may never fill a draft gap.
            if (ReviewedMapping::active()) {
                $value = PublishedAuthority::mapping($key);
            } else {
                $value = defined($key) ? (string)constant($key) : null;
            }
            if ($value === null || $value === '') return null;
            $values[] = $value;
        }
        $connection = PublishedAuthority::connections()[$tableKey] ?? (self::DEFAULT_CONNECTIONS[$entry['domain']] ?? 'MuOnline');
        return [
            'code' => $code,
            'label' => $entry['label'],
            'scope' => $entry['scope'],
            'connection' => $connection,
            'table' => $values[0],
            'identifier_column' => $values[2],
            'value_column' => $values[1],
            'authority' => 'constants',
        ];
    }
}
