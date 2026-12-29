<?php
declare(strict_types=1);
use WebEngine\Backend\Config\Repository;
use ZendaMod\CommerceCore\Adapters\PdoMssqlConnection;
use ZendaMod\CommerceCore\Contracts\SqlConnectionInterface;

/** Explicit integration factory. No connection is opened by including this file. */
return static function(string $database):SqlConnectionInterface {
    if ($database!=='MuOnline97D') throw new DomainException('This fixture is restricted to the explicitly designated MuOnline97D test database.');
    $root=dirname(__DIR__,3);
    $settings=(new Repository($root.'/includes/config'))->legacy();
    foreach (['SQL_DB_HOST','SQL_DB_PORT','SQL_DB_USER','SQL_DB_PASS','SQL_PDO_DRIVER'] as $key) if (!array_key_exists($key,$settings)) throw new RuntimeException('The inherited test connection is incomplete.');
    // The database argument is local to this disposable test session. No configuration is saved.
    if ((int)$settings['SQL_PDO_DRIVER']!==3) throw new DomainException('This reviewed integration fixture requires the inherited PDO_ODBC driver.');
    $owner=new dB($settings['SQL_DB_HOST'],$settings['SQL_DB_PORT'],$database,$settings['SQL_DB_USER'],$settings['SQL_DB_PASS'],$settings['SQL_PDO_DRIVER']);
    if ($owner->dead||!$owner->db instanceof PDO) throw new RuntimeException('The designated MSSQL test connection is unavailable.');
    return new PdoMssqlConnection($owner);
};
