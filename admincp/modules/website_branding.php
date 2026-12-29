<?php
/** Included by Website Settings; direct route access still requires the same policy. */
if (!defined('access') || access !== 'admincp' || !function_exists('admincp_allowed')
    || !admincp_allowed('website_settings', $_SERVER['REQUEST_METHOD'] ?? 'GET')) { http_response_code(403); return; }
require_once dirname(__DIR__, 2).'/includes/backend/src/PublicSite/BrandAssets.php';
require_once dirname(__DIR__, 2).'/includes/backend/src/PublicSite/Branding.php';
require_once dirname(__DIR__, 2).'/includes/classes/class.sitebranding.php';
$brandCopy=\WebEngine\Backend\PublicSite\Copy::get('branding', $_SESSION['language_display'] ?? 'en');
$brandText=static function(string $key) use ($brandCopy): string { return admincfg_escape($brandCopy[$key] ?? $key); };
$brandService=new \WebEngine\Backend\PublicSite\Branding(backend()->config(), new \WebEngine\Backend\PublicSite\BrandAssets(dirname(__DIR__, 2).'/assets/brand'));
$brandStored=backend()->config()->legacy();
$brandPreview=null;
$brandRevision=\WebEngine\Backend\Config\Repository::revisionOf(backend()->config()->json('webengine'));
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' && isset($_POST['branding_action'])) {
    try {
        if (!csrf_validate()) throw new DomainException('Invalid CSRF token. Refresh and try again.');
        $brandAction=$_POST['branding_action'];
        if (!is_string($brandAction) || !in_array($brandAction, ['preview','save','reset'], true)) throw new DomainException('Choose a supported branding action.');
        if ($brandAction === 'reset' && ($_POST['confirm_brand_reset'] ?? '') !== '1') throw new DomainException('Confirm the managed-branding reset.');
        $brandExpected=$_POST['branding_revision'] ?? null;
        if (!is_string($brandExpected)) throw new DomainException('Reload before saving.');
        \WebEngine\Backend\Config\Repository::assertRevision(backend()->config()->json('webengine'), $brandExpected);
        $brandPrepared=$brandAction === 'reset'
            ? ['patch'=>['brand_accent'=>'', 'brand_assets'=>[]], 'images'=>[]]
            : $brandService->prepare($_POST, $_FILES);
        if ($brandAction === 'preview') {
            $brandPreview=$brandPrepared;
            message('info', $brandText('preview_notice'));
        } else {
            $brandService->save($brandPrepared, $brandExpected);
            $brandStored=backend()->config()->legacy();
            $brandRevision=backend()->config()->revision();
            message('success', $brandText('saved'));
            try { backend()->logger()->audit('branding.published', (string)($_SESSION['username'] ?? ''), 'webengine', ['reset'=>$brandAction === 'reset']); }
            catch (Throwable $auditError) { message('warning', $brandText('audit_warning')); }
        }
    } catch (DomainException $brandError) { message('error', admincfg_escape($brandError->getMessage())); }
    catch (Throwable $brandError) { message('error', $brandText('failed')); }
}
$brandAccent=$brandPreview['patch']['brand_accent'] ?? ($brandStored['brand_accent'] ?? '');
if (!is_string($brandAccent) || !preg_match('/\A(?:#[a-f0-9]{6})?\z/Di', $brandAccent)) $brandAccent='';
echo '<section class="website-settings-panel website-branding-panel" id="website-branding" aria-labelledby="website-branding-title"><header class="website-settings-panel-heading"><span class="website-settings-section-icon"><i class="fas fa-palette" aria-hidden="true"></i></span><div><h2 id="website-branding-title">'.$brandText('title').'</h2><p>'.$brandText('help').'</p></div></header>';
echo '<form class="website-branding-form" method="post" action="?module=website_settings#website-branding" enctype="multipart/form-data">'.csrf_field().'<input type="hidden" name="branding_revision" value="'.admincfg_escape($brandRevision).'"><div class="admin-config-grid website-settings-fields">';
echo '<div class="admin-config-field"><label for="brand-accent">'.$brandText('accent').'</label><input class="form-control" id="brand-accent" name="brand_accent" value="'.admincfg_escape($brandAccent).'" pattern="#[a-fA-F0-9]{6}" maxlength="7" placeholder="#168cff" aria-describedby="brand-accent-help"><p class="setting-description" id="brand-accent-help">'.$brandText('accent_help').'</p></div>';
foreach (['logo','favicon','background'] as $brandPurpose) {
    $brandImage=$brandPreview['images'][$brandPurpose] ?? null;
    $brandUrl=is_array($brandImage) ? 'data:image/png;base64,'.base64_encode($brandImage['bytes']) : SiteBranding::asset($brandPurpose);
    if ($brandPreview !== null && !isset($brandPreview['patch']['brand_assets'][$brandPurpose]) && $brandImage === null) $brandUrl='';
    echo '<fieldset class="website-branding-asset"><legend>'.$brandText($brandPurpose).'</legend>';
    if ($brandUrl !== '') echo '<div class="website-branding-image"><img src="'.admincfg_escape($brandUrl).'" alt="'.$brandText($brandPurpose).'"></div>';
    echo '<div class="admin-config-field"><label for="brand-'.$brandPurpose.'">'.$brandText('upload').'</label><input class="form-control" id="brand-'.$brandPurpose.'" type="file" name="'.$brandPurpose.'" accept="'.($brandPurpose === 'favicon' ? 'image/png' : 'image/png,image/jpeg,image/webp').'" aria-describedby="brand-upload-help"></div>';
    $brandRemoved=$brandPreview !== null && !isset($brandPreview['patch']['brand_assets'][$brandPurpose]);
    echo '<label class="website-branding-check"><input type="checkbox" name="remove_'.$brandPurpose.'" value="1"'.($brandRemoved?' checked':'').'><span>'.$brandText('remove').'</span></label></fieldset>';
}
echo '</div><div class="website-branding-footer"><p class="setting-description" id="brand-upload-help">'.$brandText('limits').'</p>';
if ($brandPreview !== null) {
    $brandPreviewColor=$brandAccent === '' ? '#168cff' : $brandAccent;
    echo '<div class="website-branding-preview" role="region" aria-label="'.$brandText('preview').'"><span style="display:inline-block;padding:12px;background:'.$brandPreviewColor.';color:'.\WebEngine\Backend\PublicSite\Branding::contrast($brandPreviewColor).'">'.SiteBranding::html().'</span><p>'.$brandText('preview_notice').'</p></div>';
}
echo '<div class="website-branding-actions"><button class="btn btn-secondary" name="branding_action" value="preview">'.$brandText('preview').'</button> <button class="btn btn-primary" name="branding_action" value="save">'.$brandText('save').'</button> <a class="btn btn-secondary" href="?module=website_settings#website-branding">'.$brandText('cancel').'</a></div></div></form>';
echo '<details class="website-branding-reset"><summary>'.$brandText('reset').'</summary><p>'.$brandText('reset_help').'</p><form method="post" action="?module=website_settings#website-branding">'.csrf_field().'<input type="hidden" name="branding_revision" value="'.admincfg_escape($brandRevision).'"><label class="website-branding-check"><input type="checkbox" name="confirm_brand_reset" value="1" required><span>'.$brandText('confirm_reset').'</span></label> <button class="btn btn-warning" name="branding_action" value="reset">'.$brandText('reset').'</button></form></details></section>';