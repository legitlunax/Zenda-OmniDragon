<?php
declare(strict_types=1);
namespace WebEngine\Backend\Commerce\Api;

/**
 * Gift codes behind one door.
 *
 * Redeeming a code touches several systems at once: a hashed code, a
 * redemption ledger, one or more currencies, a character balance and a VIP
 * membership. The service already performs that as a single locked
 * transaction, so a module only submits the code and a request id.
 */
final class GiftCodeGateway extends BoundGateway
{
    // Which Commerce Core currency a legacy credit:<id> gift reference means,
    // and what shape a list of payout currencies is published in, are both
    // owned once for every feature that names a wallet the legacy way.
    use TranslatesWalletReferences;

    public function __construct(callable $factory, ?CurrencyGatewayInterface $currencies = null, string $feature = 'gift_codes')
    {
        parent::__construct($factory, $feature);
        $this->bindCurrencyRegistry($currencies);
    }

    protected function unavailableMessage(): string
    {
        return 'Gift code redemption is disabled.';
    }

    /** Whether players may redeem codes right now. */
    public function enabled(): bool
    {
        return $this->guard(function (): bool {
            return (bool)$this->service()->enabled();
        });
    }

    /** Whether the gift code tables exist on this deployment. */
    public function installed(): bool
    {
        return $this->guard(function (): bool {
            if (!method_exists($this->service(), 'installed')) {
                return true;
            }
            return (bool)$this->service()->installed();
        });
    }

    /**
     * The redemption form and the recent redemptions of one account.
     *
     * @return array<string,mixed>
     */
    public function overview(string $account, ?string $character = null): array
    {
        return $this->guard(function () use ($account, $character): array {
            return [
                'enabled' => $this->enabled(),
                'characters' => $this->characters($account),
                'history' => $this->history($account),
                'selected' => $character,
            ];
        });
    }

    /** The characters of an account that can receive a reward. */
    public function characters(string $account): array
    {
        return $this->guard(function () use ($account): array {
            return array_values((array)$this->service()->characters($account));
        });
    }

    /** The recent redemptions of one account. */
    public function history(string $account): array
    {
        return $this->guard(function () use ($account): array {
            return array_values((array)$this->service()->history($account));
        });
    }

    /**
     * Normalize a code exactly the way the service will hash it.
     *
     * The page uses it to re-render the input after a rejected attempt without
     * the player having to retype the code.
     */
    public function normalize($code): string
    {
        return $this->guard(function () use ($code): string {
            return (string)$this->service()->normalize($code);
        });
    }

    /**
     * Redeem one code. Returns the title the player should see.
     *
     * The request id makes a double click or a refresh safe: the service
     * answers a replay without crediting the reward twice.
     */
    public function redeem(string $account, $code, ?string $character, string $requestId): string
    {
        return $this->guard(function () use ($account, $code, $character, $requestId): string {
            return (string)$this->service()->redeem($account, $code, $character, $requestId);
        });
    }

    /** The administrative catalog of codes. */
    public function catalog(): array
    {
        return $this->guard(function (): array {
            return array_values((array)$this->service()->catalog());
        });
    }

    /** Create a code and return the plain text code exactly once. */
    public function create(string $staff, array $input, array $rewards): string
    {
        return $this->guard(function () use ($staff, $input, $rewards): string {
            return (string)$this->service()->create($staff, $input, $rewards);
        });
    }

    /** Open or close one code for redemption. */
    public function setEnabled(int $id, bool $enabled): void
    {
        $this->guard(function () use ($id, $enabled): void {
            $this->service()->setEnabled($id, $enabled);
        });
    }

    /** Delete one code and its redemptions. */
    public function delete(int $id): void
    {
        $this->guard(function () use ($id): void {
            $this->service()->delete($id);
        });
    }

    /** Who redeemed one code. */
    public function codeHistory(int $id): array
    {
        return $this->guard(function () use ($id): array {
            return array_values((array)$this->service()->codeHistory($id));
        });
    }

    /**
     * The currencies a gift may pay out in, with their registry codes.
     *
     * @return array<string,array{reference:string,title:string,code:?string}>
     */
    public function choices(): array
    {
        return $this->guard(function (): array {
            return $this->rewardCurrencyChoices((array)$this->service()->choices());
        });
    }

    /**
     * Validate a reward bundle before it is saved.
     *
     * @return array<int,array<string,mixed>>
     */
    public function validateRewards(array $rewards): array
    {
        return $this->guard(function () use ($rewards): array {
            return array_values((array)$this->service()->validateRewards($rewards));
        });
    }

}
