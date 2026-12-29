<?php
declare(strict_types=1);
namespace WebEngine\Backend\Omniversal;

/** Discord account linking; the Discord mechanism keeps every rule. */
interface DiscordInterface
{
    /** Whether the Discord link is enabled and completely configured. */
    public function configured(): bool;
    /** The verified Discord identity of one account. */
    public function state(int $id, string $username): array;
    /** Begin the link; the flow owns the state, the scope and the authorization URL. */
    public function begin(int $id, string $username): string;
    /** Complete the link; the flow owns the verified profile and the one-time award. */
    public function complete(int $id, string $username, array $query): array;
}
