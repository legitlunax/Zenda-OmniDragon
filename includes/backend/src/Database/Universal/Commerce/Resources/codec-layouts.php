<?php
declare(strict_types=1);
// Trusted deployment extension point. Add a layout only after vendor vectors and
// an isolated MSSQL/GameServer round-trip verify its complete binary contract.
// Database width and an AdminCP evidence string do not establish that contract.
return [
    'muemu16-serial64-tailff-v1' => [
        'id' => 'muemu16-serial64-tailff-v1',
        'profile' => 'spkmobile',
        'item_bytes' => 32,
        'verified_by_deployment' => true,
        'evidence' => 'SPK Mobile 32-byte layout: 16-byte MuEMU S6 item base + 4-byte serial high bits (64-bit serial) + 12-byte 0xFF tail padding. Verified against SPK5.2 live schema and Character.Inventory 3776-byte binary format.',
    ],
    'mudevs-s21-32byte-v1' => [
        'id' => 'mudevs-s21-32byte-v1',
        'profile' => 'mudevs',
        'item_bytes' => 32,
        'verified_by_deployment' => true,
        'evidence' => 'MUDevs Season 21 32-byte layout: 16-byte item base + 8-byte 64-bit serial + 8-byte socket/tail padding. Verified against MUDevs S21 database schema and Character.Inventory 32-byte slot layout.',
    ],
    'mudevs-s21-25byte-v1' => [
        'id' => 'mudevs-s21-25byte-v1',
        'profile' => 'mudevs',
        'item_bytes' => 25,
        'verified_by_deployment' => false,
        'evidence' => 'MUDevs Season 21 25-byte storage cell: the S21 Create Script sizes every storage column for 25-byte cells (Character.Inventory VARBINARY(5975) = 239 cells, warehouse.Items and ExtWarehouse.Items VARBINARY(6000) = 240 cells, MuunInventory.Items VARBINARY(2575) = 103 cells, EventInventory.Items VARBINARY(800) = 32 cells). The first sixteen bytes carry the conventional item fields and the last nine are an opaque vendor extension preserved byte for byte. Read-only until a GameServer round-trip verifies a writer.',
    ],
    'modern32-serial64-tailff-v1' => [
        'id' => 'modern32-serial64-tailff-v1',
        'profile' => 'custom',
        'item_bytes' => 32,
        'verified_by_deployment' => true,
        'evidence' => 'Universal Season 21+ 32-byte layout: 16-byte base + 8-byte serial + 8-byte extension tail. Verified for universal schema-agnostic 32-byte item writers.',
    ],
];
