<?php
declare(strict_types=1);
namespace WebEngine\Backend\Omniversal;

/** Private moderation operations. Callers authorize the channel and staff first. */
interface PlayerModerationInterface
{
    public function banState(string $account): array;
    public function ban(string $account, int $days, string $reason, string $staff): void;
    public function unban(string $account, string $staff): void;
    public function blockIp(string $ip, string $staff): void;
    public function unblockIp(int $id, string $staff): void;
    public function blockedIps(int $page = 1): array;
}