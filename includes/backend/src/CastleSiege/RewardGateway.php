<?php
declare(strict_types=1);
namespace WebEngine\Backend\CastleSiege;

use WebEngine\Backend\Commerce\RewardGatewayInterface;

/** Configured rewards only; verified winners and one-per-account claims belong to the siege service. */
interface RewardGateway extends RewardGatewayInterface
{
}
