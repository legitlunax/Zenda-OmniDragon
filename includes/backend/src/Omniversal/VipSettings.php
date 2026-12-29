<?php
declare(strict_types=1);
namespace WebEngine\Backend\Omniversal;

use WebEngine\Backend\Commerce\VipConfiguration;
use WebEngine\Backend\Config\Repository;

/** Sole administration mapping writer, preserving effective-mapping revision semantics. */
final class VipSettings implements VipSettingsInterface
{
    private Repository $config;
    private $connection;
    public function __construct(Repository $config, callable $connection) { $this->config = $config; $this->connection = $connection; }

    public function snapshot(): array
    {
        $this->config->forget('vip');
        $this->config->forget('vipshop');
        return $this->describe(VipConfiguration::resolve($this->config->json('vipshop', []), $this->config->json('vip', [])));
    }

    public function replace(array $mapping, string $revision): array
    {
        $candidate = VipConfiguration::resolve([], $mapping);
        [$schema, $table] = VipConfiguration::tableParts($candidate['vip_table']);
        try {
            $database = ($this->connection)($candidate['vip_database']);
            if (!is_object($database) || !method_exists($database, 'fetchAllOrFail')) throw new \LogicException('A strict VIP schema reader is required.');
            $metadata = $database->fetchAllOrFail('SELECT COLUMN_NAME,DATA_TYPE FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA=? AND TABLE_NAME=?', [$schema, $table]);
            if (!is_array($metadata)) throw new \RuntimeException('Invalid VIP schema result.');
            foreach ($metadata as $row) if (!is_array($row) || !is_string($row['COLUMN_NAME'] ?? null) || !is_string($row['DATA_TYPE'] ?? null)) throw new \RuntimeException('Invalid VIP schema row.');
            $columns = array_column($metadata, 'DATA_TYPE', 'COLUMN_NAME');
        } catch (\Throwable $error) {
            throw new \RuntimeException('VIP schema is unavailable. Please try again.', 0, $error);
        }
        foreach (['vip_id_col','vip_level_col','vip_expire_col'] as $key) if (!isset($columns[$candidate[$key]])) throw new \DomainException('The selected VIP table or columns do not exist in this database.');
        if (!in_array($columns[$candidate['vip_level_col']], ['tinyint','smallint','int','bigint'], true)) throw new \DomainException('The VIP level column must store integers.');
        if (!in_array($columns[$candidate['vip_expire_col']], ['datetime','datetime2','smalldatetime'], true)) throw new \DomainException('The VIP expiration column must store a date and time.');
        $ownerTypes = $candidate['vip_user_id'] === 'userid' ? ['tinyint','smallint','int','bigint'] : ['char','varchar','nchar','nvarchar'];
        if (!in_array($columns[$candidate['vip_id_col']], $ownerTypes, true)) throw new \DomainException('The owner column type does not match the selected account identifier.');
        $this->config->forget('vipshop');
        $shop = $this->config->json('vipshop', []);
        $this->config->update('vip', static function(array $saved) use ($candidate, $revision, $shop): array {
            $current = VipConfiguration::resolve($shop, $saved);
            if (!hash_equals(hash('sha256', json_encode($current)), $revision)) throw new \DomainException('VIP settings changed. Reload before saving.');
            return $candidate;
        }, []);
        return $this->describe($candidate);
    }

    private function describe(array $mapping): array
    {
        return ['mapping'=>$mapping, 'revision'=>hash('sha256', json_encode($mapping))];
    }
}