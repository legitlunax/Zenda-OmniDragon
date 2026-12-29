<?php
if (!defined('access') || access !== 'admincp' || !isset($commerceActor)) return;
use WebEngine\Backend\Commerce\Config\GameplayProfiles;
use WebEngine\Backend\Commerce\Config\WebshopSettings;

$profileSaved = (array)($commerceData['webshop_profile_settings'] ?? []) + WebshopSettings::defaults();
$profileCurrencies = (array)($commerceData['profile_currencies'] ?? []);
$profileCaps = (array)($commerceData['profile_capabilities'] ?? []);
$profileMaxLevel = max(0, min(15, (int)($profileCaps['max_item_level'] ?? $profileCaps['max_level'] ?? 15)));
$profileOptions = (array)($profileCaps['supported_options'] ?? $profileCaps['options'] ?? ['skill','luck','excellent','additional','ancient','harmony','option380','sockets']);

echo '<section class="server-mode-panel"><h3>Config Profiles · MU Online</h3><p>Independent, curated economy starting points for private-server gameplay. These are not emulator presets, measured popularity rankings, real-money price recommendations or changes to your game server files.</p>';
echo '<p><strong>Webshop and Workshop never load together.</strong> Profiles preserve core mappings, codec verification, currencies, activation and manually created products. Existing catalog/package prices and stock are not rewritten. Webshop limits apply to the custom maker, new Global Product allowances and newly created starter packages. Existing products, packages, fixed listings and Workshop rewards remain unchanged.</p>';
echo '<p>Season names suggest a baseline. Custom files may support different options: only the deployed adapter and active Item.txt determine compatibility. Advanced options default off so crafting and hunting retain value.</p></section>';
$profileSelect = static function(string $id): void {
    echo '<label for="'.admincfg_escape($id).'">MU gameplay profile</label><select class="form-control" id="'.admincfg_escape($id).'" name="config_profile" required>';
    foreach(GameplayProfiles::ERAS as $value=>$era)echo '<option value="'.admincfg_escape($value).'">'.admincfg_escape($era['label']).'</option>';
    echo '</select>';
};
echo '<section class="server-mode-panel"><h3>Load Webshop Profile</h3><p>Catalog, packages and custom maker enabled; 24 items/page; no global discount; 10 orders/hour for classic/S1 and 20 for later profiles. Earlier eras use higher relative option price weights to protect progression. Activation, branding, vault policy and Core currency mappings remain unchanged. Choose the maker starting price and an enabled payment currency below.</p>';
echo '<p><strong>Currently saved Webshop limits:</strong> +'.admincfg_escape($profileSaved['maker_max_level']).' level, '.admincfg_escape($profileSaved['maker_max_exc']).' Excellent options, +'.admincfg_escape($profileSaved['maker_max_additional']).' additional, '.admincfg_escape($profileSaved['maker_max_sockets']).' sockets. Controls below reflect saved limits; selecting a season does not change them. Catalog creation below adds missing starter definitions and sale listings without rewriting existing entries.</p>';
$commerceStart('load_webshop_profile','profiles');
echo '<div class="admin-config-grid"><div>';
$profileSelect('webshop-config-profile');
echo '</div><div><label for="profile-level">Maximum item level</label><select class="form-control" id="profile-level" name="profile_level">';
for($level=0;$level<=$profileMaxLevel;++$level)echo '<option value="'.$level.'"'.($level===(int)$profileSaved['maker_max_level']?' selected':'').'>+'.$level.'</option>';
echo '</select></div>';
echo '<div><label for="profile-exc">Maximum Excellent options</label><select class="form-control" id="profile-exc" name="profile_exc">';
for($i=0;$i<=(in_array('excellent',$profileOptions,true)?6:0);++$i)echo '<option value="'.$i.'"'.($i===(int)$profileSaved['maker_max_exc']?' selected':'').'>'.$i.'</option>';
echo '</select></div><div><label for="profile-additional">Maximum additional option</label><select class="form-control" id="profile-additional" name="profile_additional">';
for($i=0;$i<=(in_array('additional',$profileOptions,true)?28:0);$i+=4)echo '<option value="'.$i.'"'.($i===(int)$profileSaved['maker_max_additional']?' selected':'').'>+'.$i.'</option>';
echo '</select></div><div><label for="profile-sockets">Maximum sockets</label><select class="form-control" id="profile-sockets" name="profile_sockets">';
for($i=0;$i<=(in_array('sockets',$profileOptions,true)?5:0);++$i)echo '<option value="'.$i.'"'.($i===(int)$profileSaved['maker_max_sockets']?' selected':'').'>'.$i.'</option>';
echo '</select></div></div><div class="admin-config-grid">';
echo '<div><label for="profile-base-price">Average base price</label><input class="form-control" type="number" id="profile-base-price" name="profile_base_price" min="1" max="2000000000" step="1" required value="'.admincfg_escape($profileSaved['maker_base_price']).'"><p>Custom maker starting price before option surcharges. Existing product and package prices are not changed.</p></div>';
echo '<div><label for="profile-currency">Enabled payment currency</label><select class="form-control" id="profile-currency" name="profile_currency" required>';
foreach($profileCurrencies as $code=>$label)echo '<option value="'.admincfg_escape($code).'"'.($code===$profileSaved['maker_currency_code']?' selected':'').'>'.admincfg_escape($label).'</option>';
if(!$profileCurrencies)echo '<option value="">Enable a currency in Commerce Core first</option>';
echo '</select><p>Applies to custom maker pricing and newly created profile listings. Currency mappings and the Core default remain unchanged.</p></div>';
foreach(['skill'=>'Skill','luck'=>'Luck','ancient'=>'Ancient sets','harmony'=>'Harmony','option380'=>'380 option'] as $key=>$label){
    $supported=in_array($key,$profileOptions,true);
    echo '<label><input type="checkbox" name="profile_'.admincfg_escape($key).'" value="1"'.($supported&&!empty($profileSaved['maker_allow_'.$key])?' checked':'').($supported?'':' disabled').'> '.admincfg_escape($label).($supported?'':' (unsupported)').'</label>';
}
echo '</div><p>+13/+15 or advanced options may be selected for modernized classic files only when the adapter supports them. Unsupported selections are rejected before saving.</p>';
echo '<p>Recommended ceilings: 97d +11; 99b and Seasons 1–3 +13; Seasons 4/6 +15. The limits above are explicit overrides and do not silently change when selecting an era. Conservative starting point: 2 Excellent options, +16 additional, no Ancient/Harmony/380/sockets for sale.</p>';
echo '<h4>Catalog coverage and option variants</h4><div class="admin-config-grid">';
echo '<div><label for="profile-catalog-source">Items to load</label><select class="form-control" id="profile-catalog-source" name="profile_catalog_source"><option value="starter">Curated starter items and complete packages</option><option value="equipment">All active Item.txt/XML equipment (groups 0–11)</option></select><p>Active catalog mode includes custom equipment indexes supported by your adapter, independent of season labels. Wings, pets, arrows/bolts and consumables are not automatically inferred. Skill and advanced options remain off for inferred equipment; configure verified per-item rules manually.</p></div>';
echo '<div><label for="profile-catalog-mode">Product option mode</label><select class="form-control" id="profile-catalog-mode" name="profile_catalog_mode"><option value="customizable">Customizable products within the limits above</option><option value="fixed">Separate fixed level / Excellent variants</option></select><p>Fixed variants lock level and Excellent selection. They use the first N Excellent bits, selected additional allowance, and permitted Skill/Luck. Advanced options remain off. Existing products are never converted.</p></div>';
echo '<div><label for="profile-variant-levels">Fixed variant levels</label><input class="form-control" id="profile-variant-levels" name="profile_variant_levels" maxlength="100" value="'.admincfg_escape((string)min((int)$profileSaved['maker_max_level'],$profileMaxLevel)).'" placeholder="11,13,15"><p>Comma-separated levels, each within the maximum above. Example: 11,13,15 requires maximum +15.</p></div>';
echo '<div><label for="profile-variant-exc">Fixed variant Excellent counts</label><input class="form-control" id="profile-variant-exc" name="profile_variant_exc" maxlength="100" value="'.admincfg_escape($profileSaved['maker_max_exc']).'" placeholder="0,2,4,6"><p>Comma-separated counts from 0 to the maximum above. Every level/count combination becomes a separate listing. Lists are used only in fixed mode.</p></div></div>';
echo '<label class="d-block"><input type="checkbox" name="profile_create_catalog" value="1" checked> Create missing products, packages and enabled Webshop listings in the global catalog.</label><p>Requires an active Item.txt/XML catalog. Incompatible entries and variants are skipped; incomplete packages are skipped entirely. Maximum 2,000 definitions per load; larger requests are rejected, never truncated. All new single-item variants use the base price above (no automatic rarity surcharge); packages use base price × quantity. Review prices before enabling the store. Repeating identical variants creates no duplicates; different fixed configurations receive separate identities. Existing SKU/code matches and listings are never overwritten or republished. Uncheck to save settings only.</p>';
echo '<label class="d-block"><input type="checkbox" name="confirm" value="1" required> Load Webshop settings and, if selected, create missing catalog entries and sale listings.</label><button class="btn btn-primary" type="submit">Load Webshop Profile</button></form></section>';
echo '<section class="server-mode-panel"><h3>Load Workshop Profile</h3><p>Select a season and complexity—not item limits. Packs include catalog-validated crafting and equipment upgrades. 97d targets +11; 99b/S1–S3 target +13; S4/S6 target +15, capped by the deployed adapter. Second wings start with 99b/S1, Fenrir with S2, third wings with S3. Custom files vary: missing items reject the entire load.</p>';
$commerceStart('load_workshop_profile','profiles');
echo '<div class="admin-config-grid"><div>';
$profileSelect('workshop-config-profile');
echo '</div><div><label for="profile-complexity">Workshop complexity</label><select class="form-control" id="profile-complexity" name="profile_complexity">';
foreach(GameplayProfiles::COMPLEXITIES as $key=>$style)echo '<option value="'.admincfg_escape($key).'">'.admincfg_escape($style['label']).'</option>';
echo '</select></div></div><dl>';
foreach(GameplayProfiles::COMPLEXITIES as $style)echo '<dt>'.admincfg_escape($style['label']).'</dt><dd>'.admincfg_escape($style['description']).' Starting equipment upgrade chance: '.($style['rate']/100).'%; decreases 5 percentage points per subsequent level. Zen cost starts at '.number_format($style['cost']).' and scales by upgrade step.</dd>';
echo '</dl><p>Equipment upgrades begin at +9 and consume increasing Bless/Soul quantities plus Chaos. Normal/Low failures reset equipment to +0; Mid/High failures downgrade one level. Other crafting uses its displayed recipe-specific chances. Fusion preserves both equipment items on failure but consumes Chaos and Zen; success consumes the donor. Workshop loads are audited and atomic.</p>';
echo '<p><strong>Reload behavior:</strong> only reserved <code>cfgp_</code> recipes are updated. Previously managed recipes not in the new pack are disabled, not deleted. Your other recipes, Webshop configuration and subsystem switches remain unchanged. Review the Recipes tab before enabling gameplay.</p>';
echo '<label class="d-block"><input type="checkbox" name="confirm" value="1" required> Replace only profile-managed Workshop recipes.</label><button class="btn btn-primary" type="submit">Load Workshop Profile</button></form></section>';