<?php
declare(strict_types=1);
namespace WebEngine\Backend\Omniversal;

use WebEngine\Backend\Payments\Stripe\Gateway;

/**
 * Names the payment mechanism's operations.
 *
 * The store owns the order rows, the price ladder, the locked delivery
 * transaction, the idempotency and the refund policy; the provider services
 * own the signature verification, the authentication and the binding of every
 * callback. The gateway repeats none of them and never answers for a missing
 * payment mechanism.
 */
final class Payments implements PaymentsInterface
{
    private ?\VIPShop $shop;

    public function __construct(?\VIPShop $shop = null)
    {
        $this->shop = $shop;
    }

    private function shop(): \VIPShop
    {
        if ($this->shop === null) throw new \LogicException('Payments mechanism is unavailable.');
        return $this->shop;
    }

    public function providers(): array
    {
        return (array)$this->shop()->availableGateways();
    }

    public function open(int $userId, string $account, string $product, string $provider, int $quantity = 1, ?int $vipDays = null): string
    {
        return (string)$this->shop()->createOrder($userId, $account, $product, $provider, $quantity, $vipDays);
    }

    public function order(string $token): ?array
    {
        $order = $this->shop()->getOrderByToken($token);
        return is_array($order) ? $order : null;
    }

    public function accountOrder(string $token, int $userId): ?array
    {
        $order = $this->shop()->getOrderByTokenAndUser($token, $userId);
        return is_array($order) ? $order : null;
    }

    public function orders(int $userId, int $limit = 25): array
    {
        return (array)$this->shop()->getUserOrders($userId, $limit);
    }

    public function complete(string $token, string $transaction, string $provider, ?array $event = null): bool
    {
        return (bool)$this->shop()->completeVerifiedOrder($token, $transaction, $provider, $event);
    }

    public function refund(string $token, ?string $expectedUpdatedAt = null, ?array $event = null): string
    {
        return (string)$this->shop()->refundOrder($token, $expectedUpdatedAt, $event);
    }

    public function stripeCallback(string $body, string $signature, string $secret, bool $testMode = false): string
    {
        $shop = $this->shop();
        // The provider adapter authenticates the exact raw bytes before any
        // order is read; the store then applies the verified event.
        $event = Gateway::event($body, $signature, $secret, $testMode);
        return (string)$shop->stripeEvent($event);
    }

    public function paymentwallCallback(array $params): void
    {
        $this->shop()->paymentwallPingback($params);
    }

    public function xsollaCallback(string $raw, string $authorization, string $requestId): string
    {
        return (string)$this->shop()->xsolla()->handleRaw($raw, $authorization, $requestId);
    }
}
