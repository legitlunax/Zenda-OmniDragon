<?php
declare(strict_types=1);
namespace WebEngine\Backend\Database\Universal;

/** Read-only semantic API. Authorization belongs to the caller; no credentials or binary payloads are returned. */
interface WorldDataInterface
{
    /** Mapping evidence only, not live-schema certification or write authorization. */
    public function coverage(): array;
    public function account(string $account): ?array;
    public function characters(string $account): array;
    public function character(string $account, string $character): ?array;
    public function masterProgression(string $account, string $character): ?array;
    public function gens(string $account, string $character): ?array;
    public function guild(string $guild): ?array;
    public function guildMembers(string $guild): array;
    public function vip(string $account): ?array;
    public function cashShop(string $account): ?array;
}