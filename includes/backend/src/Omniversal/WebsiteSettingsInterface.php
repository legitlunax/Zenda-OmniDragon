<?php
declare(strict_types=1);

namespace WebEngine\Backend\Omniversal;

/**
 * General website configuration contract.
 * Provides allowlisted read projection and single authoritative write ownership with optimistic concurrency.
 */
interface WebsiteSettingsInterface
{
    /**
     * Return an allowlisted snapshot of general website settings.
     * Includes concurrency conflict token ('revision'). Secrets are never returned.
     *
     * @return array<string, mixed>
     */
    public function snapshot(): array;

    /**
     * Atomically update website settings under file lock with optimistic concurrency control.
     *
     * @param array<string, mixed> $values Setting values to validate and apply
     * @param string $revision Concurrency conflict token from snapshot
     * @param string $actor Username of the executing administrator
     * @return array<string, mixed> Updated allowlisted snapshot with fresh revision
     * @throws \DomainException on validation error, domain bounds violation, or stale revision conflict
     */
    public function replace(array $values, string $revision, string $actor): array;
}

