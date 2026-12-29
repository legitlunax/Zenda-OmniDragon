<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') exit;
require dirname(__DIR__, 2).'/includes/backend/autoload.php';

use WebEngine\Backend\Omniversal\Accounts;
use WebEngine\Backend\Omniversal\AccountsInterface;
use WebEngine\Backend\Omniversal\Characters;
use WebEngine\Backend\Omniversal\CharactersInterface;
use WebEngine\Backend\Omniversal\Commerce;
use WebEngine\Backend\Omniversal\CommerceInterface;
use WebEngine\Backend\Omniversal\Discord;
use WebEngine\Backend\Omniversal\DiscordInterface;
use WebEngine\Backend\Omniversal\Events;
use WebEngine\Backend\Omniversal\EventsInterface;
use WebEngine\Backend\Omniversal\Guilds;
use WebEngine\Backend\Omniversal\GuildsInterface;
use WebEngine\Backend\Omniversal\Lottery;
use WebEngine\Backend\Omniversal\LotteryInterface;
use WebEngine\Backend\Omniversal\OmniversalSdk;
use WebEngine\Backend\Omniversal\OmniversalSdkInterface;
use WebEngine\Backend\Omniversal\SocialSharing;
use WebEngine\Backend\Omniversal\SocialSharingInterface;

/**
 * Mechanism gateway composition fixture.
 *
 * Synthetic only: no database, no HTTP, no activation and no installed
 * configuration. It proves that every mechanism gateway is declared on the
 * SDK contract, that the SDK resolves it once, that a gateway without its
 * mechanism refuses instead of answering, and that the architecture map
 * publishes each gateway with its configured/resolved state.
 */
$checks = 0;
function mechanismCheck(bool $ok, string $label): void {
    global $checks;
    if (!$ok) throw new RuntimeException('FAIL: '.$label);
    ++$checks;
}

/** A typed placeholder for one declared parameter; the gateway must refuse before it is used. */
function mechanismArgument(ReflectionParameter $parameter) {
    $type = $parameter->getType();
    if (!$type instanceof ReflectionNamedType) return '';
    $name = $type->getName();
    if ($type->allowsNull() && $name !== 'mixed' && $name !== 'null') return null;
    if ($name === 'string') return 'fixture';
    if ($name === 'int') return 1;
    if ($name === 'bool') return false;
    if ($name === 'float') return 1.0;
    if ($name === 'array') return [];
    return null;
}

/** Gateway => SDK accessor, typed contract, composed instance and constructor index. */
$gateways = [
    'accounts' => ['method'=>'accounts','contract'=>AccountsInterface::class,'gateway'=>new Accounts(),'index'=>25],
    'characters' => ['method'=>'characters','contract'=>CharactersInterface::class,'gateway'=>new Characters(),'index'=>26],
    'commerce' => ['method'=>'commerce','contract'=>CommerceInterface::class,'gateway'=>new Commerce(),'index'=>27],
    'events' => ['method'=>'events','contract'=>EventsInterface::class,'gateway'=>new Events(),'index'=>28],
    'guilds' => ['method'=>'guilds','contract'=>GuildsInterface::class,'gateway'=>new Guilds(),'index'=>29],
    'lottery' => ['method'=>'lottery','contract'=>LotteryInterface::class,'gateway'=>new Lottery(),'index'=>30],
    'social_sharing' => ['method'=>'socialSharing','contract'=>SocialSharingInterface::class,'gateway'=>new SocialSharing(),'index'=>31],
    'discord' => ['method'=>'discord','contract'=>DiscordInterface::class,'gateway'=>new Discord(),'index'=>32],
];

$contract = new ReflectionClass(OmniversalSdkInterface::class);
foreach ($gateways as $key => $entry) {
    mechanismCheck($contract->hasMethod($entry['method']), 'The SDK contract declares the '.$key.' gateway');
    $return = $contract->getMethod($entry['method'])->getReturnType();
    mechanismCheck($return instanceof ReflectionNamedType && $return->getName() === $entry['contract'], 'The SDK contract types the '.$key.' gateway');
    mechanismCheck($entry['gateway'] instanceof $entry['contract'], 'The '.$key.' gateway implements its contract');
}

$never = static function () { throw new RuntimeException('Unrelated SDK gateway resolved in the mechanism fixture.'); };
$args = array_fill(0, 33, null);
$args[0] = $never; $args[1] = $never;
foreach ($gateways as $entry) $args[$entry['index']] = static fn () => $entry['gateway'];
$sdk = new OmniversalSdk(...$args);

$architecture = $sdk->architecture();
foreach ($gateways as $key => $entry) {
    mechanismCheck(isset($architecture['gateways'][$key]), 'The architecture publishes the '.$key.' gateway');
    mechanismCheck($architecture['gateways'][$key]['configured'] === true, 'The architecture reports '.$key.' as configured');
    mechanismCheck($architecture['gateways'][$key]['resolved'] === false, 'The architecture reports '.$key.' as unresolved before it is asked for');
}

foreach ($gateways as $key => $entry) {
    $resolved = $sdk->{$entry['method']}();
    mechanismCheck($resolved === $entry['gateway'], 'The SDK resolves the '.$key.' gateway');
    mechanismCheck($sdk->{$entry['method']}() === $resolved, 'The SDK resolves the '.$key.' gateway once');
    mechanismCheck($sdk->architecture()['gateways'][$key]['resolved'] === true, 'The architecture reports '.$key.' as resolved');
}

// A gateway without its mechanism refuses every operation instead of answering.
foreach ($gateways as $key => $entry) {
    $reflection = new ReflectionClass($entry['contract']);
    $operations = $reflection->getMethods();
    mechanismCheck(count($operations) > 0, 'The '.$key.' gateway names operations');
    foreach ($operations as $operation) {
        $arguments = [];
        foreach ($operation->getParameters() as $parameter) $arguments[] = mechanismArgument($parameter);
        try {
            $entry['gateway']->{$operation->getName()}(...$arguments);
            throw new RuntimeException('FAIL: '.$key.' answered without its mechanism.');
        } catch (LogicException $expected) {
            mechanismCheck(stripos($expected->getMessage(), 'mechanism is unavailable') !== false, 'The '.$key.' gateway refuses '.$operation->getName().' without its mechanism');
        }
    }
}

// An unconfigured factory refuses at the SDK boundary instead of answering.
$bare = new OmniversalSdk($never, $never);
foreach ($gateways as $key => $entry) {
    try {
        $bare->{$entry['method']}();
        throw new RuntimeException('FAIL: the unconfigured '.$key.' gateway answered.');
    } catch (LogicException $expected) {
        mechanismCheck(stripos($expected->getMessage(), 'is not configured') !== false, 'The SDK refuses an unconfigured '.$key.' gateway');
    }
    mechanismCheck($bare->architecture()['gateways'][$key]['configured'] === false, 'The architecture reports '.$key.' as unconfigured');
    mechanismCheck($bare->architecture()['gateways'][$key]['resolved'] === false, 'The architecture reports '.$key.' as unresolved');
}

echo 'PASS: '.$checks." Omniversal SDK mechanism gateway composition checks. Synthetic only.\n";
