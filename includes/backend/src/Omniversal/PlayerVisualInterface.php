<?php
declare(strict_types=1);
namespace WebEngine\Backend\Omniversal;

/**
 * Owner-gated, read-only visual inspection of one account: its characters,
 * their fields, their inventory and their warehouse. The Omniversal SDK is
 * the single owner of this capability, so no consumer re-implements it.
 */
interface PlayerVisualInterface
{
    /**
     * Read one visual slice. Refuses a non-owner, an unknown account, a
     * character owned by another account and every mutation.
     */
    public function read(string $action, array $query): array;
}
