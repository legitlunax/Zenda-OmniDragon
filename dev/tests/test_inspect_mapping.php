<?php
define('access', 'test');
require_once __DIR__ . '/../../includes/backend/autoload.php';

$k = backend();
$udb = $k->services()->get('universal.db');
$mapping = $udb->mapping();
echo "Warehouse domain:\n" . json_encode($mapping['domains']['warehouse'] ?? null, JSON_PRETTY_PRINT) . PHP_EOL;

$db = $k->connections()->get('MuOnline');
$accs = $db->query_fetch("SELECT TOP 5 AccountID FROM warehouse");
echo "Warehouse rows in MuOnline:\n" . json_encode($accs, JSON_PRETTY_PRINT) . PHP_EOL;

$chars = $db->query_fetch("SELECT TOP 5 AccountID, Name FROM Character");
echo "Characters in MuOnline:\n" . json_encode($chars, JSON_PRETTY_PRINT) . PHP_EOL;

