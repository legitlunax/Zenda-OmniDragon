<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
/**
 * The Material palette engine: one perceptual ramp, invariant rarities and the
 * published Material scheme roles. Reads the generated stylesheet and the
 * Material Color Utilities engine; no database, HTTP or installed bootstrap.
 */
$root = dirname(__DIR__, 2);
$base = $root.'/templates/default/css';
$checks = 0;
$check = static function (bool $ok, string $message) use (&$checks): void { if (!$ok) throw new RuntimeException($message); ++$checks; };

$palettes = json_decode(file_get_contents($base.'/palettes.json'), true, 512, JSON_THROW_ON_ERROR);
$css = file_get_contents($base.'/palettes.css');
$inspector = $root.'/dev/tools/material-inspect.mjs';
if (!is_file($inspector)) throw new RuntimeException('The palette inspector is missing.');

// The engine reports the perceptual tone of every token in every scheme.
$descriptors = array(1 => array('pipe', 'w'), 2 => array('pipe', 'w'));
$process = proc_open(array('node', $inspector, $base.'/palettes.css'), $descriptors, $pipes, $root, null, array('bypass_shell' => true));
if (!is_resource($process)) throw new RuntimeException('Node.js is required to inspect the Material palettes.');
$output = stream_get_contents($pipes[1]);
$errors = stream_get_contents($pipes[2]);
fclose($pipes[1]);
fclose($pipes[2]);
$status = proc_close($process);
$check($status === 0, 'The palette inspector failed: '.trim($errors));
$schemes = json_decode($output, true, 512, JSON_THROW_ON_ERROR);
$check(is_array($schemes) && count($schemes) === count($palettes), 'Every scheme was inspected.');

// Every scheme but the original carries the whole token set.
$tokenCount = 0;
foreach ($schemes as $scheme) $tokenCount = max($tokenCount, count($scheme['colors']));
$check($tokenCount > 500, 'The schemes carry the colour tokens of the template.');
foreach ($palettes as $palette) {
    $id = $palette['id'];
    $expected = $palette['mode'] === 'original' ? 0 : $tokenCount;
    $check(count($schemes[$id]['colors']) === $expected, 'The scheme carries the whole token set: '.$id);
}

// One perceptual ramp: a token keeps its tone in every scheme.
$tones = array();
foreach ($schemes as $scheme) foreach ($scheme['colors'] as $key => $color) $tones[$key][] = (float)$color['tone'];
$spread = 0.0;
$inspected = 0;
foreach ($tones as $values) {
    if (count($values) < 2) continue;
    ++$inspected;
    $spread = max($spread, max($values) - min($values));
}
$check($inspected > 500, 'The perceptual tones of the tokens were inspected.');
$check($spread <= 3.0, 'Every colour token keeps its perceptual tone in every scheme. Spread: '.round($spread, 3));

// The warm item rarity colours are never themed.
$hsl = static function (array $rgb): array {
    list($r, $g, $b) = array_map(static function ($value) { return $value / 255; }, $rgb);
    $max = max($r, $g, $b); $min = min($r, $g, $b); $delta = $max - $min; $l = ($max + $min) / 2;
    if ($delta == 0) return array(0, 0, $l);
    $s = $delta / (1 - abs(2 * $l - 1));
    if ($max == $r) $h = fmod(($g - $b) / $delta, 6);
    elseif ($max == $g) $h = ($b - $r) / $delta + 2;
    else $h = ($r - $g) / $delta + 4;
    return array(fmod($h * 60 + 360, 360), $s, $l);
};
$rarities = array();
foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($base, FilesystemIterator::SKIP_DOTS)) as $file) {
    if (!$file->isFile() || $file->getExtension() !== 'css') continue;
    $name = basename($file->getPathname());
    if ($name === 'palettes.css' || strpos($file->getPathname(), '/palettes/') !== false) continue;
    $source = file_get_contents($file->getPathname());
    if (!preg_match_all('/(?<![a-zA-Z0-9_-])#([a-f0-9]{6})(?![a-zA-Z0-9_-])/i', $source, $matches)) continue;
    foreach ($matches[1] as $hex) {
        $rgb = array(hexdec(substr($hex, 0, 2)), hexdec(substr($hex, 2, 2)), hexdec(substr($hex, 4, 2)));
        list($h, $s) = $hsl($rgb);
        if ($s > 0.18 && ($h < 185 || $h > 285)) $rarities[strtolower($hex)] = true;
    }
}
$check(count($rarities) > 0, 'The template states warm item rarity colours.');
$themed = 0;
foreach ($schemes as $scheme) foreach ($scheme['colors'] as $key => $color) {
    if (isset($rarities[substr($key, 0, 6)])) ++$themed;
}
$check($themed === 0, 'No item rarity colour is themed.');

// The Material scheme roles are published for every scheme.
foreach ($palettes as $palette) {
    $roles = $schemes[$palette['id']]['roles'];
    $check(isset($roles['primary'], $roles['on-primary'], $roles['surface'], $roles['error']), 'The scheme publishes the Material roles: '.$palette['id']);
    $check(abs($roles['primary']['tone'] - 40) <= 1.5, 'The primary role keeps the Material tone: '.$palette['id']);
    $check(abs($roles['on-primary']['tone'] - 100) <= 1.5, 'The on-primary role keeps the Material tone: '.$palette['id']);
}

// The generated stylesheet is the one the frames tool and the site read.
require_once $root.'/dev/tools/template-frame-palettes.php';
foreach ($palettes as $palette) {
    $check(strpos($css, templateFrameTokens($palette, $base)) !== false, 'The scheme carries its generated frame tokens: '.$palette['id']);
    $check(strpos($css, templateMaterialRoles($palette, $base)) !== false, 'The scheme carries its generated Material roles: '.$palette['id']);
    $split = $base.'/palettes/'.$palette['id'].'.css';
    $check(is_file($split) && strpos((string)file_get_contents($split), templateMaterialRoles($palette, $base)) !== false, 'The split scheme carries the Material roles: '.$palette['id']);
}

echo 'PASS: '.$checks.' Material palette checks. Generated stylesheets and the engine only; no database, HTTP or installed bootstrap.'.PHP_EOL;
