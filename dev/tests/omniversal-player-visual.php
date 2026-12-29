<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') exit;
require dirname(__DIR__, 2).'/includes/backend/autoload.php';

use WebEngine\Backend\Omniversal\OmniversalSdk;
use WebEngine\Backend\Omniversal\PlayerVisual;
use WebEngine\Backend\Omniversal\PlayerEditorInterface;
use WebEngine\Backend\Omniversal\PlayerStorageInterface;
use WebEngine\Backend\Omniversal\PlayerDirectoryInterface;

$checks = 0;
function visualCheck(bool $ok, string $label): void {
    global $checks;
    if (!$ok) throw new RuntimeException($label);
    ++$checks;
}
/** Generate strict typed fixture gateways without booting installed configuration. */
function visualDouble(string $interface, array $handlers) {
    static $number = 0;
    $class = 'OmniVisualDouble'.(++$number);
    $code = 'class '.$class.' implements \\'.$interface.' { public array $handlers; public function __construct(array $handlers) { $this->handlers=$handlers; }';
    foreach ((new ReflectionClass($interface))->getMethods() as $method) {
        $parameters = [];
        foreach ($method->getParameters() as $parameter) {
            $type = $parameter->getType();
            $parameters[] = ($type ? (string)$type.' ' : '').'$'.$parameter->getName().($parameter->isOptional() ? '=null' : '');
        }
        $return = $method->getReturnType();
        $code .= 'public function '.$method->getName().'('.implode(',', $parameters).')'.($return ? ': '.$return : '').' {';
        $code .= 'if (!isset($this->handlers[__FUNCTION__])) throw new \\RuntimeException("Unexpected gateway call: ".__FUNCTION__);';
        $code .= ($return && (string)$return === 'void' ? '' : 'return ').'($this->handlers[__FUNCTION__])(...func_get_args()); }';
    }
    eval($code.'}');
    return new $class($handlers);
}
$editorReads = 0;
$editor = visualDouble(PlayerEditorInterface::class, [
    'account'=>static function ($account) use (&$editorReads) {
        ++$editorReads;
        if ($account !== 'Alpha') throw new DomainException('Account not found.');
        visualCheck($account === 'Alpha', 'Exact account passed to SDK'); return ['user'=>'Alpha'];
    },
    'characters'=>static function ($account) { return [['Name'=>'Hero','Class'=>16,'Level'=>400]]; },
    // The class vocabulary owns the name of a class code.
    'classes'=>static function () { return [0=>'Dark Wizard',16=>'Dark Knight',32=>'Fairy Elf',50=>'Duel Master']; },
    'characterOwner'=>static function ($name) { return $name === 'Hero' ? 'Alpha' : 'Other'; },
    'group'=>static function () { return ['fields'=>['email'=>['column'=>'mail']], 'row'=>['mail'=>'fixture@example.invalid']]; },
]);
$storageReads = 0;
$item = ['group'=>0,'index'=>1,'serial'=>'123','level'=>7];
$storage = visualDouble(PlayerStorageInterface::class, [
    'containers'=>static function () { return ['inventory', 'equipment', 'warehouse', 'ext_warehouse']; },
    'readiness'=>static function ($container) { return ['status'=>'verified', 'reason'=>'Fixture container.', 'read_ready'=>true, 'write_ready'=>true, 'table'=>'Fixture']; },
    'read'=>static function ($type, $account, $name) use (&$storageReads, $item) {
        ++$storageReads;
        return ['geometry'=>['width'=>8,'height'=>$type === 'warehouse' ? 15 : 8,'offset'=>$type === 'warehouse' ? 0 : 12,'item_bytes'=>16],
            'items_hex'=>str_repeat('F', 3840), 'all_items'=>[0=>$item,12=>$item]];
    },
    'items'=>static function ($data) { return $data['all_items']; },
    'writable'=>static function ($data) { return ($data['write_ready'] ?? false) === true; },
    'refusal'=>static function ($data) { return ($data['write_ready'] ?? false) === true ? null : 'This container is read only on this deployment.'; },
]);
$directory = visualDouble(PlayerDirectoryInterface::class, [
    'search'=>static function ($kind, $term, $page) { visualCheck([$kind,$term,$page] === ['account','Al',2], 'Bounded search delegated intact'); return ['rows'=>[['account'=>'Alpha']], 'has_more'=>false]; },
]);
$tooltip = new class {
    public function buildPayload(array $item): array { return ['title'=>['name'=>'Synthetic Sword','text'=>'Excellent Synthetic Sword'],
        'image'=>'/fixture/sword.png', 'dimensions'=>['width'=>2,'height'=>3], 'html'=>'<div>Fixture tooltip</div>']; }
};
$commerce = new class($tooltip) {
    private $tooltip;
    public function __construct($tooltip) { $this->tooltip=$tooltip; }
    public function tooltip() { return $this->tooltip; }
};
$owner = true;
$authorized = static function () use (&$owner): bool { return $owner; };
$never = static function () { throw new RuntimeException('Unrelated SDK service resolved'); };
$args = array_fill(0, 25, null); $args[0]=$never; $args[1]=$never;
$args[15]=static function () use ($storage) { return $storage; };
$args[16]=static function () use ($directory) { return $directory; };
$args[19]=static function () use ($editor) { return $editor; };
$sdk = null;
$args[24]=static function () use (&$sdk, $commerce, $authorized) {
    return new PlayerVisual($sdk, static function () use ($commerce) { return $commerce; }, $authorized);
};
$sdk = new OmniversalSdk(...$args);
$workspace = $sdk->playerVisual();
visualCheck($workspace instanceof PlayerVisual && $sdk->playerVisual() === $workspace, 'The SDK owns one player visual gateway.');
visualCheck($sdk->architecture()['gateways']['player_visual']['configured'] === true, 'The SDK reports the player visual gateway as configured.');
$capabilities = $workspace->read('capabilities', []);
visualCheck($capabilities['item_write'] === true, 'The capability read declares the item writes the authority serves');
visualCheck(isset($capabilities['containers']['warehouse']['write_ready']), 'The capability read carries the readiness of each container');
$workspace->read('search', ['kind'=>'account','q'=>'Al','page'=>'2']);
$account = $workspace->read('account', ['account'=>'Alpha']);
visualCheck($account['characters'][0] === ['name'=>'Hero','class'=>'16','level'=>'400','class_name'=>'Dark Knight'], 'Original summary shape with exact decimal strings and the published class name');
visualCheck($account['overview']['connection']['state'] === 'unknown', 'Missing transaction evidence never presented as offline authorization');
$snapshot = $workspace->read('snapshot', ['account'=>'Alpha','type'=>'warehouse']);
visualCheck($snapshot['geometry']['height'] === 15 && $snapshot['write_ready'] === false, 'Geometry comes from SDK and reads do not enable writes');
$items = (array)$snapshot['state']['items'];
visualCheck($items[0]['image'] === '/fixture/sword.png' && $items[0]['tooltip_html'] === '<div>Fixture tooltip</div>', 'Commerce icon and tooltip preserved');
visualCheck($items[0]['width'] === 2 && $items[0]['height'] === 3 && strlen($items[0]['raw_hex']) === 32, 'Dimensions and exact slot bytes preserved');
$snapshot = $workspace->read('snapshot', ['account'=>'Alpha','type'=>'inventory','character'=>'Hero']);
visualCheck(isset(((array)$snapshot['state']['equipment'])[0]) && isset(((array)$snapshot['state']['bag'])[0]), 'Equipment absolute and bag relative slots match original renderer');
$before = $storageReads;
try { $workspace->read('snapshot', ['account'=>'Alpha','type'=>'inventory','character'=>'Intruder']); throw new RuntimeException('Ownership mismatch accepted'); }
catch (DomainException $expected) { visualCheck($storageReads === $before, 'Ownership denied before storage resolution'); }
try { $workspace->read('search', ['kind'=>'account','page'=>[]]); throw new RuntimeException('Invalid page accepted'); }
catch (InvalidArgumentException $expected) { ++$checks; }
$before = $storageReads; $beforeReads = $editorReads;
try { $workspace->read('snapshot', ['account'=>'Unknown','type'=>'warehouse']); throw new RuntimeException('Unknown account accepted'); }
catch (DomainException $expected) { visualCheck($storageReads === $before, 'Unknown account refused before storage resolution'); }
$beforeReads = $editorReads;
try { $workspace->read('account', ['account'=>'Unknown']); throw new RuntimeException('Unknown account accepted'); }
catch (DomainException $expected) { visualCheck($editorReads === $beforeReads + 1, 'Unknown account reaches the editor read and is refused there'); }
$owner = false;
$before = $editorReads; $beforeReads = $storageReads;
try { $workspace->read('account', ['account'=>'Alpha']); throw new RuntimeException('Non-owner accepted'); }
catch (DomainException $expected) { visualCheck($editorReads === $before && $storageReads === $beforeReads, 'Non-owner refused before any account or storage read'); }
$owner = true;
echo 'PASS: '.$checks." Omniversal SDK player visual response contract checks. Synthetic only.\n";
