<?php
declare(strict_types=1);
namespace WebEngine\Backend\Commerce;

use WebEngine\Backend\Commerce\Config\Settings;
use WebEngine\Backend\Config\Repository;
use WebEngine\Backend\Database\Universal\Commerce\Contracts\SqlConnectionInterface;
use WebEngine\Backend\Database\Universal\Commerce\Persistence\CoreSchema;
use WebEngine\Backend\Database\Universal\Commerce\Persistence\SettingsRepository;

/** One settings lifecycle. Persistence stays on the caller's owning website session. */
final class ItemCommerceSettings
{
    private Repository $configuration;
    private $connectionFactory;
    private $activationGate;
    private string $schema;
    private ?array $current=null;

    public function __construct(Repository $configuration,callable $connectionFactory,callable $activationGate,string $schema='dbo')
    {
        $this->configuration=$configuration;$this->connectionFactory=$connectionFactory;
        $this->activationGate=$activationGate;$this->schema=$schema;
    }
    private function connection():SqlConnectionInterface
    {
        $connection=($this->connectionFactory)();
        if(!$connection instanceof SqlConnectionInterface)throw new \LogicException('A Commerce MSSQL connection is required.');
        return $connection;
    }
    public function read():array
    {
        if($this->current!==null)return $this->current;
        // The activated universal draft is the primary compatibility authority.
        try {
            $webengine = $this->configuration->json('webengine', []);
            $activeCommerce = $webengine['game_autodraft']['active']['commerce'] ?? null;
            if (is_array($activeCommerce) && !empty($activeCommerce)) {
                return $this->current = Settings::validate($activeCommerce);
            }
            $draftCommerce = $webengine['game_autodraft']['draft']['commerce'] ?? null;
            if (is_array($draftCommerce) && !empty($draftCommerce)) {
                return $this->current = Settings::validate($draftCommerce);
            }
            if (isset($webengine['game_autodraft']['active']) && is_array($webengine['game_autodraft']['active'])) {
                $fallback = Settings::validate($this->configuration->json('commerce-core', Settings::defaults()));
                $derived = \WebEngine\Backend\Database\Universal\Commerce\CommerceCandidate::fromDraft($webengine['game_autodraft']['active'], $fallback, $this->configuration->legacy(), false);
                return $this->current = Settings::validate($derived);
            }
        } catch (\Throwable $error) {
            if ($error instanceof \DomainException || $error instanceof \JsonException) throw $error;
        }
        $fallback=Settings::validate($this->configuration->json('commerce-core',Settings::defaults()));
        try {$stored=(new SettingsRepository($this->connection(),$this->schema))->read('commerce.settings');}
        catch(\Throwable $error) {
            // Preserve the pre-migration bootstrap path when website storage is unavailable.
            // A retrieved document is validated outside this catch: invalid data is not absence.
            if($error instanceof \DomainException||$error instanceof \JsonException)throw $error;
            return $this->current=$fallback;
        }
        return $this->current=$stored!==null?Settings::validate($stored):$fallback;
    }
    public function save(array $input,string $actor,string $ip):void
    {
        $next=Settings::validate($input);
        Settings::assertFormatApproval($next);
        // Draft authority and activation evidence are checked before any persistence.
        ($this->activationGate)($next);
        $connection=$this->connection();
        $repository=new SettingsRepository($connection,$this->schema);
        $savedToDatabase=$repository->available();
        if($savedToDatabase){
            CoreSchema::assertReady($connection,$this->schema);
            $connection->transaction(static function()use($repository,$next,$actor,$ip):void{
                $repository->saveInTransaction('commerce.settings',$next,$actor,$ip);
            });
        }
        try {
            $this->configuration->save('commerce-core',$next);
            $webengine = $this->configuration->json('webengine', []);
            $changed = false;
            if (isset($webengine['game_autodraft']['active']) && is_array($webengine['game_autodraft']['active'])) {
                $webengine['game_autodraft']['active']['commerce'] = $next;
                $changed = true;
            }
            if (isset($webengine['game_autodraft']['draft']) && is_array($webengine['game_autodraft']['draft'])) {
                $webengine['game_autodraft']['draft']['commerce'] = $next;
                $changed = true;
            }
            if ($changed) {
                $this->configuration->save('webengine', $webengine);
            }
        }
        catch(\Throwable $error){if(!$savedToDatabase)throw $error;}
        $this->current=null;
    }
}