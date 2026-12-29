<?php
declare(strict_types=1);
/** Read-only source inventory. No installed bootstrap, database, HTTP or configuration. */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
$root = dirname(__DIR__,2);
$violations = [];
$sdk = 'includes/backend/src/Database/Universal/';
$pattern = '/\b(?:SELECT\s+(?:.+?\s+FROM\b|OBJECT_ID\b)|INSERT\s+INTO\b|UPDATE\s+.+?\s+SET\b|DELETE\s+FROM\b|(?:CREATE|ALTER|DROP)\s+TABLE\b|EXEC\s+.+?sp_)/is';
foreach (['includes','modules','admincp','install','api','templates'] as $directory) {
    if (!is_dir($root.'/'.$directory)) continue;
    $iterator = new RecursiveIteratorIterator(new RecursiveCallbackFilterIterator(
        new RecursiveDirectoryIterator($root.'/'.$directory,FilesystemIterator::SKIP_DOTS),
        static function(SplFileInfo $file): bool {
            return !$file->isLink() && (!$file->isDir() || !in_array(strtolower($file->getFilename()),['vendor','node_modules','cache','logs','.git'],true));
        }
    ));
    foreach ($iterator as $file) {
        if (!$file->isFile() || !in_array(strtolower($file->getExtension()),['php','sql'],true)) continue;
        $relative = str_replace('\\','/',substr($file->getPathname(),strlen($root)+1));
        if (strpos($relative,$sdk)===0) continue;
        if (strtolower($file->getExtension())==='sql') {
            $violations[$relative] = ['sql_resources'=>1,'lines'=>[]];
            continue;
        }
        foreach (token_get_all((string)file_get_contents($file->getPathname())) as $token) {
            if (!is_array($token) || !in_array($token[0],[T_CONSTANT_ENCAPSED_STRING,T_ENCAPSED_AND_WHITESPACE],true)) continue;
            if (preg_match($pattern,$token[1])) $violations[$relative]['lines'][$token[2]] = $token[2];
        }
    }
}
ksort($violations);
echo "SQL ownership candidates outside Universal SDK (read-only PHP literal / SQL resource audit):\n";
foreach ($violations as $file=>$details) {
    echo str_replace('/',DIRECTORY_SEPARATOR,$root.'/'.$file).': '.(!empty($details['sql_resources'])?'SQL resource':implode(',',array_values($details['lines']))).PHP_EOL;
}
echo count($violations).' files require review. Dynamic/generated queries and non-PHP consumers require separate review.'.PHP_EOL;
echo "Migrated consumer boundaries are enforced by UniversalPersistenceBoundaryTest. Use --strict for the eventual zero-debt gate.\n";
exit(in_array('--strict',$argv,true) && $violations ? 1 : 0);