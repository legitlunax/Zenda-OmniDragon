<?php
if (!defined('access')) exit;

$switcherBase = defined('__BASE_URL__') ? (string)__BASE_URL__ : '';
$switcherParts = $switcherBase !== '' ? parse_url($switcherBase) : false;
$switcherOrigin = (is_array($switcherParts) && !empty($switcherParts['scheme']) && !empty($switcherParts['host']))
    ? $switcherParts['scheme'] . '://' . $switcherParts['host'] . (isset($switcherParts['port']) ? ':' . $switcherParts['port'] : '')
    : '';

$switcherServers = [
    ['id' => 's6p22', 'label' => 'S6P22', 'url' => $switcherOrigin . '/'],
    ['id' => '97d', 'label' => '97D', 'url' => $switcherOrigin . '/97d'],
];

$switcherRequestPath = (string)parse_url((string)($_SERVER['REQUEST_URI'] ?? ''), PHP_URL_PATH);
if ($switcherRequestPath === '' && is_array($switcherParts)) {
    $switcherRequestPath = (string)($switcherParts['path'] ?? '');
}
$switcherActive = preg_match('#^/97d(?:/|$)#i', $switcherRequestPath) ? '97d' : 's6p22';

$switcherLocale = strtolower((string)($_SESSION['language_display'] ?? 'en'));
$switcherTitles = ['en' => 'Servers', 'es' => 'Servidores', 'pt' => 'Servidores'];
$switcherTitle = $switcherTitles[$switcherLocale] ?? 'Servers';
$switcherEsc = static function (string $value): string {
    return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
};
?>
<div class="multi-server-bar" role="region" aria-label="<?php echo $switcherEsc($switcherTitle); ?>">
    <div class="multi-server-bar-inner">
        <span class="multi-server-bar-label">
            <i class="fa-solid fa-server" aria-hidden="true"></i>
            <span><?php echo $switcherEsc($switcherTitle); ?></span>
        </span>
        <nav class="multi-server-switcher" aria-label="Website server switcher">
            <?php foreach ($switcherServers as $switcherServer): $switcherIsActive = $switcherActive === $switcherServer['id']; ?>
            <a class="multi-server-option<?php echo $switcherIsActive ? ' is-active' : ''; ?>" href="<?php echo $switcherEsc($switcherServer['url']); ?>"<?php echo $switcherIsActive ? ' aria-current="true"' : ''; ?>>
                <span class="multi-server-dot" aria-hidden="true"></span>
                <span class="multi-server-name"><?php echo $switcherEsc($switcherServer['label']); ?></span>
            </a>
            <?php endforeach; ?>
        </nav>
    </div>
</div>
