<?php
/** Semantic frame tokens and Material roles from the generated palette tokens. No CSS source recoloring. */
declare(strict_types=1);

/**
 * The generated palette tokens of every scheme.
 *
 * The colours are computed by the Material Color Utilities engine
 * (dev/tools/material-palette.mjs) and published as palette-tokens.json, so
 * the generator, the frames tool and the tests all read one source.
 */
function templatePaletteTokens(string $root): array
{
    static $tokens = [];
    $path = rtrim($root, '/\\').'/palette-tokens.json';
    if (isset($tokens[$path])) return $tokens[$path];
    if (!is_file($path)) throw new RuntimeException('The generated palette tokens are missing. Run dev/tools/template-palettes.php first.');
    $decoded = json_decode((string)file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);
    if (!is_array($decoded) || !is_array($decoded['palettes'] ?? null)) throw new RuntimeException('The generated palette tokens are invalid.');
    return $tokens[$path] = $decoded['palettes'];
}

/** The semantic frame tokens of one scheme. */
function templateFrameTokens(array $palette, string $root): string
{
    $frames = templatePaletteTokens($root)[$palette['id']]['frames'] ?? null;
    if (!is_array($frames)) throw new RuntimeException('Missing generated frame tokens: '.$palette['id']);
    $css = '';
    foreach ($frames as $key => $value) $css .= '--theme-frame-'.$key.':'.$value.";\n";
    return $css;
}

/** The Material scheme roles of one scheme, published for the site's own bindings. */
function templateMaterialRoles(array $palette, string $root): string
{
    $roles = templatePaletteTokens($root)[$palette['id']]['roles'] ?? null;
    if (!is_array($roles)) throw new RuntimeException('Missing generated Material roles: '.$palette['id']);
    $css = '';
    foreach ($roles as $role => $value) $css .= '--md-sys-color-'.strtolower(preg_replace('/([a-z0-9])([A-Z])/', '$1-$2', $role)).':'.$value.";\n";
    return $css;
}

/** Rewrite the semantic frame palettes inside the generated stylesheet. */
function templateWriteFramePalettes(string $root): void
{
    $palettes = json_decode(file_get_contents($root.'/palettes.json'), true, 512, JSON_THROW_ON_ERROR);
    $css = file_get_contents($root.'/palettes.css');
    foreach ($palettes as $palette) {
        $id = $palette['id'];
        $pattern = '/(:root\[data-theme-color="'.preg_quote($id, '/').'"\] \{)(.*?)(^\})/ms';
        $css = preg_replace_callback($pattern, static function (array $m) use ($palette, $root): string {
            $body = preg_replace('/^--theme-frame-[a-z-]+:[^;]+;\s*\n?/m', '', $m[2]);
            return $m[1].$body.templateFrameTokens($palette, $root).$m[3];
        }, $css, 1, $count);
        if ($count !== 1) throw new RuntimeException('Missing palette block: '.$id);
    }
    file_put_contents($root.'/palettes.css', $css);
}

/**
 * The Material Color Utilities palette engine.
 *
 * The engine owns every colour decision of the schemes: the seeds are read in
 * Material's HCT space, every token keeps its perceptual tone, and the scheme
 * roles are the ones Material publishes for that seed.
 *
 * @param array<int,array<string,mixed>> $palettes The palette catalogue.
 * @param array<string,array<int,mixed>> $tokens The colour tokens of the template.
 * @return array{palettes:array<string,array<string,mixed>>}
 */
function templateMaterialPalette(string $root, array $palettes, array $tokens): array
{
    $engine = __DIR__.'/material-palette.mjs';
    if (!is_file($engine)) throw new RuntimeException('The Material palette engine is missing.');
    $payload = ['palettes' => array(), 'tokens' => array()];
    foreach ($palettes as $palette) {
        $payload['palettes'][] = ['id' => $palette['id'], 'hue' => (float)$palette['hue'], 'mode' => $palette['mode']];
    }
    foreach ($tokens as $key => $color) {
        $payload['tokens'][$key] = ['literal' => $color[4], 'rgb' => array_values($color[5] ?? array(0, 0, 0)), 'hsl' => array($color[0], $color[1], $color[2]), 'alpha' => $color[3]];
    }
    $input = tempnam(sys_get_temp_dir(), 'material-palette-');
    if ($input === false) throw new RuntimeException('Cannot stage the Material palette payload.');
    file_put_contents($input, json_encode($payload, JSON_THROW_ON_ERROR));
    $descriptors = array(1 => array('pipe', 'w'), 2 => array('pipe', 'w'));
    $process = proc_open(array('node', $engine, $input), $descriptors, $pipes, $root, null, array('bypass_shell' => true));
    if (!is_resource($process)) {
        @unlink($input);
        throw new RuntimeException('Node.js is required to rebuild the Material palettes. Install it and run npm install in the workspace root.');
    }
    $output = stream_get_contents($pipes[1]);
    $errors = stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    $status = proc_close($process);
    @unlink($input);
    if ($status !== 0) throw new RuntimeException('The Material palette engine failed: '.trim($errors));
    $result = json_decode($output, true, 512, JSON_THROW_ON_ERROR);
    if (!is_array($result) || !is_array($result['palettes'] ?? null)) throw new RuntimeException('The Material palette engine returned no palettes.');
    return $result;
}
