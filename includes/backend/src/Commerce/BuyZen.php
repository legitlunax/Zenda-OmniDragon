<?php
declare(strict_types=1);
namespace WebEngine\Backend\Commerce;

use WebEngine\Backend\Commerce\Api\CommerceCoreException;
use WebEngine\Backend\Commerce\Api\CurrencyGatewayInterface;

/**
 * The Zen exchange.
 *
 * The service no longer owns a connection, a table name or a transaction. It
 * describes the exchange and hands it to the Commerce Core gateway, which owns
 * the backend call, the replay protection and the error handling.
 */
final class BuyZen
{
    private CurrencyGatewayInterface $currencies;
    private array $settings;

    public function __construct(CurrencyGatewayInterface $currencies, array $settings)
    {
        $this->currencies = $currencies;
        $this->settings = $settings;
    }

    public static function options(array $settings): array
    {
        $maximum = (int)($settings['max_zen'] ?? 0);
        $increment = (int)($settings['increment_rate'] ?? 0);
        $ratio = (int)($settings['exchange_ratio'] ?? 0);
        if ($maximum < 1 || $maximum > 2100000000 || $increment < 1 || $ratio < 1 || intdiv($maximum, $increment) > 10000) throw new \DomainException('Zen exchange settings are unavailable.');
        $options = [];
        for ($amount = $increment; $amount <= $maximum; $amount += $increment) $options[] = (int)ceil($amount / $ratio);
        return array_values(array_unique($options));
    }

    public function purchase(string $account, string $character, $credits, string $requestId): int
    {
        if (empty($this->settings['active'])) throw new \DomainException('This action is currently disabled.');
        $amount = filter_var($credits, FILTER_VALIDATE_INT, ['options'=>['min_range'=>1,'max_range'=>2100000000]]);
        if ($amount === false || !in_array($amount, self::options($this->settings), true) || !preg_match('/^[A-Za-z0-9_]{1,10}$/D', $character) || !preg_match('/^[a-f0-9]{48}$/D', $requestId)) throw new \DomainException('Invalid Zen exchange request.');
        $zen = $amount * (int)$this->settings['exchange_ratio'];
        $maximum = (int)$this->settings['max_zen'];
        if ($zen > $maximum) throw new \DomainException('The maximum Zen limit would be exceeded.');
        try {
            // The gateway owns the ledger, the transaction and the audit trail.
            $code = $this->currencies->codeForCreditConfig((int)$this->settings['credit_config']);
            $result = $this->currencies->exchange([
                'code' => $code,
                'account' => $account,
                'amount' => $amount,
                'target' => 'CHAR_ZEN',
                'character' => $character,
                'reason' => 'buyzen',
                'ratio' => (int)$this->settings['exchange_ratio'],
                'limit' => $maximum,
                'idempotency_key' => $requestId,
            ]);
            if (!empty($result['replayed'])) throw new \DomainException('This request was already processed. Reload the page.');
            return $zen;
        } catch (CommerceCoreException $error) {
            // A business rule keeps its message; the driver detail never leaves the gateway.
            throw new \DomainException($error->getMessage(), 0, $error);
        } catch (\DomainException $error) {
            throw $error;
        } catch (\Throwable $error) {
            throw new \RuntimeException('Zen exchange is unavailable. Contact support.', 0, $error);
        }
    }
}
