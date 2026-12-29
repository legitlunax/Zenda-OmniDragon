<?php
declare(strict_types=1);

use WebEngine\Backend\Commerce\ConfiguredRewardGateway;
use WebEngine\Backend\Commerce\CreditCurrencies;
use WebEngine\Backend\Commerce\VipConfiguration;

return static function (callable $check, callable $throws): void {
    $db = new class {
        public array $rows = [];
        public ?Throwable $failure = null;
        public array $queries = [];
        public function fetchAllOrFail($sql, array $params = []): array
        {
            $this->queries[] = [$sql, $params];
            if ($this->failure !== null) throw $this->failure;
            return $this->rows;
        }
    };
    $wallet = new CreditCurrencies($db, ['SQL_DB_NAME' => 'SyntheticGame']);
    $mapping = VipConfiguration::resolve([], []);
    $identity = ['username' => 'tester', 'user_id' => 7];
    $method = new ReflectionMethod(ConfiguredRewardGateway::class, 'vipRow');
    $method->setAccessible(true);

    foreach ([WebEngine\Backend\Lottery\ConfiguredRewards::class, WebEngine\Backend\CastleSiege\ConfiguredRewards::class] as $class) {
        // Exercise the shared read without bootstrapping installed services or VIPShop.
        $gateway = (new ReflectionClass($class))->newInstanceWithoutConstructor();
        foreach (['db' => $db, 'wallet' => $wallet] as $name => $value) {
            $property = new ReflectionProperty(ConfiguredRewardGateway::class, $name);
            $property->setAccessible(true);
            $property->setValue($gateway, $value);
        }
        $read = static fn(bool $lock) => $method->invoke($gateway, $identity, $mapping, $lock);
        $db->failure = new RuntimeException('Synthetic VIP read failure.');
        $throws(static fn() => $read(true), $class . ': locked read failure aborts delivery', RuntimeException::class);
        $check($read(false) === null, $class . ': optional display read retains its unavailable fallback');
        $db->failure = new DomainException('Synthetic mapping failure.');
        $throws(static fn() => $read(true), $class . ': locked mapping failures are not treated as missing VIP rows', DomainException::class);
        $db->failure = null;
        $db->rows = [];
        $check($read(true) === null, $class . ': a successful empty read still permits a new VIP row');
        $db->rows = [['level' => 3, 'expires' => '2099-01-01 00:00:00']];
        $check($read(true) === $db->rows[0], $class . ': existing VIP tier and expiry reach downgrade protection unchanged');
        [$sql, $params] = end($db->queries);
        $check(strpos($sql, 'WITH (UPDLOCK,HOLDLOCK)') !== false && strpos($sql, '[SyntheticGame].[dbo].[MEMB_INFO]') !== false && $params === ['tester'], $class . ': locked reads use the qualified destination and bound owner');
        $db->rows[] = $db->rows[0];
        $throws(static fn() => $read(true), $class . ': duplicate VIP ownership remains rejected', DomainException::class);
        $throws(static fn() => $read(false), $class . ': display reads do not accept duplicate VIP ownership', DomainException::class);
    }
};