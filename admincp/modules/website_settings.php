<?php
require_once dirname(__DIR__).'/inc/configuration.php';

echo '<section class="admin-website-settings"><header class="website-settings-heading"><div><span class="website-settings-eyebrow">WEBSITE EXPERIENCE</span><h1>Website Settings</h1><p>Manage your website’s appearance, public information and account rules.</p></div><span class="website-settings-heading-icon"><i class="fas fa-globe" aria-hidden="true"></i></span></header>';
try {
    $websiteSnapshot = null;
    if (function_exists('backend') && method_exists(backend(), 'omniversalSdk')) {
        try {
            $websiteSnapshot = backend()->omniversalSdk()->websiteSettings()->snapshot();
        } catch (\Throwable $e) {}
    }
    $current = array_replace(['language_auto_detect'=>true,'template_color_scheme'=>'blue'], backend()->config()->legacy());
    if ($websiteSnapshot !== null) {
        $settingsRevision = $websiteSnapshot['revision'];
        $current = array_replace($current, $websiteSnapshot);
    } else {
        $settingsRevision = \WebEngine\Backend\Config\Repository::revisionOf(backend()->config()->json('webengine'));
    }
    $websitePalettes=\WebEngine\Backend\PublicSite\Palettes::all();$paletteChoices=[];
    foreach($websitePalettes as $palette)$paletteChoices[$palette['id']]=$palette['labels']['en'];
    $current['template_color_scheme']=\WebEngine\Backend\PublicSite\Palettes::selected($current['template_color_scheme'],$websitePalettes);
    $templates=admincfg_installed(__PATH_TEMPLATES__,'index.php');
    $languageLabels=[];foreach(\WebEngine\Backend\Localization\Catalog::locales() as $code=>$details)$languageLabels[$code]=$details[0].' · '.$details[1];
    $languages=admincfg_installed(__PATH_LANGUAGES__,'language.php',$languageLabels);
    $schema=[
        'system_active'=>['type'=>'bool','label'=>'Website available','description'=>'When disabled, public visitors are redirected to the maintenance URL. Administrators can still configure the website.'],
        'website_template'=>['type'=>'choice','label'=>'Installed template','choices'=>$templates,'allow_saved'=>false,'description'=>'Templates discovered from folders containing index.php.'],
        'language_default'=>['type'=>'choice','label'=>'Configured language','choices'=>$languages,'allow_saved'=>false,'description'=>'Used when automatic language detection or the visitor selector is disabled. Automatic detection falls back to English.'],
        'language_auto_detect'=>['type'=>'bool','label'=>'Detect visitor language by country','description'=>'Preselect the country language for new visitors. Manual selections are remembered and take priority. Unavailable languages and failed lookups use English.'],
        'language_switch_active'=>['type'=>'bool','label'=>'Visitor language selector','description'=>'Allow players to select another installed website language.'],
        'maintenance_page'=>['type'=>'url','label'=>'Maintenance URL','required'=>true,'description'=>'Complete HTTP or HTTPS address shown while the website is unavailable.'],
        'server_name'=>['label'=>'Server name','max'=>100,'description'=>'Public name of your MU Online server.'],
        'website_logo_url'=>['type'=>'url','label'=>'Website logo URL','required'=>false,'description'=>'Optional complete image URL, for example https://example.com/assets/logo.png. Leave blank to display the configured server name.'],
        'website_title'=>['label'=>'Browser page title','max'=>200,'description'=>'Title shown in browser tabs and search results.'],
        'website_meta_description'=>['type'=>'textarea','label'=>'Search description','max'=>1000,'required'=>false,'description'=>'Describe the server for search engines. Plain text only.'],
        'website_meta_keywords'=>['label'=>'Legacy search keywords','max'=>1000,'required'=>false,'description'=>'Kept for compatibility; modern search engines do not use this field to rank pages.'],
        'website_public_url'=>['type'=>'url','label'=>'Public website URL','required'=>false,'description'=>'Preferred full website address, including any installation subfolder. Used for canonical links, sharing and sitemap URLs.'],
        'website_social_image'=>['type'=>'url','label'=>'Sharing preview image','required'=>false,'description'=>'Optional public HTTPS image for Discord, Facebook and other link previews.'],
        'website_forum_link'=>['type'=>'url','label'=>'Forum or community URL','required'=>false,'description'=>'Optional complete HTTP or HTTPS address for your community.'],
        'social_link_facebook'=>['type'=>'url','label'=>'Facebook page','required'=>false,'description'=>'Optional public Facebook page URL. Leave blank to hide it.'],
        'social_link_instagram'=>['type'=>'url','label'=>'Instagram profile','required'=>false,'description'=>'Optional public Instagram profile URL. Leave blank to hide it.'],
        'social_link_discord'=>['type'=>'url','label'=>'Discord invitation','required'=>false,'description'=>'Optional Discord server invitation URL. Leave blank to hide it.'],
        'community_chat_enabled'=>['type'=>'bool','label'=>'Community chat','description'=>'Enable the optional Discord chat widget after configuring its server and channel.'],
        'community_chat_server'=>['label'=>'Discord server ID','required'=>false,'max'=>22,'description'=>'Public numeric server ID for the chat widget.'],
        'community_chat_channel'=>['label'=>'Discord channel ID','required'=>false,'max'=>22,'description'=>'Public numeric channel ID for the chat widget.'],
        'server_info_season'=>['label'=>'Season label','max'=>100,'required'=>false,'description'=>'Public season label, such as Season 6. Leave blank to hide it.'],
        'server_info_exp'=>['label'=>'Experience rate','max'=>100,'required'=>false,'description'=>'Public experience label, such as 100x.'],
        'server_info_masterexp'=>['label'=>'Master experience rate','max'=>100,'required'=>false,'description'=>'Public master experience label, such as 50x.'],
        'server_info_drop'=>['label'=>'Drop rate','max'=>100,'required'=>false,'description'=>'Public drop label, such as 30%.'],
        'maximum_online'=>['type'=>'int','label'=>'Maximum online players','min'=>1,'max'=>2100000000,'required'=>false,'description'=>'Server capacity used by the public online indicator. Leave blank to hide the capacity.'],
        'template_color_scheme'=>['type'=>'choice','label'=>'Default color scheme','choices'=>$paletteChoices,'allow_saved'=>false,'description'=>'Use the same color schemes as the website selector. Blue is the default; a visitor\'s saved choice takes priority.'],
        'ip_game_server'=>['label'=>'Game server host','max'=>253,'description'=>'Game server IP address or DNS hostname used by connection checks.'],
        'port_game_server'=>['type'=>'int','label'=>'Game server port','min'=>1,'max'=>65535,'description'=>'TCP port for your game server, usually 55901.'],
        'username_min_len'=>['type'=>'int','label'=>'Minimum username length','min'=>1,'max'=>10,'description'=>'Minimum characters accepted during account registration.'],
        'username_max_len'=>['type'=>'int','label'=>'Maximum username length','min'=>1,'max'=>10,'description'=>'MU account names are limited to 10 characters. Must be at least the minimum.'],
        'password_min_len'=>['type'=>'int','label'=>'Minimum password length','min'=>1,'max'=>32,'description'=>'Minimum characters accepted by account password forms.'],
        'password_max_len'=>['type'=>'int','label'=>'Maximum password length','min'=>1,'max'=>32,'description'=>'Must match the capacity of your game server password storage and be at least the minimum.'],
        'player_profiles'=>['type'=>'bool','label'=>'Player profiles','description'=>'Enable public character profile pages.'],
        'guild_profiles'=>['type'=>'bool','label'=>'Guild profiles','description'=>'Enable public guild profile pages.'],
        'plugins_system_enable'=>['type'=>'bool','label'=>'Installed plugins','description'=>'Enable the installed trusted plugin system.'],
        'ip_block_system_enable'=>['type'=>'bool','label'=>'Blocked IP enforcement','description'=>'Apply configured website IP bans.'],
        'cron_api'=>['type'=>'bool','label'=>'Legacy cron endpoint','description'=>'Optional compatibility endpoint. Automatic tasks refresh on visits without external calls.'],
        'cron_api_key'=>['type'=>'secret','label'=>'Cron API key','max'=>128,'description'=>'Leave blank to keep the existing key. Enter a new secret to replace it.'],
        'error_reporting'=>['type'=>'bool','label'=>'Display diagnostic errors','description'=>'Show development diagnostics on website pages. Keep disabled for normal public use.'],
        'language_debug'=>['type'=>'bool','label'=>'Translation diagnostics','description'=>'Display missing translation identifiers while editing language files.'],
    ];
    if(($_SERVER['REQUEST_METHOD']??'GET')==='POST'&&!isset($_POST['public_content_submit'])&&!isset($_POST['branding_action'])){
        try{
        if(!csrf_validate())throw new DomainException('Invalid CSRF token. Refresh and try again.');
        $values=admincfg_validate($schema,$_POST,$current);
        if($values['username_min_len']>$values['username_max_len']||$values['password_min_len']>$values['password_max_len'])throw new DomainException('Minimum account lengths cannot exceed their maximums.');
        if(!filter_var($values['ip_game_server'],FILTER_VALIDATE_IP)&&!filter_var($values['ip_game_server'],FILTER_VALIDATE_DOMAIN,FILTER_FLAG_HOSTNAME))throw new DomainException('Game server host must be an IP address or hostname.');
        if($values['cron_api']&&$values['cron_api_key']==='')throw new DomainException('An enabled cron endpoint requires an API key.');
        if(($values['website_public_url']??'')!=='')\WebEngine\Backend\PublicSite\Seo::base($values,'');
        foreach(['community_chat_server','community_chat_channel'] as $chatField)if($values[$chatField]!==''&&!preg_match('/^[0-9]{15,22}$/D',$values[$chatField]))throw new DomainException('Discord IDs must contain 15-22 digits.');
        if($values['community_chat_enabled']&&($values['community_chat_server']===''||$values['community_chat_channel']===''))throw new DomainException('Community chat needs a server and channel ID.');
        if (!is_string($_POST['settings_revision'] ?? null)) throw new DomainException('Reload this form before saving.');
        if (function_exists('backend') && method_exists(backend(), 'omniversalSdk')) {
            $payload = $values;
            $payload['revision'] = $_POST['settings_revision'];
            // The command gateway answers through the API router, and the router
            // only knows the module routes once the API is booted. The API also
            // protects a mutating command with the CSRF token of the session the
            // form was signed with.
            backend()->bootApi();
            $response = backend()->omniversalSdk()->commands()->dispatch(new \WebEngine\Backend\Http\Request('PUT', '/admin/website-settings', $payload, admincfg_csrf_headers(), [], admincfg_client_ip()));
            $result = $response->payload['data'] ?? [];
            $current = array_replace($current, $result);
            $settingsRevision = $result['revision'];
        } else {
            backend()->config()->patchLegacy($values,$_POST['settings_revision']);
            $current=array_replace($current,$values);
            $settingsRevision=\WebEngine\Backend\Config\Repository::revisionOf(backend()->config()->json('webengine'));
        }
        message('success','Website settings saved.');
        }catch(Throwable $error){message('error',admincfg_escape($error->getMessage()));}
    }
    $sections=[
        'availability'=>['Availability','Control public access and the maintenance destination.','fas fa-power-off',['system_active','maintenance_page']],
        'appearance'=>['Appearance & language','Choose the template, default color scheme and visitor language options.','fas fa-paint-brush',['website_template','template_color_scheme','language_default','language_auto_detect','language_switch_active']],
        'identity'=>['Site identity & sharing','Set the name, search information and preview shown when your website is shared.','far fa-newspaper',['server_name','website_logo_url','website_title','website_public_url','website_meta_description','website_meta_keywords','website_social_image']],
        'community'=>['Community & profiles','Connect your social pages and choose which public profiles are available.','fas fa-users',['website_forum_link','social_link_facebook','social_link_instagram','social_link_discord','community_chat_enabled','community_chat_server','community_chat_channel','player_profiles','guild_profiles']],
        'server'=>['Server information','Configure connection details and the rates displayed to players.','fas fa-server',['ip_game_server','port_game_server','server_info_season','server_info_exp','server_info_masterexp','server_info_drop','maximum_online']],
        'accounts'=>['Account rules','Set username and password length limits for player accounts.','fas fa-shield-alt',['username_min_len','username_max_len','password_min_len','password_max_len']],
        'advanced'=>['Advanced options','Manage plugin support, IP enforcement, scheduled tasks and diagnostics.','fas fa-sliders-h',['plugins_system_enable','ip_block_system_enable','cron_api','cron_api_key','error_reporting','language_debug']],
    ];
    echo '<div class="website-settings-summary"><div><span>Public access</span><strong class="website-access-state'.(!empty($current['system_active'])?' is-available':'').'">'.(!empty($current['system_active'])?'Available':'Maintenance').'</strong></div><div><span>Template</span><strong>'.admincfg_escape($templates[$current['website_template']??'']??$current['website_template']??'—').'</strong></div><div><span>Default language</span><strong>'.admincfg_escape($languages[$current['language_default']??'']??$current['language_default']??'—').'</strong></div><p><i class="far fa-check-circle" aria-hidden="true"></i><span>One place for your website settings.<small>Save your changes to apply them to all visitors.</small></span></p></div>';
    echo '<p class="website-server-mode-link"><i class="fas fa-database" aria-hidden="true"></i> Game server compatibility and table mappings are managed in <a href="'.admincfg_escape(__BASE_URL__.'admincp/?module=backend#server-mode').'">Backend &rsaquo; Server Mode</a>.</p>';
    echo '<div class="website-settings-layout"><aside class="website-settings-sidebar"><nav aria-label="Website settings sections"><span class="website-settings-nav-title">SETTINGS SECTIONS</span>';
    foreach($sections as $id=>$section)echo '<a href="#website-section-'.admincfg_escape($id).'"><i class="'.admincfg_escape($section[2]).'" aria-hidden="true"></i><span>'.admincfg_escape($section[0]).'</span><small>'.count($section[3]).'</small></a>';
    echo '<a href="#website-branding"><i class="fas fa-palette" aria-hidden="true"></i><span>Brand assets &amp; accent</span></a><a href="?module=modules_manager&amp;config=publiccontent"><i class="fas fa-list" aria-hidden="true"></i><span>Public content module</span></a></nav><div class="website-settings-tip"><i class="far fa-lightbulb" aria-hidden="true"></i><p>Template and language choices come from your installed files. Players can still choose their own color palette.</p></div></aside><div class="website-settings-content"><form class="website-settings-form" method="post" action="?module=website_settings">'.csrf_field();
    echo '<input type="hidden" name="settings_revision" value="'.admincfg_escape($settingsRevision).'">';
    foreach($sections as $id=>$section){
        $sectionSchema=[];foreach($section[3] as $field)$sectionSchema[$field]=$schema[$field];
        echo '<section class="website-settings-panel" id="website-section-'.admincfg_escape($id).'" aria-labelledby="website-title-'.admincfg_escape($id).'"><header class="website-settings-panel-heading"><span class="website-settings-section-icon"><i class="'.admincfg_escape($section[2]).'" aria-hidden="true"></i></span><div><h2 id="website-title-'.admincfg_escape($id).'">'.admincfg_escape($section[0]).'</h2><p>'.admincfg_escape($section[1]).'</p></div></header><div class="admin-config-grid website-settings-fields">'.admincfg_render_fields($sectionSchema,$current).'</div></section>';
    }
    echo '<footer class="website-settings-save"><div><i class="far fa-save" aria-hidden="true"></i><span>Ready to apply your changes?<small>All sections above are saved together. Brand assets are published separately below.</small></span></div><button class="btn btn-primary" type="submit" name="settings_submit" value="1"><i class="fas fa-check" aria-hidden="true"></i> Save website settings</button></footer></form>';

    require __DIR__.'/website_branding.php';
    echo '</div></div>';
}catch(Throwable $error){message('error',admincfg_escape($error->getMessage()));}
echo '</section>';
