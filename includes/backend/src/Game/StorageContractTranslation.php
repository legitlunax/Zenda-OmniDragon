<?php
declare(strict_types=1);
namespace WebEngine\Backend\Game;

use WebEngine\Backend\Database\Universal\DiscoveryEngine;
use WebEngine\Backend\Database\Universal\SemanticMapper;

/**
 * Translates the discovery's storage containers into the draft's own
 * declaration.
 *
 * The warehouse containers have no runtime constant, so the shared role
 * vocabulary cannot name them. The draft names them explicitly by catalog
 * key, and the discovery measured them. One translation serves both creation
 * paths - the profile-free creator and the profile migration - so a migrated
 * draft states the same containers a created draft states and the two paths
 * cannot drift apart.
 */
final class StorageContractTranslation
{
    /** The containers a draft may name. One vocabulary, one list. */
    private const CONTAINERS = ['warehouse', 'ext_warehouse'];

    /**
     * The declaration, the catalog groups and the mappings of the containers
     * the schema evidence measured.
     *
     * A container the discovery did not match completely is not named at all
     * and keeps the discovery. A named container never mixes a reviewed
     * column with an inferred one.
     *
     * @param array<string,array<string,mixed>> $domains The discovery mapping domains.
     * @param array<string,string> $overrides Reviewed corrections, keyed by the draft's catalog key.
     * @return array{declaration: array<string,mixed>|null, groups: array<string,array<string,mixed>>, mappings: array<string,string>, warnings: array<int,string>, errors: array<int,string>}
     */
    public static function fromDomains(array $domains, array $overrides = []): array
    {
        $specifications = SemanticMapper::domainSpecifications();
        $declaration = []; $groups = []; $mappings = []; $warnings = []; $errors = [];
        foreach (self::CONTAINERS as $container) {
            $spec = $specifications[$container] ?? null;
            $resolved = $domains[$container] ?? [];
            if ($spec === null || ($resolved['status'] ?? '') !== 'matched' || empty($resolved['table'])) continue;
            $connection = $resolved['connection'] ?? null;
            if (!in_array($connection, ['MuOnline', 'Me_MuOnline'], true)) { $errors[] = 'Unsupported connection: '.$container; continue; }
            $roles = AutoDraftRuntime::storageContainerRoles($container);
            $named = []; $values = []; $complete = true;
            foreach (array_merge($roles['required'], $roles['optional']) as $role) {
                $column = $resolved['columns'][$role] ?? [];
                if (($column['status'] ?? '') !== 'matched') {
                    if (in_array($role, $roles['required'], true)) { $complete = false; break; }
                    continue;
                }
                $key = AutoDraftRuntime::storageCatalogKey($container, $role);
                $values[$key] = $overrides[$key] ?? (string)$column['column'];
                $named[$role] = $key;
            }
            if (!$complete) {
                $warnings[] = 'The '.$container.' container was not detected completely and keeps the discovery mapping.';
                continue;
            }
            $tableKey = AutoDraftRuntime::storageCatalogKey($container, 'table');
            $values[$tableKey] = $overrides[$tableKey] ?? (string)$resolved['table'];
            $mappings = array_merge($mappings, $values);
            $columns = [];
            foreach ($named as $role=>$key) $columns[$key] = ['label'=>$spec['columns'][$role]['label'] ?? $role];
            $groups[$tableKey] = ['label'=>$spec['label'], 'connection'=>$connection, 'table'=>['key'=>$tableKey], 'columns'=>$columns];
            $declaration[$container] = array_merge(['table'=>$tableKey], $named);
        }
        return ['declaration'=>$declaration === [] ? null : ['version'=>1, 'containers'=>$declaration],
            'groups'=>$groups, 'mappings'=>$mappings, 'warnings'=>$warnings, 'errors'=>$errors];
    }

    /**
     * The translation of the schema evidence.
     *
     * The evidence is measured, never assumed: a deployment without a
     * warehouse produces no declaration and keeps the discovery.
     *
     * @param array<string,array<int,array<string,mixed>>> $metadata The schema evidence per logical connection.
     * @param array<string,string> $overrides Reviewed corrections, keyed by the draft's catalog key.
     * @return array{declaration: array<string,mixed>|null, groups: array<string,array<string,mixed>>, mappings: array<string,string>, warnings: array<int,string>, errors: array<int,string>}
     */
    public static function fromMetadata(array $metadata, array $overrides = []): array
    {
        $catalog = (new DiscoveryEngine())->fromMetadata($metadata);
        $mapping = (new SemanticMapper())->map($catalog, $overrides);
        return self::fromDomains($mapping['domains'] ?? [], $overrides);
    }
}
