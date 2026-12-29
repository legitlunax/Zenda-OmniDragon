<?php
declare(strict_types=1);
namespace WebEngine\Backend\Commerce\Api;

use WebEngine\Backend\Database\Universal\Commerce\Contracts\DatabaseAdapterInterface;
use WebEngine\Backend\Database\Universal\Commerce\Contracts\SqlConnectionInterface;
use WebEngine\Backend\Commerce\Domain\Economy\CurrencyCatalog;
use WebEngine\Backend\Commerce\Domain\Economy\TransactionCoordinator;
use WebEngine\Backend\Database\Universal\Commerce\Persistence\Audit;
use WebEngine\Backend\Database\Universal\Commerce\Persistence\Sql;

/**
 * Coins, Zen and Character Zen behind one door.
 *
 * A module asks for a balance, a transfer, a deduction or an exchange. It
 * never names a table, a column, a money field or a transaction, and it never
 * sees the physical mapping of a currency.
 */
final class CurrencyGateway implements CurrencyGatewayInterface
{
    use ApiGuard;

    private SqlConnectionInterface $connection;
    private DatabaseAdapterInterface $adapter;
    private CurrencyCatalog $catalog;
    private TransactionCoordinator $economy;
    private string $schema;

    public function __construct(
        SqlConnectionInterface $connection,
        DatabaseAdapterInterface $adapter,
        CurrencyCatalog $catalog,
        TransactionCoordinator $economy,
        string $schema = 'dbo'
    ) {
        $this->connection = $connection;
        $this->adapter = $adapter;
        $this->catalog = $catalog;
        $this->economy = $economy;
        $this->schema = $schema;
    }

    /**
 * The enabled currencies as a module sees them.
     *
     * The physical mapping stays inside Commerce Core on purpose: a module
     * learns which currency to ask for, never where it is stored.
     *
     * @return array<string,array{code:string,name:string,owner:string,maximum:int,default:bool,is_native:bool}>
     */
    public function catalog(): array
    {
        return $this->guard(function (): array {
            $result = [];
            foreach ($this->catalog->active() as $code => $entry) {
                $result[$code] = [
                    'code' => $code,
                    'name' => (string)$entry['name'],
                    'owner' => (string)$entry['owner'],
                    'maximum' => (int)$entry['maximum'],
                    'default' => (bool)$entry['default'],
                    'is_native' => (bool)$entry['is_native'],
                ];
            }
            return $result;
        });
    }

    /** The balance of one currency for an account, or for one of its characters. */
    public function balance(string $code, string $account, ?string $character = null): int
    {
        return $this->guard(function () use ($code, $account, $character): int {
            $code = $this->code($code);
            $this->assertKnown($code);
            return $this->adapter->currencies()->balance($code, $account, $character);
        });
    }

    /**
 * Every enabled balance of one account at once.
     *
     * @return array<string,int>
     */
    public function balances(string $account, ?string $character = null): array
    {
        return $this->guard(function () use ($account, $character): array {
            $result = [];
            foreach ($this->catalog->active() as $code => $entry) {
                try {
                    $result[$code] = $this->adapter->currencies()->balance($code, $account, $character);
                } catch (\DomainException $error) {
                    // One currency that cannot be read never hides the others.
                    continue;
                }
            }
            return $result;
        });
    }

    /** The account Zen, including the Zen held by its characters. */
    public function zen(string $account): int
    {
        return $this->balance('ZEN', $account);
    }

    /** The Zen held by one character. */
    public function charZen(string $account, string $character): int
    {
        return $this->balance('CHAR_ZEN', $account, $character);
    }

    /**
 * The custom coin balances of an account.
     *
 * @return array<string,int>
     */
    public function coins(string $account, ?string $character = null): array
    {
        return $this->guard(function () use ($account, $character): array {
            $result = [];
            foreach ($this->catalog->active() as $code => $entry) {
                if (!empty($entry['is_native'])) continue;
                try {
                    $result[$code] = $this->adapter->currencies()->balance($code, $account, $character);
                } catch (\DomainException $error) {
                    continue;
                }
            }
            return $result;
        });
    }

    /**
 * The characters of an account that can hold a balance.
     *
     * @return array<int,array{name:string,level:int,class:int,zen:int,blocked:bool}>
     */
    public function characters(string $account): array
    {
        return $this->guard(function () use ($account): array {
            $result = [];
            foreach ($this->adapter->characters()->listForAccount($account) as $row) {
                $name = trim((string)($row['name'] ?? ''));
                if ($name === '') continue;
                $blocked = in_array($row['blocked'] ?? 0, [0, '0', false, null], true);
                $zen = 0;
                if ($blocked) {
                    try {
                        $zen = $this->adapter->currencies()->balance('CHAR_ZEN', $account, $name);
                    } catch (\DomainException $error) {
                        $zen = 0;
                    }
                }
                $result[] = [
                    'name' => $name,
                    'level' => (int)($row['level'] ?? 0),
                    'class' => (int)($row['class'] ?? 0),
                    'zen' => $zen,
                    'blocked' => !$blocked,
                ];
            }
            return $result;
        });
    }

