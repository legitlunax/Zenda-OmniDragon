<?php
declare(strict_types=1);
namespace WebEngine\Backend\Database\Universal\Commerce;

use WebEngine\Backend\Database\Universal\Commerce\Contracts\{DatabaseAdapterInterface,SqlConnectionInterface,AccountRepositoryInterface,CharacterRepositoryInterface,StorageContainerInterface,CurrencyProviderInterface,ItemSerialProviderInterface,OnlineStatusVerifierInterface};
use WebEngine\Backend\Database\Universal\Commerce\Diagnostics\SchemaDiagnosticService;
use WebEngine\Backend\Database\Universal\CapabilityRegistry;
use WebEngine\Backend\Omniversal\Storage\PublishedContainerGeometry;

abstract class AbstractMssqlAdapter implements DatabaseAdapterInterface
{
    private SqlConnectionInterface $connection;
    private array $settings;
    private array $trustedSerialContracts;
    private array $repositories=[];
    private ?CapabilityRegistry $capabilities;
    public function __construct(SqlConnectionInterface $connection,array $settings,array $trustedSerialContracts=[],?CapabilityRegistry $capabilities=null)
    {
        if(!in_array($connection->driver(),['pdo_sqlsrv','pdo_dblib','pdo_odbc','sqlsrv'],true))throw new \DomainException('Commerce Core requires an MSSQL transport.');
        $this->connection=$connection;$this->settings=MappingValidator::validate($settings);
        // This registry is supplied by trusted deployment PHP, never merged from JSON settings.
        $this->trustedSerialContracts=TrustedItemContracts::validateSerialAllocators($trustedSerialContracts);
        $this->capabilities=$capabilities;
    }
    /**
     * The geometry the authority measured for one container.
     *
     * One table set has one geometry. When the deployment was measured, the
     * measurement is what the authority published, and it is what a container
     * compares its contract against. When it was not measured, there is no
     * measurement to compare against and the container behaves exactly as it
     * did before.
     *
     * @return array<string,int>|null
     */
    public function publishedGeometry(string $kind):?array
    {
        return PublishedContainerGeometry::resolve($this->capabilities??CapabilityRegistry::active(),$kind);
    }
    public function connection():SqlConnectionInterface{return $this->connection;}
    public function profile():string{return $this->settings['profile'];}
    public function capabilities():array{return array_replace($this->settings['capabilities'],['serial_generation'=>$this->serialDiagnostics()['allocation_allowed']]);}
    public function mapping():array{return $this->settings;}
    public function diagnostics():array
    {
        $report=(new SchemaDiagnosticService($this->connection,$this->settings))->inspect();
        // Serial allocation is independently gated; known existing items/currencies can work
        // while an unreviewed GameServer allocator remains unavailable.
        $report['serial']=$this->serialDiagnostics();return $report;
    }
    public function serialDiagnostics():array
    {
        return (new SchemaDiagnosticService($this->connection,$this->settings))->inspectSerialAllocator($this->trustedSerialContracts);
    }
    public function assertSerialAllocator():void
    {
        if(!$this->serialDiagnostics()['allocation_allowed'])throw new \DomainException('Item serial generation is unavailable: a reviewed allocator contract or eligible explicit unsafe override is required. Missing procedures and known contract mismatches remain blocked.');
    }
    public function assertWritable():void
    {
        if(!$this->settings['enabled'])throw new \DomainException('Commerce Core is disabled.');
        // Always obtain fresh facts on this exact session. A saved diagnostic is not authorization.
        if(!$this->diagnostics()['ok'])throw new \DomainException('Commerce Core is read-only until its schema and item format are verified.');
    }
    public function requireTransaction():void
    {
        if(!$this->connection->inTransaction())throw new \LogicException('Commerce changes require the owning transaction.');
        $state=$this->connection->fetchOne('SELECT @@TRANCOUNT AS transaction_count, XACT_STATE() AS transaction_state');
        if((int)($state['transaction_count']??0)!==1||(int)($state['transaction_state']??0)!==1)throw new \RuntimeException('Commerce transaction is no longer valid.');
    }
    public function table(array $mapping):string
    {
        return SqlIdentifier::database($this->settings[$mapping['database'].'_database']).'.'.SqlIdentifier::quote($mapping['schema']).'.'.SqlIdentifier::quote($mapping['table']);
    }
    public function accounts():AccountRepositoryInterface{return $this->repositories['accounts']??($this->repositories['accounts']=new MssqlAccountRepository($this));}
    public function characters():CharacterRepositoryInterface{return $this->repositories['characters']??($this->repositories['characters']=new MssqlCharacterRepository($this));}
    public function storage(string $kind):StorageContainerInterface
    {
        if(!in_array($kind,['inventory','warehouse','ext_warehouse'],true))throw new \DomainException('Unknown commerce storage container.');
        if($kind==='ext_warehouse'&&empty($this->settings['mappings']['ext_warehouse']['enabled']))throw new \DomainException('Additional vault support is disabled. This is not the warehouse extension: the extension is a second area inside one vault.');
        return $this->repositories['storage.'.$kind]??($this->repositories['storage.'.$kind]=new MssqlStorageContainer($this,$kind));
    }
    public function currencies():CurrencyProviderInterface{return $this->repositories['currencies']??($this->repositories['currencies']=new MssqlCurrencyProvider($this));}
    public function serials():ItemSerialProviderInterface{return $this->repositories['serials']??($this->repositories['serials']=new MssqlItemSerialProvider($this));}
    public function online():OnlineStatusVerifierInterface{return $this->repositories['online']??($this->repositories['online']=new MssqlOnlineStatusVerifier($this));}
}
