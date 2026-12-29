<?php
declare(strict_types=1);
namespace WebEngine\Backend\Omniversal;

/** Private discovered metadata, never guessed UI choices or authorization evidence. */
interface SchemaCatalogInterface
{
    /** Ordered table => (column => column) map. Empty discovery is []; failures throw. */
    public function tables(string $connection): array;
}