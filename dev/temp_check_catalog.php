<?php
define('access', 'api');
$k = require __DIR__ . '/../api/bootstrap.php';
$k->bootApi();
$cc = $k->services()->get('commerce.core');
$conn = $cc->connection();
echo "CommerceCore connection class: " . get_class($conn) . "\n";
$rows = $conn->fetchAll("SELECT TOP 5 item_group, item_index, name FROM dbo.ZendaWeb_item_catalog ORDER BY item_group, item_index");
print_r($rows);

