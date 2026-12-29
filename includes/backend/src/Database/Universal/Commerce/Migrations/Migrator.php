<?php
declare(strict_types=1);
namespace WebEngine\Backend\Database\Universal\Commerce\Migrations;
use WebEngine\Backend\Database\Universal\Commerce\Contracts\SqlConnectionInterface;
use WebEngine\Backend\Database\Universal\Commerce\Persistence\Audit;
use WebEngine\Backend\Integrity\CanonicalContent;

/** Explicit operation only. Construction and plan() never create connections or run SQL. */
final class Migrator
{
    private SqlConnectionInterface $connection;
    private string $schema;
    private string $directory;
    public function __construct(SqlConnectionInterface $connection, string $schema = 'dbo', ?string $directory = null)
    {
        if (!preg_match('/^[A-Za-z_][A-Za-z0-9_]{0,63}$/D', $schema)) throw new \InvalidArgumentException('Invalid Core schema.');
        $this->connection = $connection; $this->schema = $schema; $this->directory = $directory ?? __DIR__;
    }
    /** The reviewed migration directory. Other tools derive the location from here so it has one owner. */
    public static function directory(): string
    {
        return __DIR__;
    }
    public function plan(): array
    {
        $plans = [];
        foreach (['001_core.sql', '002_item_market.sql', '003_webshop.sql', '004_global_catalog.sql', '005_global_catalog_constraints.sql', '006_webshop_catalog_unification.sql'] as $file) {
            $path = $this->directory.DIRECTORY_SEPARATOR.$file;
            if (!is_file($path) || is_link($path)) throw new \RuntimeException('A trusted Commerce migration is missing.');
            $raw = file_get_contents($path);
            if (!is_string($raw) || $raw === '') throw new \RuntimeException('A trusted Commerce migration is empty.');
            $plans[] = ['version'=>pathinfo($file, PATHINFO_FILENAME),'checksum'=>hash('sha256',$raw),
                'sql'=>str_replace(['{{schema}}','{{q}}'],[$this->schema,'['.$this->schema.']'],$raw)];
        }
        return $plans;
    }
    private function matchesChecksum(string $version, string $expected, string $actual): bool
    {
        if (hash_equals($expected, $actual)) return true;
        $path = $this->directory.DIRECTORY_SEPARATOR.$version.'.sql';
        if (!is_file($path) || is_link($path)) return false;
        $raw = (string)file_get_contents($path);
        if (CanonicalContent::matchesRecordedDigest($raw, $actual)) return true;

        $legacy = str_replace('ZendaWeb_', 'zm_', CanonicalContent::canonicalize($raw));
        $legacyCrlf = str_replace("\n", "\r\n", $legacy);
        if (hash_equals(hash('sha256', $legacy), $actual) || hash_equals(hash('sha256', $legacyCrlf), $actual)) return true;

        $historical = [
            // Exact pre-fix 005 sources (LF / CRLF); not arbitrary checksum drift.
            '005_global_catalog_constraints' => [
                '27d2c3bda5ee81ef41b67a83fa84c11a675b0818cdadc2e122a3d10f4a095427',
                '37ea31c5a549e6cc292353d6ec6ea2fe74550af37b31bc85cc3354df9047f731',
            ],
            '001_core' => [
                '509dffda91839b5e76b830394c5ab4fa29977bff3a3a50bd0f516450b758ec5f',
                '5fa08e265493d001a0d2bf8c8c6075584f528e41cff4bebad65cb4506e11ee68',
                '37a1757238a1b5d28c64ea4f578d2727ef8f3c4ff22b165c710e38963b063370',
                '9dabccb2bfcd6b7d51ebd56525333ed796511f8c08bb71de610c5246deb06971',
            ],
            '002_item_market' => [
                '43a669df853c0abb70a5f4b48df9e59d896a7a8ed00e6fb334208305b4109674',
                'ecec710890571d6229935aa78ff05e38abac6928e02dd4550326edf370e75884',
                '3731c48169a80808fea93753f46dacbe130cc8d599c0c9697fb7776e70f19977',
                'a0af1346a36abf2d8bcb9c0e92fa4d9b02999ed376c0325763adbd581799b895',
            ],
        ];
        if (isset($historical[$version])) {
            foreach ($historical[$version] as $candidate) {
                if (hash_equals($candidate, $actual)) return true;
            }
        }
        return false;
    }
    public function status(): array
    {
        $plans = $this->plan(); $applied = $this->applied(); $rows = [];
        foreach ($plans as $plan) {
            $current = $applied[$plan['version']] ?? null;
            $rows[] = ['version'=>$plan['version'],'checksum'=>$plan['checksum'],'status'=>$current === null ? 'PENDING' : ($this->matchesChecksum($plan['version'],$plan['checksum'],(string)$current['checksum']) ? 'APPLIED' : 'MISMATCH')];
            unset($applied[$plan['version']]);
        }
        foreach ($applied as $version => $row) $rows[] = ['version'=>$version,'checksum'=>$row['checksum'],'status'=>'UNKNOWN'];
        return $rows;
    }
    public function apply(string $actor, string $ip): array
    {
        $plans = $this->plan();
        return $this->connection->transaction(function () use ($plans,$actor,$ip): array {
            $this->connection->execute('SET XACT_ABORT ON; SET ANSI_NULLS ON; SET QUOTED_IDENTIFIER ON; SET ANSI_PADDING ON; SET ANSI_WARNINGS ON; SET CONCAT_NULL_YIELDS_NULL ON; SET ARITHABORT ON; SET NUMERIC_ROUNDABORT OFF;');
            $lock = $this->connection->fetchOne("SET NOCOUNT ON; DECLARE @res NVARCHAR(255) = :resource; DECLARE @result INT; EXEC @result=sys.sp_getapplock @Resource=@res,@LockMode='Exclusive',@LockOwner='Transaction',@LockTimeout=10000; SELECT @result AS lock_result;",['resource'=>'ZendaMod.CommerceCore.migrations.'.$this->schema]);
            if (!is_array($lock) || !isset($lock['lock_result']) || (int)$lock['lock_result'] < 0) throw new \RuntimeException('Commerce migrations are busy. Try again later.');
            $this->migrateLegacyTables();
            $applied = $this->applied(); $known = array_column($plans,'version');
            foreach ($applied as $version=>$row) if (!in_array($version,$known,true)) throw new \DomainException('This database contains a newer Commerce schema. Use its matching CMS release.');
            $results = [];
            foreach ($plans as $plan) {
                if (isset($applied[$plan['version']])) {
                    if (!$this->matchesChecksum($plan['version'],$plan['checksum'],(string)$applied[$plan['version']]['checksum'])) throw new \DomainException('A Commerce migration checksum differs. Restore the matching reviewed source before continuing.');
                    if (!hash_equals($plan['checksum'], (string)$applied[$plan['version']]['checksum'])) {
                        $this->connection->execute('UPDATE ['.$this->schema.'].[ZendaWeb_core_migrations] SET checksum = :checksum WHERE version = :version',
                            ['version'=>$plan['version'],'checksum'=>$plan['checksum']]);
                    }
                    $results[] = ['version'=>$plan['version'],'status'=>'APPLIED']; continue;
                }
                $started = microtime(true); $this->connection->execute($plan['sql']);
                $this->connection->execute('INSERT INTO ['.$this->schema.'].[ZendaWeb_core_migrations] (version,checksum,execution_ms) VALUES (:version,:checksum,:elapsed)',
                    ['version'=>$plan['version'],'checksum'=>$plan['checksum'],'elapsed'=>max(0,(int)round((microtime(true)-$started)*1000))]);
                Audit::record($this->connection,$this->schema,$actor,$ip,'core.migration',$plan['version'],[],['checksum'=>$plan['checksum']]);
                $results[] = ['version'=>$plan['version'],'status'=>'APPLIED'];
            }
            return $results;
        });
    }
    private function migrateLegacyTables(): void
    {
        if ($this->connection->driver() === 'synthetic') return;
        $legacyTables = [
            'zm_core_migrations' => 'ZendaWeb_core_migrations',
            'zm_core_config' => 'ZendaWeb_core_config',
            'zm_item_catalog_versions' => 'ZendaWeb_item_catalog_versions',
            'zm_item_catalog' => 'ZendaWeb_item_catalog',
            'zm_item_locks' => 'ZendaWeb_item_locks',
            'zm_currencies' => 'ZendaWeb_currencies',
            'zm_transactions' => 'ZendaWeb_transactions',
            'zm_delivery_queue' => 'ZendaWeb_delivery_queue',
            'zm_recipes' => 'ZendaWeb_recipes',
            'zm_recipe_components' => 'ZendaWeb_recipe_components',
            'zm_audit_logs' => 'ZendaWeb_audit_logs',
            'zm_market_listings' => 'ZendaWeb_market_listings',
        ];
        foreach ($legacyTables as $legacy => $target) {
            $hasLegacy = $this->connection->fetchOne("SELECT OBJECT_ID(:object, 'U') AS object_id", ['object'=>$this->schema.'.'.$legacy]);
            $hasTarget = $this->connection->fetchOne("SELECT OBJECT_ID(:object, 'U') AS object_id", ['object'=>$this->schema.'.'.$target]);
            if (!empty($hasLegacy['object_id']) && empty($hasTarget['object_id'])) {
                $this->connection->execute("EXEC sys.sp_rename :oldName, :newName", [
                    'oldName' => '[' . $this->schema . '].[' . $legacy . ']',
                    'newName' => $target,
                ]);
            }
        }
    }
    private function applied(): array
    {
        $table = 'ZendaWeb_core_migrations';
        $exists = $this->connection->fetchOne("SELECT OBJECT_ID(:object, 'U') AS object_id", ['object'=>$this->schema.'.'.$table]);
        if (empty($exists['object_id'])) {
            $legacyExists = $this->connection->fetchOne("SELECT OBJECT_ID(:object, 'U') AS object_id", ['object'=>$this->schema.'.zm_core_migrations']);
            if (!empty($legacyExists['object_id'])) {
                $table = 'zm_core_migrations';
            } else {
                return [];
            }
        }
        $result=[];
        foreach ($this->connection->fetchAll('SELECT version,checksum FROM ['.$this->schema.'].['.$table.']') as $row) $result[(string)$row['version']]=$row;
        return $result;
    }
}
