<?php
declare(strict_types=1);
namespace WebEngine\Backend\Omniversal;

/** The shared economy: currencies, wallet, prices and entitlements; the commerce mechanism keeps every rule. */
interface CommerceInterface
{
    /** Every configured currency of the shared economy. */
    public function catalog(bool $accountOnly = true): array;
    /** The selectable currency references of the shared economy. */
    public function choices(bool $accountOnly = true): array;
    /** One wallet balance; the wallet owns the owner resolution and the rounding. */
    public function balance($reference, string $username, ?string $character = null): int;
    /** One wallet balance for an owner value the caller already holds; the wallet owns the destination. */
    public function balanceForOwner($reference, $owner): int;
    /** One wallet balance with its owner evidence; the wallet owns the locking contract. */
    public function balanceSnapshot($reference, string $username, ?string $character = null, bool $lock = false): array;
    /** One currency definition and its price metadata. */
    public function currency($reference): array;
    /** Where one currency reference is already used; the wallet owns the reference protection. */
    public function usage($reference): array;
    /** The entitlements of one shop product, as the commerce mechanism presents them. */
    public function entitlements(array $product): array;
    /** The resolved VIP mapping of the shop configuration. */
    public function vipMapping(array $shop, array $vip): array;
    /** The purchasable VIP durations of the shop configuration. */
    public function vipDurations(array $configuration): array;
    /** The credit multiplier the shop configuration allows. */
    public function coinLimit(array $configuration): int;
}