    /** Take an amount from a balance. Returns the balance that remains. */
    public function deduct(string $code, string $account, int $amount, string $reason, ?string $character = null): int
    {
        return $this->adjust($code, $account, -$amount, $reason, $character);
    }

    /** Add an amount to a balance. Returns the new balance. */
    public function credit(string $code, string $account, int $amount, string $reason, ?string $character = null): int
    {
        return $this->adjust($code, $account, $amount, $reason, $character);
    }

    /**
     * Change a balance by a signed amount inside one audited transaction.
     */
    public function adjust(string $code, string $account, int $delta, string $reason, ?string $character = null): int
    {
        return $this->guard(function () use ($code, $account, $delta, $reason, $character): int {
            $code = $this->code($code);
            $this->assertKnown($code);
            if ($delta === 0) throw new \DomainException('A commerce currency change must be nonzero.');
            Sql::account($account);
            Sql::text($reason, 50, 'currency reason');
            return $this->atomic(function () use ($code, $account, $delta, $reason, $character): int {
                $before = $this->adapter->currencies()->balance($code, $account, $character, true);
                $after = $this->adapter->currencies()->adjust($code, $account, $delta, $character);
                Audit::record($this->connection, $this->schema, $account, '', 'CURRENCY_CHANGE', $code,
                    ['balance' => $before], ['balance' => $after, 'delta' => $delta, 'reason' => $reason, 'character' => $character]);
                return $after;
            });
        });
    }

    /**
     * Move an amount between two owners in one transaction.
     *
     * @return array{code:string,amount:int,from:string,to:string,from_balance:int,to_balance:int}
     */
    public function transfer(
        string $code,
        string $fromAccount,
        string $toAccount,
        int $amount,
        string $reason,
        ?string $fromCharacter = null,
        ?string $toCharacter = null
    ): array {
        return $this->guard(function () use ($code, $fromAccount, $toAccount, $amount, $reason, $fromCharacter, $toCharacter): array {
            $code = $this->code($code);
            $this->assertKnown($code);
            if ($amount < 1) throw new \DomainException('A commerce transfer needs a positive amount.');
            if ($fromAccount === $toAccount && $fromCharacter === $toCharacter) {
                throw new \DomainException('Choose different source and destination owners.');
            }
            Sql::account($fromAccount);
            Sql::account($toAccount);
            Sql::text($reason, 50, 'currency reason');
            return $this->atomic(function () use ($code, $fromAccount, $toAccount, $amount, $reason, $fromCharacter, $toCharacter): array {
                $source = $this->adapter->currencies()->balance($code, $fromAccount, $fromCharacter, true);
                $target = $this->adapter->currencies()->balance($code, $toAccount, $toCharacter, true);
                $this->adapter->currencies()->adjust($code, $fromAccount, -$amount, $fromCharacter);
                $remaining = $this->adapter->currencies()->adjust($code, $toAccount, $amount, $toCharacter);
                Audit::record($this->connection, $this->schema, $fromAccount, '', 'CURRENCY_TRANSFER', $code,
                    ['balance' => $source], ['balance' => $remaining, 'to' => $toAccount, 'amount' => $amount, 'reason' => $reason]);
                return [
                    'code' => $code,
                    'amount' => $amount,
                    'from' => $fromCharacter === null ? $fromAccount : $fromAccount . ':' . $fromCharacter,
                    'to' => $toCharacter === null ? $toAccount : $toAccount . ':' . $toCharacter,
                    'from_balance' => $source - $amount,
                    'to_balance' => $remaining,
                ];
            });
        });
    }

