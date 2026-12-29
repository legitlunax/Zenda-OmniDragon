<?php
declare(strict_types=1);
// Explicit isolated loopback HTTP suite; intentionally excluded from --offline.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
$checks = 0;
function publicHttpCheck(bool $ok, string $label): void {
    global $checks;
    if (!$ok) throw new RuntimeException('FAIL: '.$label);
    ++$checks;
}
function publicHttpDom(string $html): DOMXPath {
    $document = new DOMDocument(); $previous = libxml_use_internal_errors(true);
    $document->loadHTML($html, LIBXML_NONET); libxml_clear_errors(); libxml_use_internal_errors($previous);
    return new DOMXPath($document);
}
$temporaryParent = str_replace('\\', '/', (string)realpath(sys_get_temp_dir()));
$fixtureRoot = $temporaryParent.'/webengine-public-http-'.bin2hex(random_bytes(8));
$process = null;
if (!mkdir($fixtureRoot.'/languages/en', 0700, true)) throw new RuntimeException('Could not create owned fixture.');
try {
    foreach (['en' => ['Home', 'Server information', 'Rankings'], 'es' => ['Inicio', 'Información del servidor', 'Rankings'],
        'pt' => ['Início', 'Informações do servidor', 'Rankings']] as $language => $phrases) {
        if ($language !== 'en') mkdir($fixtureRoot.'/languages/'.$language, 0700, true);
        file_put_contents($fixtureRoot.'/languages/'.$language.'/language.php', '<?php $lang = '.var_export(array_combine(['home','info','rankings'], $phrases), true).'; return 1;');
    }
    mkdir($fixtureRoot.'/modules', 0700); mkdir($fixtureRoot.'/news', 0700);
    file_put_contents($fixtureRoot.'/modules/info.php', '<?php echo \'<section id="fixture-info"><h1>Synthetic information</h1></section>\';');
    file_put_contents($fixtureRoot.'/news/news_1.cache', '<p>Owned article fixture.</p><img src="/fixtures/news-one.png">');
    $socket = stream_socket_server('tcp://127.0.0.1:0', $errno, $error);
    if (!$socket) throw new RuntimeException('Could not reserve isolated loopback port.');
    $address = stream_socket_get_name($socket, false); fclose($socket);
    $process = proc_open([PHP_BINARY, '-d', 'display_errors=0', '-d', 'log_errors=0', '-S', $address,
        '-t', $fixtureRoot, __DIR__.'/public-site-router.php'], [0 => ['pipe', 'r'], 1 => ['file', $fixtureRoot.'/server.log', 'a'],
        2 => ['file', $fixtureRoot.'/server.log', 'a']], $pipes, dirname(__DIR__, 2),
        array_merge(getenv(), ['WEBENGINE_PUBLIC_SITE_FIXTURE_ROOT' => $fixtureRoot]));
    if (!is_resource($process)) throw new RuntimeException('Could not start isolated public server.');
    fclose($pipes[0]);
    $ready = false;
    for ($attempt = 0; $attempt < 40; ++$attempt) {
        $probe = @fsockopen('127.0.0.1', (int)explode(':', $address)[1], $errno, $error, 0.1);
        if ($probe) { fclose($probe); $ready = true; break; }
        usleep(50000);
    }
    publicHttpCheck($ready, 'Owned loopback server starts');
    $request = static function (string $path) use ($address): array {
        $curl = curl_init('http://'.$address.$path); $headers = '';
        curl_setopt_array($curl, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 5, CURLOPT_CONNECTTIMEOUT => 2,
            CURLOPT_PROXY => '', CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_HEADERFUNCTION => static function ($curl, string $line) use (&$headers): int { $headers .= $line; return strlen($line); }]);
        $body = curl_exec($curl); $status = (int)curl_getinfo($curl, CURLINFO_HTTP_CODE); curl_close($curl);
        if ($body === false) throw new RuntimeException('Isolated fixture transport failed.');
        return [$status, $body, $headers];
    };
    foreach (['en', 'es', 'pt'] as $language) {
        [$status, $html, $headers] = $request('/?language='.$language);
        if ($status !== 200) {
            $diagnosticLines = @file($fixtureRoot.'/diagnostics.jsonl', FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
            $diagnostic = $diagnosticLines ? json_decode(end($diagnosticLines), true) : [];
            $failure = $diagnostic['counters'] ?? [];
            throw new RuntimeException('Isolated public fixture failed: HTTP '.$status.' '.($failure['failure_class'] ?? 'unknown').' '.($failure['failure_file'] ?? '').':'.($failure['failure_line'] ?? 0));
        }
        publicHttpCheck($status === 200 && stripos($headers, 'Content-Type: text/html; charset=UTF-8') !== false, 'Native HTML status/type: '.$language);
        publicHttpCheck(stripos($headers, 'Cache-Control: no-store') !== false && stripos($headers, 'Set-Cookie:') === false, 'Fixture response uses no installed sessions/cache: '.$language);
        $xpath = publicHttpDom($html);
        publicHttpCheck($xpath->query('/html')->item(0)->getAttribute('lang') === $language && $xpath->query('//main[@id="content"]')->length === 1, 'Actual localized default shell renders: '.$language);
        publicHttpCheck($xpath->query('//aside[@id="ranking-ticker"]//a')->length === 6 && $xpath->query('//aside[@id="ranking-ticker"]//div[@aria-hidden="true"]//a[@tabindex="-1"]')->length === 3, 'Ticker has both accessible loop groups: '.$language);
        publicHttpCheck(strpos($html, 'Leader&lt;One&gt;') !== false && strpos($html, 'Guild&amp;One') !== false && strpos($html, 'PRIVATE-SYNTHETIC') === false && strpos($html, '987654') === false, 'Only escaped public leaders are rendered: '.$language);
        publicHttpCheck($xpath->query('//aside[@id="ranking-ticker"]//a[contains(@class,"ranking-ticker-tone-gold")]')->length === 2, 'Honor gold styling survives HTTP: '.$language);
        publicHttpCheck($xpath->query('//article[contains(@class,"gb-new-players")]')->length === 1 && strpos($html, '17 / 100') !== false, 'Prepared online count reaches welcome card: '.$language);
        publicHttpCheck($xpath->query('//a[contains(@class,"gb-news-story")]')->length === 2 && strpos($html, 'Fixture &lt;update&gt;') !== false && strpos($html, 'http://'.$address.'/fixtures/news-one.png') !== false, 'Owned news snapshot/thumbnail render: '.$language);
        $eventCard = $xpath->query('//section[@data-home-events]')->item(0);
        publicHttpCheck($eventCard !== null && $eventCard->getAttribute('data-page-size') === '1' && $eventCard->getAttribute('data-event-active-seconds') === '300'
            && $eventCard->getAttribute('data-event-zone') === 'UTC' && $eventCard->getAttribute('data-server-now') === '1791540000000', 'Calendar snapshot attributes are preserved: '.$language);
        publicHttpCheck($xpath->query('//div[@id="gb-home-events"]/article')->length === 2 && $xpath->query('//article[contains(@class,"ev-active")]')->length === 1
            && $xpath->query('//nav[contains(@class,"gb-events-pager")][@hidden]')->length === 1, 'Full schedule, active state and client paging survive HTTP: '.$language);
        publicHttpCheck(trim($xpath->query('//div[@id="gb-home-events"]/article[1]//strong')->item(0)->textContent) === 'Scheduled <invasion>'
            && trim($xpath->query('//div[@id="gb-home-events"]/article[2]//strong')->item(0)->textContent) === 'Active & event', 'Server event order and escaping are preserved: '.$language);
        publicHttpCheck($xpath->query('//nav[@id="muex-navbar"]//a[@aria-current="page"]')->length === 1
            && $xpath->query('//link[@rel="canonical"]')->item(0)->getAttribute('href') === 'http://'.$address.'/', 'Navigation and SEO keep configured home URL: '.$language);
    }
    [$status, $html] = $request('/?mode=empty'); $xpath = publicHttpDom($html);
    publicHttpCheck($status === 200 && $xpath->query('//aside[@id="ranking-ticker"]')->length === 0, 'Disabled rankings omit the entire ticker through actual controller');
    publicHttpCheck($xpath->query('//section[@data-home-events]')->length === 1 && $xpath->query('//div[@id="gb-home-events"]/article')->length === 0, 'Disabled calendar retains its existing empty card');
    [$status, $html] = $request('/info/'); $xpath = publicHttpDom($html);
    publicHttpCheck($status === 200 && $xpath->query('//section[@id="fixture-info"]')->length === 1 && $xpath->query('//section[@data-home-events]')->length === 0, 'Actual Handler dispatches owned nonhomepage module without home events');
    publicHttpCheck($xpath->query('//div[contains(@class,"no-sidebar")]')->length === 1 && $xpath->query('//aside[@id="ranking-ticker"]')->length === 1, 'Nonhomepage keeps full-width layout and prepared ticker');
    publicHttpCheck($xpath->query('//link[@rel="canonical"]')->item(0)->getAttribute('href') === 'http://'.$address.'/info/', 'Nonhomepage metadata preserves its route');
    foreach (['/includes/config/webengine.json', '/news/news_1.cache', '/templates/default/index.php', '/?mode=unknown'] as $path) {
        [$status, $body] = $request($path);
        publicHttpCheck($status === 404 && $body === 'Fixture route unavailable.', 'Router rejects unapproved paths/inputs without static-file fallback');
    }
    // Shutdown diagnostics contain only this fixture's counters; installed logs are never read.
    $lines = file($fixtureRoot.'/diagnostics.jsonl', FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    publicHttpCheck(is_array($lines) && count($lines) === 5, 'Exactly the five approved pages reach the fixture scheduler');
    foreach ($lines as $line) {
        $record = json_decode($line, true, 512, JSON_THROW_ON_ERROR); $counter = $record['counters'];
        $home = $record['path'] === '/'; $active = $record['mode'] === 'active';
        publicHttpCheck(!$counter['failure'] && $counter['database'] === 0 && $counter['online'] === 1 && $counter['ranking_config'] === 1, 'Actual page performs only injected public reads');
        publicHttpCheck($counter['services'] === ($home ? ['public.shell','public.ticker','public.home-events'] : ['public.shell','public.ticker']), 'Controller resolves only required public services');
        publicHttpCheck($counter['rankings'] === ($active ? 1 : 0) && $counter['honor'] === ($active ? 1 : 0), 'Disabled source factories remain lazy over HTTP');
        publicHttpCheck($counter['calendar'] === ($home ? 1 : 0) && $counter['calendar_config'] === ($home ? 1 : 0) && $counter['clock'] === ($home ? 1 : 0)
            && $counter['upcoming'] === ($home && $active ? 1 : 0), 'Calendar/clock reads remain a single homepage snapshot');
        publicHttpCheck($counter['cache_reads'] === ($home ? 2 : 1) && $counter['scheduler_refresh'] === $counter['cache_reads'] && $counter['scheduler_due'] === 1,
            'News/scheduler interactions stay entirely in memory with no producers');
        publicHttpCheck($counter['module_configs'] === ($home ? [] : ['info']), 'Only the owned nonhomepage module config is requested');
    }
    echo "PASS: $checks isolated public HTTP contracts. Actual Handler/default views; owned fixtures and mocked scheduler only.\n";
} finally {
    if (is_resource($process)) { proc_terminate($process); proc_close($process); }
    $fixtureRealRoot = str_replace('\\', '/', (string)realpath($fixtureRoot));
    if (!preg_match('~^'.preg_quote($temporaryParent, '~').'/webengine-public-http-[a-f0-9]{16}$~D', $fixtureRealRoot)) throw new RuntimeException('Unsafe public fixture cleanup path.');
    foreach (['en','es','pt'] as $language) {
        $file = $fixtureRealRoot.'/languages/'.$language.'/language.php';
        if (is_file($file)) unlink($file);
        if (is_dir(dirname($file))) rmdir(dirname($file));
    }
    foreach (['modules/info.php','news/news_1.cache','diagnostics.jsonl','server.log'] as $relative) {
        if (is_file($fixtureRealRoot.'/'.$relative)) unlink($fixtureRealRoot.'/'.$relative);
    }
    foreach (['languages','modules','news'] as $directory) if (is_dir($fixtureRealRoot.'/'.$directory)) rmdir($fixtureRealRoot.'/'.$directory);
    rmdir($fixtureRealRoot);
}
