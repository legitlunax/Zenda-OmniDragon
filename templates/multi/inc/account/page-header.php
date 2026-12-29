<?php if(!defined('access'))exit;
$pageEscape=static function($value):string{return htmlspecialchars((string)$value,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');};
$pageAccountCopy=\WebEngine\Backend\Localization\Catalog::runtime()->group('account');
?>
<section class="myaccounts-page" aria-labelledby="myaccounts-title">
    <header class="ma-command-header">
        <div class="ma-command-mark" aria-hidden="true"><i class="fa-solid fa-shield-halved"></i></div>
        <div class="ma-command-title"><span><?php echo $pageEscape($_SESSION['username']); ?></span><h1 id="myaccounts-title">My Accounts</h1></div>
        <div class="ma-command-actions">
            <a href="<?php echo $pageEscape(__BASE_URL__.'usercp/warehouse/'); ?>"><i class="fa-solid fa-boxes-stacked" aria-hidden="true"></i><?php echo $pageEscape($pageAccountCopy['warehouse']??'Warehouse'); ?></a>
            <?php if($features['characters']): ?><a href="#character-panel"><i class="fa-solid fa-user-ninja" aria-hidden="true"></i><?php echo $pageEscape($pageAccountCopy['characters']??'Characters'); ?></a><?php endif; ?>
            <a href="#account-details"><i class="fa-solid fa-id-card" aria-hidden="true"></i><?php echo $pageEscape($pageAccountCopy['identity']??'Account details'); ?></a>
            <a class="ma-command-logout" href="<?php echo $pageEscape(__BASE_URL__.'logout/'); ?>"><i class="fa-solid fa-right-from-bracket" aria-hidden="true"></i><?php echo $pageEscape($pageAccountCopy['logout']??'Logout'); ?></a>
        </div>
    </header>