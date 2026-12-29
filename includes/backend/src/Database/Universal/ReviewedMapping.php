<?php
declare(strict_types=1);
namespace WebEngine\Backend\Database\Universal;

use WebEngine\Backend\Game\PublishedAuthority;

/**
 * The reviewed mapping of an activated draft.
 *
 * An activated draft publishes its reviewed identifiers under the
 * discovery's own constant keys, so a consumer that needs a table, a column
 * or a connection asks this authority instead of resolving it from the
 * discovery inference. A domain the draft does not name stays with the
 * discovery, and the discovery measurements stay evidence.
 *
 * The role vocabulary is the discovery's own specification, so a role names
 * one identifier in both authorities and no second spelling exists.
 */
final class ReviewedMapping
{
    /** @var array<string,array<string,mixed>>|null The shared role vocabulary, resolved once. */
    private static ?array $specifications = null;

    /** Whether the reviewed mapping is in force. */
    public static function active(): bool
    {
        return PublishedAuthority::isDraft();
    }

    /**
     * The draft's reviewed view of a domain.
     *
     * @return array<string,mixed>|null The table, the connection and the columns.
     */
    public static function view(string $domain): ?array
    {
        if (!self::active()) return null;
        $spec = self::specifications()[$domain] ?? null;
        if (!is_array($spec)) return null;
        $tableKey = $spec['constant'] ?? null;
        if (!is_string($tableKey) || $tableKey === '') return null;
        $table = PublishedAuthority::mapping($tableKey);
        if ($table === null) return null;
        $columns = [];
        foreach (($spec['columns'] ?? []) as $role => $column) {
            $key = $column['constant'] ?? null;
            if (!is_string($key) || $key === '') continue;
            $value = PublishedAuthority::mapping($key);
            if ($value === null) continue;
            $columns[$role] = $value;
        }
        $connection = PublishedAuthority::connections()[$tableKey] ?? null;
        return [
            'domain' => $domain,
            'table' => $table,
            'connection' => is_string($connection) && $connection !== '' ? $connection : null,
            'columns' => $columns,
        ];
    }

    /** The draft's reviewed table for a domain, or null when it does not name it. */
    public static function table(string $domain): ?string
    {
        $view = self::view($domain);
        return $view['table'] ?? null;
    }

    /** The draft's reviewed connection for a domain, or null. */
    public static function connection(string $domain): ?string
    {
        $view = self::view($domain);
        return $view['connection'] ?? null;
    }

    /** The draft's reviewed column for a role, or null when it does not name it. */
    public static function column(string $domain, string $role): ?string
    {
        $view = self::view($domain);
        return $view['columns'][$role] ?? null;
    }

    /** The draft's reviewed columns of a domain, keyed by role. */
    public static function columns(string $domain): array
    {
        $view = self::view($domain);
        return $view['columns'] ?? [];
    }

    /** The role vocabulary the discovery and a reviewed draft share. */
    private static function specifications(): array
    {
        if (self::$specifications === null) {
            self::$specifications = SemanticMapper::domainSpecifications();
        }
        return self::$specifications;
    }
}