    /**
     * Exchange one currency for another in one audited, replay safe operation.
     *
     * The request is a plain description, so a module never composes SQL or a
     * transaction to move money between two systems.
     *
     * @param array<string,mixed> $request
     * @return array{code:string,amount:int,received:int,target:string,character:?string,transaction:int,status:string,replayed:bool,balance:int}
     */
    public function exchange(array $request): array
    {
        return $this->guard(function () use ($request): array {
            $code = $this->code((string)($request['code'] ?? ''));
            $this->assertKnown($code);
            $account = (string)($request['account'] ?? '');
            Sql::account($account);
            $amount = (int)($request['amount'] ?? 0);
            if ($amount < 1) throw new \DomainException('A commerce exchange needs a positive amount.');
            $target = (string)($request['target'] ?? 'CHAR_ZEN');
            $target = $this->code($target);
            $this->assertKnown($target);
            $character = isset($request['character']) ? (string)$request['character'] : null;
            if ($character === '') $character = null;
            $ratio = max(1, (int)($request['ratio'] ?? 1));
            $received = $amount * $ratio;
            if ($received > 2000000000) throw new \DomainException('The exchanged amount exceeds its currency limit.');
            $reason = (string)($request['reason'] ?? 'exchange');
            Sql::text($reason, 50, 'currency reason');
            $key = (string)($request['idempotency_key'] ?? '');
            if (!preg_match('/\A[A-Za-z0-9_.:-]{8,64}\z/D', $key)) {
                throw new \DomainException('Use an 8 to 64 character idempotency key.');
            }
            $limit = isset($request['limit']) ? (int)$request['limit'] : 0;

            // The limit is proven before the debit, never after the delivery.
            if ($limit > 0) {
                $current = $this->adapter->currencies()->balance($target, $account, $character);
                if ($current + $received > $limit) {
                    throw new \DomainException('The maximum balance limit would be exceeded.');
                }
            }

            $state = $this->economy->submit($key, $account, 'currency:exchange', [$code => $amount], [
                ['type' => 'CURRENCY', 'code' => $target, 'amount' => $received, 'character' => $character],
            ], $character);
            $delivered = $this->economy->deliver((int)$state['id']);
            $failed = false;
            foreach ($delivered as $delivery) {
                if ((string)($delivery['status'] ?? '') !== 'DELIVERED') $failed = true;
            }
            if ($failed) throw new \RuntimeException('The commerce exchange could not be delivered.');
            $balance = $this->adapter->currencies()->balance($target, $account, $character);
            return [
                'code' => $code,
                'amount' => $amount,
                'received' => $received,
                'target' => $target,
                'character' => $character,
                'transaction' => (int)$state['id'],
                'status' => (string)($state['status'] ?? 'COMPLETED'),
                'replayed' => $delivered === [],
                'balance' => $balance,
            ];
        });
    }

    /**
     * The core currency bound to a legacy credits configuration.
     *
     * A module that still names a credits configuration asks the gateway which
     * currency it is, so the physical binding stays in one registry.
     */
    public function codeForCreditConfig(int $configId): string
    {
        return $this->guard(function () use ($configId): string {
            $code = $this->boundCode($configId);
            if ($code === null) throw new \DomainException('Bind this currency in Commerce Core before using it.');
            return $code;
        });
    }

    /**
     * The core currency bound to a legacy `credit:<id>` reference, or null.
     *
     * A module that receives a legacy wallet reference uses this to label the
     * amount with the currency the player actually configured in Commerce
     * Core, without having to parse the reference itself.
     */
    public function codeForCreditReference(string $reference): ?string
    {
        return $this->guard(function () use ($reference): ?string {
            if (!preg_match('/\Acredit:([1-9][0-9]{0,9})\z/D', trim($reference), $match)) {
                return null;
            }
            return $this->boundCode((int)$match[1]);
        });
    }

    /**
     * Every legacy wallet reference that Commerce Core manages.
     *
     * The store, the vote shop, the lottery and the gift codes all name their
     * currencies as `credit:<id>`; this maps those to the registry codes in one
     * pass so no feature keeps its own lookup table.
     *
     * @return array<string,string> reference => code
     */
    public function codesForCreditReferences(): array
    {
        return $this->guard(function (): array {
            $result = [];
            foreach ($this->catalog->registry() as $code => $entry) {
                if (empty($entry['active'])) continue;
                $bound = $this->boundCreditId($entry);
                if ($bound > 0) $result['credit:' . $bound] = (string)$code;
            }
            return $result;
        });
    }

    /** The registry code bound to one legacy configuration id, or null. */
    private function boundCode(int $configId): ?string
    {
        if ($configId < 1) throw new \DomainException('Select a configured currency.');
        foreach ($this->catalog->registry() as $code => $entry) {
            if (empty($entry['active'])) continue;
            if ($this->boundCreditId($entry) === $configId) return (string)$code;
        }
        return null;
    }

    /** Read the legacy configuration id out of one registry entry. */
    private function boundCreditId(array $entry): int
    {
        $bound = (int)($entry['backend_credit_id'] ?? 0);
        if ($bound > 0) return $bound;
        $reference = trim((string)($entry['credit_config'] ?? ''));
        if (preg_match('/\Acredit:([1-9][0-9]{0,9})\z/D', $reference, $match)) {
            return (int)$match[1];
        }
        return 0;
    }

    /** Run one owned transaction. A nested call joins the transaction already open. */
    private function atomic(callable $operation)
    {
        if ($this->connection->inTransaction()) return $operation();
        return $this->connection->transaction($operation);
    }

    private function code(string $code): string
    {
        $code = strtoupper(trim($code));
        if (!preg_match('/\A[A-Z][A-Z0-9_]{0,19}\z/D', $code)) {
            throw new \DomainException('Choose a valid commerce currency.');
        }
        return $code;
    }

    private function assertKnown(string $code): void
    {
        if (!$this->catalog->isActive($code)) {
            throw new \DomainException('This commerce currency is unavailable.');
        }
    }
}
