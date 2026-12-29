<?php
declare(strict_types=1);
namespace WebEngine\Backend\Commerce;

/**
 * Unified contract for event and promotional reward gateways (Castle Siege, Lottery, etc.).
 *
 * @author Gonzalo Ciocca <gonzalo.ciocca@hotmail.com>
 */
interface RewardGatewayInterface
{
    public function choices(): array;
    public function vipChoices(): array;
    public function normalize(array $rewards): array;
    public function player(string $account, bool $lock = false): array;
    public function characters(string $account): array;
    public function deliver(string $account, array $rewards, ?string $character): void;
}

