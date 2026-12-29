<?php
declare(strict_types=1);

/**
 * Renders the platform's own pages offline into an owned temporary directory.
 *
 * The pages are administration modules, so rendering them needs the access
 * constant, the owner gate and the escaping helpers. All of them are stubbed
 * here: the fixture renders the pages as they are shipped, with no installed
 * bootstrap, no database and no HTTP.
 *
 * The renderer writes the markup, the stylesheets and the scripts of each page
 * into the directory the browser server owns.
 *
 * Usage: php dev/tests/e2e/render-fixtures.php <target-directory> [base-url]
 */
$root = dirname(__DIR__, 3);
$fixtureDirectory = $argv[1] ?? '';
if ($fixtureDirectory === '' || !is_dir($fixtureDirectory)) {
    fwrite(STDERR, "The fixture renderer needs an existing target directory.\n");
    exit(1);
}
if (!is_dir($fixtureDirectory . '/assets')) {
    mkdir($fixtureDirectory . '/assets', 0700, true);
}

// The pages address their own API through the base URL, so the fixture is
// rendered with the URL the browser server actually answers on.
$baseUrl = rtrim($argv[2] ?? 'http://127.0.0.1/', '/') . '/';

define('access', 'admincp');
define('__BASE_URL__', $baseUrl);

// The administration helpers come from the platform itself, so the fixture
// renders the page the way the administration renders it.
require_once $root . '/admincp/inc/actions.php';

if (!function_exists('admincp_allowed')) {
    function admincp_allowed(string $module): bool { return true; }
}
if (!function_exists('admincfg_e')) {
    function admincfg_e($value): string { return admincp_e($value); }
}
if (!function_exists('message')) {
    function message(string $type, string $text): void { $GLOBALS['fixtureMessages'][] = ['type' => $type, 'text' => $text]; }
}
if (!function_exists('config')) {
    function config(string $key, bool $return = true) {
        if ($key === 'admins') return ['Owner' => 100, 'Moderator' => 1];
        return null;
    }
}
if (!function_exists('csrf_field')) {
    function csrf_field(): string { return '<input type="hidden" name="csrf_token" value="' . str_repeat('a', 64) . '">'; }
}
if (!function_exists('csrf_token')) {
    function csrf_token(): string { return str_repeat('a', 64); }
}
if (!function_exists('csrf_validate')) {
    function csrf_validate(): bool { return true; }
}

require $root . '/includes/backend/autoload.php';

$document = static function (string $title, string $markup, array $styles, array $scripts): string {
    $head = '';
    foreach ($styles as $style) $head .= '<link rel="stylesheet" href="/assets/' . $style . '">';
    $tail = '';
    foreach ($scripts as $script) $tail .= '<script src="/assets/' . $script . '"></script>';
    return '<!DOCTYPE html><html lang="en"><head><meta charset="utf-8">'
        . '<meta name="viewport" content="width=device-width, initial-scale=1">'
        . '<title>' . htmlspecialchars($title, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '</title>'
        . $head . '</head><body>' . $markup . $tail . '</body></html>';
};

// --- The quality audit page -------------------------------------------------
ob_start();
require $root . '/admincp/modules/architecture_audit.php';
$auditMarkup = (string)ob_get_clean();
if (trim($auditMarkup) === '') {
    fwrite(STDERR, "The audit page rendered nothing.\n");
    exit(1);
}
file_put_contents($fixtureDirectory . '/assets/audit.css', (string)file_get_contents($root . '/admincp/css/components/admin-architecture-audit.css'));
file_put_contents($fixtureDirectory . '/assets/architecture-audit.js', (string)file_get_contents($root . '/admincp/js/architecture-audit.js'));
file_put_contents($fixtureDirectory . '/audit.html', $document(
    'OmniDragon Architecture & Code Quality Audit',
    $auditMarkup,
    ['audit.css'],
    ['architecture-audit.js']
));

// --- The OmniDragon Editor -------------------------------------------------
$_SESSION = ['username' => 'Owner', 'csrf_token' => str_repeat('a', 64), 'language_display' => 'en'];
$_GET = ['view' => 'accounts'];
$_SERVER['REQUEST_METHOD'] = 'GET';
ob_start();
require $root . '/admincp/inc/player-entry.php';
admin_players_entry(null);
$editorMarkup = (string)ob_get_clean();
if (trim($editorMarkup) === '') {
    fwrite(STDERR, "The OmniDragon Editor rendered nothing.\n");
    exit(1);
}
file_put_contents($fixtureDirectory . '/assets/editor.css', (string)file_get_contents($root . '/admincp/css/components/admin-omnidragon-editor.css'));
file_put_contents($fixtureDirectory . '/assets/omnidragon-editor.js', (string)file_get_contents($root . '/admincp/js/omnidragon-editor.js'));
file_put_contents($fixtureDirectory . '/editor.html', $document(
    'OmniDragon Editor',
    $editorMarkup,
    ['editor.css'],
    ['omnidragon-editor.js']
));

file_put_contents($fixtureDirectory . '/index.html', $document(
    'OmniDragon Architecture & Code Quality Audit',
    $auditMarkup,
    ['audit.css'],
    ['architecture-audit.js']
));
file_put_contents($fixtureDirectory . '/health', 'ok');

fwrite(STDOUT, "Rendered the platform fixtures into " . $fixtureDirectory . "\n");
