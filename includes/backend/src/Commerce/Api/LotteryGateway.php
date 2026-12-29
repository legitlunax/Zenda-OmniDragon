<?php
declare(strict_types=1);
namespace WebEngine\Backend\Commerce\Api;

/**
 * The lottery behind one door.
 *
 * A module joins, claims or draws. It never locks a row, never opens the draw
 * transaction and never reads a prize contract: those belong to the service,
 * which already treats the draw as one atomic, replay safe operation.
 */
final class LotteryGateway extends BoundGateway
{
    // Which Commerce Core currency a legacy credit:<id> prize reference means,
    // and what shape a list of prize currencies is published in, are both owned
    // once for every feature that names a wallet the legacy way.
    use TranslatesWalletReferences;

    public function __construct(callable $factory, ?CurrencyGatewayInterface $currencies = null, string $feature = 'lottery')
    {
        parent::__construct($factory, $feature);
        $this->bindCurrencyRegistry($currencies);
    }

    protected function unavailableMessage(): string
    {
        return 'The lottery is temporarily unavailable. Please try again or contact support.';
    }

    /** Whether the lottery tables exist on this deployment. */
    public function installed(): bool
    {
        return $this->guard(function (): bool {
            return (bool)$this->service()->installed();
        });
    }

    /**
     * Everything the player lottery page needs in one call.
     *
     * @return array<string,mixed>
     */
    public function view(string $account, int $userId): array
    {
        return $this->guard(function () use ($account, $userId): array {
            return (array)$this->service()->playerView($account, $userId);
        });
    }

    /**
     * Join an open lottery.
     *
     * @return array<string,mixed>
     */
    public function join(int $id, string $account, int $userId): array
    {
        return $this->guard(function () use ($id, $account, $userId): array {
            $this->service()->join($id, $account, $userId);
            return $this->compact([
                'lottery' => $id,
                'joined' => true,
                'view' => $this->view($account, $userId),
            ]);
        });
    }

    /**
     * Claim one award. False means it was already claimed.
     *
     * @return array{claimed:bool,award:int}
     */
    public function claim(int $awardId, string $account, int $userId, ?string $character = null): array
    {
        return $this->guard(function () use ($awardId, $account, $userId, $character): array {
            $claimed = (bool)$this->service()->claim($awardId, $account, $userId, $character);
            return ['claimed' => $claimed, 'award' => $awardId];
        });
    }

    /** The characters that can receive a prize. */
    public function characters(string $account): array
    {
        return $this->guard(function () use ($account): array {
            return array_values((array)$this->service()->characters($account));
        });
    }

    /**
     * The reward currencies a prize may be denominated in.
     *
     * @return array<string,array{reference:string,title:string,code:?string}>
     */
    public function choices(): array
    {
        return $this->guard(function (): array {
            return $this->rewardCurrencyChoices((array)$this->service()->choices());
        });
    }

    /** The administrative catalog, one page at a time. */
    public function catalog(int $page = 1): array
    {
        return $this->guard(function () use ($page): array {
            return (array)$this->service()->catalog(max(1, $page));
        });
    }

    /** One lottery with its prizes, or null. */
    public function find(int $id): ?array
    {
        return $this->guard(function () use ($id): ?array {
            $row = $this->service()->find($id);
            return is_array($row) ? $row : null;
        });
    }

    /** The audit history of one lottery. */
    public function history(int $id, int $page = 1): array
    {
        return $this->guard(function () use ($id, $page): array {
            return (array)$this->service()->history($id, max(1, $page));
        });
    }

    /** Create or edit a lottery. Returns its identifier. */
    public function save(?int $id, string $staff, array $input): int
    {
        return $this->guard(function () use ($id, $staff, $input): int {
            return $this->integer($this->service()->save($id, $staff, $input));
        });
    }

    /** Open or close one lottery for entries. */
    public function setEnabled(int $id, string $staff, bool $enabled): void
    {
        $this->guard(function () use ($id, $staff, $enabled): void {
            $this->service()->setEnabled($id, $staff, $enabled);
        });
    }

    /** Soft delete one lottery, keeping its winners. */
    public function delete(int $id, string $staff): void
    {
        $this->guard(function () use ($id, $staff): void {
            $this->service()->delete($id, $staff);
        });
    }

    /** Draw one lottery. Returns how many winners it produced. */
    public function end(int $id, string $actor, bool $automatic = false): int
    {
        return $this->guard(function () use ($id, $actor, $automatic): int {
            return $this->integer($this->service()->end($id, $actor, $automatic));
        });
    }

    /** Draw every lottery whose deadline has passed. Returns how many ran. */
    public function endDue(int $limit = 20): int
    {
        return $this->guard(function () use ($limit): int {
            return $this->integer($this->service()->endDue(max(1, min(100, $limit))));
        });
    }

    /** The staff message attached to one winner. */
    public function setWinnerMessage(int $lotteryId, int $awardId, string $account, string $staff, string $message): void
    {
        $this->guard(function () use ($lotteryId, $awardId, $account, $staff, $message): void {
            $this->service()->setWinnerMessage($lotteryId, $awardId, $account, $staff, $message);
        });
    }

}
