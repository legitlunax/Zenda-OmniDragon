<?php
declare(strict_types=1);
namespace WebEngine\Backend\Omniversal;

/** Payment providers, callbacks, orders and refunds; the payment mechanism keeps every rule. */
interface PaymentsInterface
{
    /** The payment providers the store currently offers. */
    public function providers(): array;
    /** Open one order; the store owns the product, the price, the provider and the account ownership. */
    public function open(int $userId, string $account, string $product, string $provider, int $quantity = 1, ?int $vipDays = null): string;
    /** One order by token. */
    public function order(string $token): ?array;
    /** One order of one account; null when the token belongs to somebody else. */
    public function accountOrder(string $token, int $userId): ?array;
    /** The recent orders of one account. */
    public function orders(int $userId, int $limit = 25): array;
    /** Complete one verified order; the store owns the provider evidence, the delivery and the idempotency. */
    public function complete(string $token, string $transaction, string $provider, ?array $event = null): bool;
    /** Reverse one delivered order; the store owns the transaction, the administrator check and the review policy. */
    public function refund(string $token, ?string $expectedUpdatedAt = null, ?array $event = null): string;
    /** Handle one Stripe callback; the provider adapter owns the signature and the store owns the delivery. */
    public function stripeCallback(string $body, string $signature, string $secret, bool $testMode = false): string;
    /** Handle one Paymentwall callback; the store owns the signature and the delivery. */
    public function paymentwallCallback(array $params): void;
    /** Handle one Xsolla callback; the provider service owns the authentication and the delivery. */
    public function xsollaCallback(string $raw, string $authorization, string $requestId): string;
}
