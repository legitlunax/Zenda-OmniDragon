<?php
declare(strict_types=1);
namespace WebEngine\Backend\Database\Universal\Commerce\Contracts;
interface OnlineStatusVerifierInterface
{
    public function isAccountOnline(string $account, bool $lock = false): bool;
    public function assertOffline(string $account, bool $lock = true): void;
}
