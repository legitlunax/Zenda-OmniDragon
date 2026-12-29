<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2).'/includes/backend/src/Game/KayitoAccountSchema.php';
require_once dirname(__DIR__, 2).'/includes/backend/src/Game/KayitoInstallerPlan.php';

use WebEngine\Backend\Game\KayitoAccountSchema;
use WebEngine\Backend\Game\KayitoInstallerPlan;

/** A selected native catalog, never session-supplied SQL, defines the website-only account addon. */
final class SetupKayitoSchema
{
    private array $plan;

    public function __construct(array $snapshot)
    {
        try {
            $this->plan = KayitoAccountSchema::plan($snapshot);
        } catch (DomainException $error) {
            throw new SetupSchemaException('The Kayito native catalog cannot prepare the website account addon. Retest the selected database connections.');
        }
    }

    public function entry(): array
    {
        return array(
            'id'=>'kayito-accounts', 'title'=>'Kayito website account identities', 'connection'=>'Me_MuOnline',
            'filename'=>'ZendaWeb_ACCOUNTS.sql', 'source'=>'install/sql/ZendaWeb_ACCOUNTS.sql',
            'tables'=>array('ZendaWeb_KAYITO_SETTINGS','ZendaWeb_KAYITO_ACCOUNT_IDS','ZendaWeb_KAYITO_ACCOUNTS'),
            'dependencies'=>array(), 'description'=>'Adds website IDs and an account view inside the selected native database. Native tables remain unchanged.',
            'nativeRequirements'=>array('MEMB_INFO'), 'nativeTypes'=>array('MEMB_INFO'=>'U'),
            'objectTypes'=>array('ZendaWeb_KAYITO_ACCOUNTS'=>'V'),
            'modules'=>array('ZendaWeb_KAYITO_ENSURE_ACCOUNT'=>'P','ZendaWeb_KAYITO_ACCOUNTS_INSERT'=>'TR','ZendaWeb_KAYITO_ACCOUNTS_UPDATE'=>'TR','ZendaWeb_KAYITO_ACCOUNTS_DELETE'=>'TR'),
            'columns'=>array(
                'ZendaWeb_KAYITO_SETTINGS'=>array('id','OwnerTag','Format','source_database','SchemaHash'),
                'ZendaWeb_KAYITO_ACCOUNT_IDS'=>array('MemberID','AccountID'),
                'ZendaWeb_KAYITO_ACCOUNTS'=>array('memb___id','memb__pwd','memb_guid','mail_addr','bloc_code','AccountLevel','AccountExpireDate')
            )
        );
    }

    public function batches(): array
    {
        $prefix='USE ['.$this->plan['database']."];\n";
        $batches=array();
        foreach ($this->plan['batches'] as $batch) {
            if ($batch['database'] !== $this->plan['database'] || strpos($batch['sql'],$prefix)!==0) {
                throw new SetupSchemaException('The Kayito addon target does not match the selected native database.');
            }
            // Setup owns one supplied connection and transaction; generated USE cannot change it.
            $sql=substr($batch['sql'],strlen($prefix));
            if (preg_match('/^\s*USE\b|\b(?:CREATE|DROP)\s+DATABASE\b|\bDROP\s+TABLE\b|\bTRUNCATE\s+TABLE\b/im',$sql)) {
                throw new SetupSchemaException('The Kayito addon contains a forbidden database operation.');
            }
            $batches[]=$sql;
        }
        return $batches;
    }

    /** Catalog-only revalidation on the transaction owner; no native account rows are read. */
    public function assertCurrent($database): void
    {
        if (!isset($database->db) || !is_object($database->db) || !method_exists($database->db,'prepare')) {
            throw new SetupSchemaException('The Kayito native catalog connection is unavailable.');
        }
        try {
            $snapshot=KayitoInstallerPlan::inspect($database->db,$this->plan['database']);
            $current=KayitoAccountSchema::plan($snapshot);
        } catch (DomainException $error) {
            throw new SetupSchemaException('The Kayito native database or catalog changed. Retest connections before applying website addons.');
        }
        if (!hash_equals($this->plan['schema_hash'],$current['schema_hash'])) {
            throw new SetupSchemaException('The Kayito native schema changed. Retest connections before applying website addons.');
        }
    }
}
