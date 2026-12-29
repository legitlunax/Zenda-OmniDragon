<?php
declare(strict_types=1);
namespace WebEngine\Backend\Database\Universal;

/** Stable, deliberately small SDK contract. Read status is not write authorization. */
interface UniversalDataAccessInterface
{
    public function capabilities(): CapabilityRegistry;
    public function getOnlineCount(): int;
    /** Public API projection only: no inventory, balances, stats or account identifier. */
    public function getAccountCharacterSummaries(string $account): array;
    public function getCharacter(string $account, string $name): ?array;
    public function getOnlineStatus(string $account): array;
    public function assertAccountOffline(string $account): void;
    public function adjustCurrencyOffline(string $account, string $currency, int $delta, ?string $character = null): int;
}