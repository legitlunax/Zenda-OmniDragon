<?php
declare(strict_types=1);

namespace WebEngine\Backend\Omniversal;

/**
 * Download library configuration contract.
 * Provides allowlisted read projection and single authoritative write ownership with optimistic concurrency.
 */
interface DownloadSettingsInterface
{
    /**
     * Return an allowlisted snapshot of download library configuration.
     * Includes concurrency conflict token ('revision').
     */
    public function snapshot(): array;

    /**
     * Atomically update download library settings under file lock.
     *
     * @param bool $active Whether the public downloads module is active
     * @param bool $showClient Whether PC game client downloads are visible
     * @param bool $showPatch Whether client patch downloads are visible
     * @param bool $showTool Whether game tools downloads are visible
     * @param bool $showApk Whether Android APK client downloads are visible
     * @param string $revision Concurrency conflict token from snapshot
     * @param string $actor Username of the executing administrator
     * @return array Updated allowlisted snapshot with fresh revision
     * @throws \DomainException on validation error or stale revision conflict
     */
    public function replace(
        bool $active,
        bool $showClient,
        bool $showPatch,
        bool $showTool,
        bool $showApk,
        string $revision,
        string $actor
    ): array;
}

