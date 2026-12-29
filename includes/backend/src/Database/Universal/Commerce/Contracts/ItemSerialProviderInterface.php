<?php
declare(strict_types=1);
namespace WebEngine\Backend\Database\Universal\Commerce\Contracts;
interface ItemSerialProviderInterface
{
    /** Unsigned decimal string, so 64-bit serials are never rounded by PHP floats. */
    public function next(): string;
}
