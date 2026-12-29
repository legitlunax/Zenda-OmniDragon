<?php
declare(strict_types=1);
namespace WebEngine\Backend\Database\Universal;

/**
 * Contract for modular database compatibility adapters that handle
 * non-standard or engine-specific behavioral differences.
 */
interface CompatibilityAdapterInterface
{
    public function id(): string;

    public function label(): string;

    /**
     * Normalize or enrich character row returned from UniversalDataAccess.
     *
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    public function normalizeCharacterRow(array $row): array;
}

