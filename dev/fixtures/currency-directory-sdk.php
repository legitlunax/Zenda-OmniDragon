<?php
declare(strict_types=1);
/** CLI-only composition of the real typed SDK/directory with a synthetic strict reader. */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
function currencyDirectoryFixtureSdk(callable $rows, ?callable $apiPolicy = null, ?callable $definitions = null, ?callable $schemaCatalog = null, ?callable $vipSettings = null, ?callable $events = null, ?callable $commerce = null): \WebEngine\Backend\Omniversal\OmniversalSdk
{
    $unused=static function(){throw new LogicException('Unrelated SDK gateway resolved in currency fixture.');};
    $factory=static function()use($rows){
        $database=new class($rows){
            private $rows;
            public function __construct(callable $rows){$this->rows=$rows;}
            public function fetchAllOrFail($sql,array $params=[]):array{return ($this->rows)();}
        };
        return new \WebEngine\Backend\Omniversal\PlayerCurrencyDirectory($database);
    };
    return new \WebEngine\Backend\Omniversal\OmniversalSdk($unused,$unused,null,null,null,null,null,$apiPolicy,null,null,null,null,null,null,null,null,null,null,null,null,$factory,$definitions,$schemaCatalog,$vipSettings,null,null,null,$commerce,$events);
}