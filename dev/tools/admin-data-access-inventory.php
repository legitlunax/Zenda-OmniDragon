<?php
/** Offline, lexical inventory. Never bootstrap the installed application. */
function adminDataAccessInspect(string $source): array
{
    $evidence = [];
    $tokens = token_get_all($source);
    $significant = [];
    foreach ($tokens as $token) {
        if (is_array($token) && in_array($token[0], [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT, T_INLINE_HTML], true)) continue;
        $significant[] = $token;
    }
    foreach ($significant as $i => $token) {
        if (!is_array($token)) continue;
        [$type, $text, $line] = $token;
        $next = $significant[$i + 1] ?? null;
        $nextText = is_array($next) ? $next[1] : $next;
        $previous = $significant[$i - 1] ?? null;
        $previousText = is_array($previous) ? $previous[1] : $previous;
        $category = null;
        $reason = '';
        if ($type === T_STRING && $nextText === '(') {
            if (strtolower($text) === 'omniversalsdk') {
                $category = 'Omniversal SDK'; $reason = 'Typed SDK entry point: omniversalSdk()';
            } elseif (in_array(strtolower($text), ['query', 'query_fetch', 'query_fetch_single', 'prepare', 'exec'], true) && in_array($previousText, ['->', '?->', '::'], true)) {
                $category = 'DirectSQL'; $reason = 'Database execution call: '.$text.'() (receiver needs review)';
            } elseif (in_array(strtolower($text), ['config', 'mconfig', 'loadconfig', 'loadmoduleconfigs', 'saveconfig', 'saveconfigurations', 'file_put_contents', 'fwrite', 'unlink', 'rename'], true)) {
                $category = 'Direct'; $reason = 'Configuration or filesystem call: '.$text.'()';
            } elseif (strtolower($text) === 'backend' && !in_array($previousText, ['->', '::'], true)) {
                $category = 'Direct service'; $reason = 'Host backend() composition; not proof of SDK ownership';
            }
        }
        if ($type === T_NEW) {
            $class = is_array($next) ? $next[1] : '';
            if (in_array(strtolower(ltrim($class, '\\')), ['creditsystem', 'common', 'account', 'character', 'news', 'rankings', 'newrankings', 'guilds', 'plugins', 'cron', 'connection'], true)) {
                $category = 'LegacySDK'; $reason = 'Legacy class construction: '.$class.' (may delegate inward)';
            }
        }
        if ($type === T_CONSTANT_ENCAPSED_STRING && preg_match('/^[\'\"]\s*(SELECT\s+.+?\s+FROM\s|INSERT\s+INTO\s|UPDATE\s+\S+\s+SET\s|DELETE\s+FROM\s|CREATE\s+TABLE\s|ALTER\s+TABLE\s)/is', $text)) {
            $category = 'DirectSQL'; $reason = 'SQL-shaped string; execution/ownership requires caller review';
        }
        if ($category !== null) $evidence[] = ['category' => $category, 'line' => $line, 'reason' => $reason];
    }
    // The architecture planner explicitly declares its scores to be illustrative.
    if (strpos($source, '$auditPillars = [') !== false && strpos($source, 'ILLUSTRATIVE MODEL') !== false) {
        $evidence[] = ['category' => 'Hardcoded', 'line' => 5, 'reason' => 'Illustrative audit scores and planning content, not measured telemetry'];
    }
    $categories = array_values(array_unique(array_column($evidence, 'category')));
    sort($categories);
    if (!$categories) $categories = ['NoSDK detected'];
    return ['categories' => $categories, 'evidence' => $evidence];
}

function adminDataAccessBuild(string $root): array
{
    $files = [];
    foreach (['admincp/modules', 'admincp/inc'] as $directory) {
        $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root.'/'.$directory, FilesystemIterator::SKIP_DOTS));
        foreach ($iterator as $file) {
            if ($file->getExtension() !== 'php') continue;
            $relative = str_replace('\\', '/', substr($file->getPathname(), strlen($root) + 1));
            // Disclosure infrastructure is not a data-access dependency of the page.
            if ($relative === 'admincp/inc/data-access-disclosure.php') continue;
            $source = file_get_contents($file->getPathname());
            if ($source === false) throw new RuntimeException('Cannot inspect '.$relative);
            $files[$relative] = adminDataAccessInspect($source) + ['sha256' => hash('sha256', $source), 'related' => []];
            $sources[$relative] = $source;
        }
    }
    ksort($files);
    // Literal PHP include targets only; dynamic includes remain explicitly unproven.
    foreach ($sources ?? [] as $path => $source) {
        $php = '';
        foreach (token_get_all($source) as $token) {
            if (is_array($token) && in_array($token[0], [T_COMMENT, T_DOC_COMMENT, T_INLINE_HTML], true)) continue;
            $php .= is_array($token) ? $token[1] : $token;
        }
        preg_match_all('/\b(?:require_once|include_once|require|include)\b[^;]*?[\'\"]([^\'\"]+\.php)[\'\"]/i', $php, $matches);
        foreach ($matches[1] as $literal) {
            $suffix = ltrim(str_replace('\\', '/', $literal), '/.');
            $candidates = [];
            foreach (array_keys($files) as $candidate) {
                if (substr($candidate, -strlen('/'.$suffix)) === '/'.$suffix) $candidates[] = $candidate;
            }
            if (count($candidates) === 1 && $candidates[0] !== $path) $files[$path]['related'][] = $candidates[0];
        }
        $files[$path]['related'] = array_values(array_unique($files[$path]['related']));
        sort($files[$path]['related']);
    }
    return ['version' => 1, 'method' => 'Offline lexical inventory; not a transitive execution audit', 'files' => $files];
}

if (PHP_SAPI === 'cli' && realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    $root = dirname(__DIR__, 2);
    $target = $root.'/admincp/data/data-access-inventory.json';
    $json = json_encode(adminDataAccessBuild($root), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR).PHP_EOL;
    if (in_array('--check', $argv, true)) {
        if (!is_file($target) || file_get_contents($target) !== $json) {
            fwrite(STDERR, "AdminCP data-access inventory is stale. Regenerate it.\n"); exit(1);
        }
        echo "AdminCP data-access inventory is current.\n";
    } else {
        if (!is_dir(dirname($target))) mkdir(dirname($target), 0755, true);
        if (file_put_contents($target, $json) === false) throw new RuntimeException('Cannot write inventory.');
        echo 'Inventoried '.count(json_decode($json, true)['files'])." AdminCP PHP files.\n";
    }
}