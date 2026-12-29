<?php
declare(strict_types=1);
// Compatibility data entry point; SDK owns seed definitions.
return require dirname(__DIR__, 2) . '/backend/src/Database/Universal/Commerce/Resources/webshop-seeds.php';
