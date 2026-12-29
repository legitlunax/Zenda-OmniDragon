<?php
declare(strict_types=1);
// Only the reviewed native source package is loadable here; no legacy class map or host bootstrap.
$nativeSources=[];
foreach (require __DIR__.'/sources.php' as $nativeClass=>$nativeFile) {
    $nativeSources[$nativeClass]=__DIR__.'/../'.$nativeFile;
}
spl_autoload_register(static function (string $class) use ($nativeSources): void {
    if (strpos($class, 'WebEngine\\Backend\\') !== 0 && strpos($class, 'ZendaMod\\CommerceCore\\') !== 0) return;
    if (!isset($nativeSources[$class])) throw new LogicException('Undeclared native package dependency.');
    require_once $nativeSources[$class];
});
unset($nativeSources, $nativeFile, $nativeClass);
