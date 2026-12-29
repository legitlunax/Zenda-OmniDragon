<?php
declare(strict_types=1);
namespace WebEngine\Backend\Database\Universal\Commerce;
use WebEngine\Backend\Database\Universal\Commerce\Contracts\{DatabaseAdapterInterface,SqlConnectionInterface};
final class AdapterFactory
{
    /**
     * The one commerce adapter.
     *
     * The capability registry is the authority that measured the deployment.
     * It is supplied by trusted deployment PHP and never read from the
     * settings, so a contract cannot bring its own measurement with it.
     */
    public static function create(SqlConnectionInterface $connection,array $settings,array $trustedSerialContracts=[],?\WebEngine\Backend\Database\Universal\CapabilityRegistry $capabilities=null):DatabaseAdapterInterface
    {
        return \WebEngine\Backend\Database\Universal\Commerce\CommerceGatewayFactory::create($connection,$settings,$trustedSerialContracts,$capabilities);
    }
}
