<?php
require_once dirname(__DIR__, 2).'/includes/backend/src/PublicSite/Copy.php';
require_once dirname(__DIR__, 2).'/includes/classes/class.sitebranding.php';
/** WebEngine CMS - Guild profile. */
if(!defined('access') || !access) die();
require_once __PATH_CLASSES__.'class.guildslanguage.php';
require_once dirname(__DIR__,2).'/includes/backend/src/Rankings/Visibility.php';
$profileGuildSettings=function_exists('loadConfig')?loadConfig('guilds'):null;
$profileGuildRankingShown=(new \WebEngine\Backend\Rankings\Visibility([],[],is_array($profileGuildSettings)?$profileGuildSettings:[]))->guildsShown();

loadModuleConfigs('profiles');
if(!mconfig('active')) { message('error', lang('error_47', true)); return; }
if(!check_value($_GET['req'] ?? null)) { message('error', lang('error_25', true)); return; }

try {
    $profiles = new weProfiles();
    $profiles->setType('guild');
    $profiles->setRequest($_GET['req']);
    $guild = $profiles->data();
    if(!is_array($guild) || count($guild) < 7) throw new Exception(lang('error_25', true));

    $escape = function($value) { return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8'); };
    $profileLink = function($type, $name) use ($escape) {
        if(!config($type.'_profiles', true)) return $escape($name);
        return '<a href="'.$escape(__BASE_URL__.'profile/'.$type.'/req/'.rawurlencode($name).'/').'">'.$escape($name).'</a>';
    };
    $countries = loadCache('character_country.cache');
    if(!is_array($countries)) $countries = array();
    $flag = function($name) use ($countries, $escape) {
        $country = $countries[$name] ?? '';
        if(!is_string($country) || !preg_match('/^[a-z]{2}$/i', $country)) return '';
        return '<img class="gp-flag" src="'.$escape(getCountryFlag($country)).'" alt="'.$escape(strtoupper($country)).'" width="20" height="14" loading="lazy">';
    };
    $roles = array(128 => array('Guild Master', 'master'), 64 => array('Assistant Master', 'assistant'), 32 => array('Battle Master', 'battle'), 0 => array((GuildsLanguage::text('Miembro')), 'member'));
    $members = array();
    foreach(explode(',', (string)$guild[6]) as $entry) {
        $entry = trim($entry);
        if($entry === '') continue;
        $status = 0;
        $name = $entry;
        if(preg_match('/^(.*)-(\d+)$/', $entry, $parts)) { $name = trim($parts[1]); $status = (int)$parts[2]; }
        if($name === '') continue;
        if(strcasecmp($name, (string)$guild[4]) === 0) $status = 128;
        $members[strtolower($name)] = array('name' => $name, 'status' => $status, 'role' => $roles[$status] ?? $roles[0]);
    }
    $members = array_values($members);
    $roleCounts = array('master' => 0, 'assistant' => 0, 'battle' => 0, 'member' => 0);
    foreach($members as $member) $roleCounts[$member['role'][1]]++;
    usort($members, function($a, $b) {
        $priority = array(128 => 0, 64 => 1, 32 => 2, 0 => 3);
        $difference = ($priority[$a['status']] ?? 3) <=> ($priority[$b['status']] ?? 3);
        return $difference ?: strcasecmp($a['name'], $b['name']);
    });
    $alliances = array();
    foreach(explode(',', (string)($guild[7] ?? '')) as $name) {
        $name = trim($name);
        if($name !== '' && strcasecmp($name, (string)$guild[1]) !== 0) $alliances[strtolower($name)] = $name;
    }
    natcasesort($alliances);
    $logoData = preg_match('/^[a-f0-9]+$/i', (string)$guild[2]) ? $guild[2] : '';
    $notice = trim((string)($guild[5] ?? ''));
    $joinInfo = function_exists('backend')
        ? backend()->services()->get('public.profiles')->guild((string)$guild[1], count($members))
        : ['Admission' => 'open', 'Capacity' => 80, 'Members' => count($members)];
    $guildCapacity = $joinInfo['Capacity'];
    $guildFull = (int)$joinInfo['Members'] >= $guildCapacity;
    $guildInviteOnly = $joinInfo['Admission'] === 'invite';
    $guildActionLabel = $guildFull ? GuildsLanguage::text('Guild completa') : ($guildInviteOnly ? GuildsLanguage::text('Sólo invitación') : ($joinInfo['Admission'] === 'approval' ? GuildsLanguage::text('Solicitar ingreso') : GuildsLanguage::text('Entrar a la guild')));
    $guildActionUrl = __BASE_URL__.'usercp/guilds/?tab=directory&q='.rawurlencode($guild[1]);
    $profileGuildRankings = function_exists('backend')
        ? backend()->services()->get('rankings.reader')
        : (class_exists('NewRankings') ? new NewRankings() : null);
    $rankingPositions = $profileGuildRankings ? $profileGuildRankings->findPositions($guild[1], true) : [];
    $profileLanguage = isset($_SESSION['language_display']) ? strtolower($_SESSION['language_display']) : 'en';
    $rankingText = \WebEngine\Backend\PublicSite\Copy::get('guild-rankings', $profileLanguage);
?>


<section class="guild-profile" aria-labelledby="gp-title">
    <?php if($profileGuildRankingShown): ?><a class="gp-back" href="<?php echo $escape(__BASE_URL__.'rankings/top-guilds/'); ?>"><i class="fa-solid fa-arrow-left" aria-hidden="true"></i><?php echo ' '.GuildsLanguage::html('Ranking de guilds'); ?></a><?php endif; ?>
    <header class="gp-hero">
        <div class="gp-identity">
            <div class="gp-emblem"><?php if($logoData !== '') { ?><img src="<?php echo $escape(__PATH_API__.'guildmark.php?data='.rawurlencode($logoData).'&size=80'); ?>" width="80" height="80" alt="<?php echo GuildsLanguage::html('Emblema de').' '.$escape($guild[1]); ?>"><?php } else { ?><i class="fa-solid fa-shield-halved" aria-hidden="true"></i><?php } ?></div>
            <div><p class="gp-eyebrow"><?php echo GuildsLanguage::html('Perfil de guild'); ?></p><h1 class="gp-name" id="gp-title"><?php echo $escape($guild[1]); ?></h1><div class="gp-master"><i class="fa-solid fa-crown" aria-hidden="true"></i><span>Guild Master</span><?php echo $flag($guild[4]).$profileLink('player', $guild[4]); ?></div><div class="gp-actions"><a class="gp-join<?php echo ($guildFull || $guildInviteOnly) ? ' gp-join-disabled' : ''; ?>" href="<?php echo $escape($guildActionUrl); ?>"<?php echo ($guildFull || $guildInviteOnly) ? ' aria-disabled="true"' : ''; ?>><i class="fa-solid <?php echo $joinInfo['Admission'] === 'approval' ? 'fa-paper-plane' : 'fa-right-to-bracket'; ?>" aria-hidden="true"></i><?php echo $escape($guildActionLabel); ?></a><span class="gp-admission"><?php echo (int)$joinInfo['Members'].' / '.$guildCapacity.' '.GuildsLanguage::html('miembros'); ?></span></div></div>
        </div>
        <div class="gp-stats">
            <div class="gp-stat"><span class="gp-stat-label"><i class="fa-solid fa-trophy" aria-hidden="true"></i><?php echo GuildsLanguage::html('Score'); ?></span><span class="gp-stat-value"><?php echo number_format((int)$guild[3]); ?></span></div>
            <div class="gp-stat"><span class="gp-stat-label"><i class="fa-solid fa-users" aria-hidden="true"></i><?php echo GuildsLanguage::html('Miembros'); ?></span><span class="gp-stat-value"><?php echo count($members); ?></span></div>
            <div class="gp-stat"><span class="gp-stat-label"><i class="fa-solid fa-shield-halved" aria-hidden="true"></i><?php echo GuildsLanguage::html('Alianzas'); ?></span><span class="gp-stat-value"><?php echo count($alliances); ?></span></div>
        </div>
    </header>
    <div class="gp-panels">
        <section class="gp-panel"><h2 class="gp-heading"><i class="fa-solid fa-bullhorn" aria-hidden="true"></i><?php echo GuildsLanguage::html('Mensaje de la guild'); ?></h2><?php if($notice !== '') { ?><p class="gp-notice"><?php echo $escape($notice); ?></p><?php } else { ?><p class="gp-muted"><?php echo GuildsLanguage::html('Esta guild todavía no publicó un mensaje.'); ?></p><?php } ?></section>
        <section class="gp-panel"><h2 class="gp-heading"><i class="fa-solid fa-handshake" aria-hidden="true"></i><?php echo GuildsLanguage::html('Guilds aliadas'); ?></h2><?php if($alliances) { ?><div class="gp-allies"><?php foreach($alliances as $ally) { ?><span class="gp-ally"><?php echo $profileLink('guild', $ally); ?></span><?php } ?></div><?php } else { ?><p class="gp-muted"><?php echo GuildsLanguage::html('Esta guild no tiene alianzas.'); ?></p><?php } ?></section>
    </div>
    <section class="gp-panel" aria-labelledby="gp-members-title">
        <div class="gp-roster-header"><div><h2 class="gp-heading" id="gp-members-title"><i class="fa-solid fa-user-shield" aria-hidden="true"></i><?php echo GuildsLanguage::html('Miembros de la guild'); ?></h2><p class="gp-muted" id="gp-member-count" aria-live="polite"><?php echo count($members); ?> <?php echo count($members) === 1 ? (GuildsLanguage::text('miembro')) : (GuildsLanguage::text('miembros')); ?></p></div><?php if($members) { ?><label class="gp-search" hidden id="gp-search-control"><i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i><input id="gp-search" type="search" placeholder="<?php echo GuildsLanguage::html('Buscar personaje…'); ?>" aria-label="<?php echo GuildsLanguage::html('Buscar personaje de la guild'); ?>" autocomplete="off"></label><?php } ?></div>
        <?php if($members) { ?>
        <div class="gp-filters" id="gp-filters" role="group" aria-label="<?php echo GuildsLanguage::html('Filtrar miembros por rango'); ?>" hidden>
            <button class="gp-filter" type="button" data-role-filter="all" aria-pressed="true"><?php echo GuildsLanguage::html('Todos').' '; ?><span><?php echo count($members); ?></span></button>
            <?php foreach($roles as $role) { if(!$roleCounts[$role[1]]) continue; ?>
            <button class="gp-filter" type="button" data-role-filter="<?php echo $escape($role[1]); ?>" aria-pressed="false"><?php echo $escape($role[0] === (GuildsLanguage::text('Miembro')) ? (GuildsLanguage::text('Miembros')) : $role[0]); ?> <span><?php echo $roleCounts[$role[1]]; ?></span></button>
            <?php } ?>
        </div>
        <?php } ?>
        <ul class="gp-members">
            <?php foreach($members as $member) { $icon = $member['status'] === 128 ? 'crown' : ($member['status'] === 64 ? 'star' : ($member['status'] === 32 ? 'shield-halved' : 'user')); ?>
            <li class="gp-member gp-member-<?php echo $escape($member['role'][1]); ?>" data-member-role="<?php echo $escape($member['role'][1]); ?>" data-member-name="<?php echo $escape($member['name']); ?>"><span class="gp-role-icon"><i class="fa-solid fa-<?php echo $icon; ?>" aria-hidden="true"></i></span><div class="gp-member-info"><div class="gp-member-name"><?php echo $flag($member['name']).$profileLink('player', $member['name']); ?></div><span class="gp-member-role"><?php echo $escape($member['role'][0]); ?></span></div></li>
            <?php } ?>
        </ul>
        <p class="gp-no-results" id="gp-no-results" <?php echo $members ? 'hidden' : ''; ?>><?php echo $members ? (GuildsLanguage::text('No hay personajes que coincidan con tu búsqueda.')) : (GuildsLanguage::text('Esta guild no tiene miembros registrados.')); ?></p>
        <?php if($members) { ?><button type="button" class="gp-clear" id="gp-clear" hidden><?php echo GuildsLanguage::html('Limpiar filtros'); ?></button><?php } ?>
    </section>
    <?php if(!empty($rankingPositions)) { ?>
    <section class="pr-achievements" aria-labelledby="guild-rankings-title">
        <header><div><span><i class="fa-solid fa-shield-halved"></i> <?php echo SiteBranding::html(); ?></span><h2 id="guild-rankings-title"><?php echo $escape($rankingText['title']); ?></h2><p><?php echo $escape($rankingText['subtitle']); ?></p></div><i class="fa-solid fa-trophy"></i></header>
        <div class="pr-grid">
            <?php foreach($rankingPositions as $ranking) { $position=(int)$ranking['position']; $rankingLinkVisible=$profileGuildRankings->rankingVisible($ranking['slug']); $rankingTag=$rankingLinkVisible?'a':'div'; ?>
            <<?php echo $rankingTag; ?> class="pr-card<?php echo $position <= 3 ? ' pr-top pr-top-'.$position : ''; ?>"<?php if($rankingLinkVisible): ?> href="<?php echo $escape(__BASE_URL__.'rankings/'.rawurlencode($ranking['slug']).'/'); ?>"<?php endif; ?>><span class="pr-medal"><i class="fa-solid <?php echo $position===1?'fa-crown':'fa-medal'; ?>"></i></span><span><strong><?php echo $escape($ranking['title']); ?></strong><small><?php echo $escape($rankingText['position']); ?></small></span><b>#<?php echo $position; ?></b><?php if($rankingLinkVisible): ?><i class="fa-solid fa-arrow-right"></i><?php endif; ?></<?php echo $rankingTag; ?>>
            <?php } ?>
        </div>
    </section>
    <?php } ?>
</section>
<script>
(function(){
    var input=document.getElementById('gp-search');
    if(!input) return;
    document.getElementById('gp-search-control').hidden=false;
    var members=document.querySelectorAll('.guild-profile [data-member-name]');
    var count=document.getElementById('gp-member-count');
    var empty=document.getElementById('gp-no-results');
    var filters=document.getElementById('gp-filters');
    var buttons=filters.querySelectorAll('[data-role-filter]');
    var clear=document.getElementById('gp-clear');
    var activeRole='all';
    var phrases=<?php echo json_encode(array('one'=>GuildsLanguage::text('miembro'),'many'=>GuildsLanguage::text('miembros'),'filtered'=>GuildsLanguage::text('{visible} de {total} miembros')),JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;
    filters.hidden=false;
    function update(){
        var query=input.value.trim().toLocaleLowerCase(), visible=0;
        members.forEach(function(member){var matches=member.getAttribute('data-member-name').toLocaleLowerCase().indexOf(query)!==-1 && (activeRole==='all' || member.getAttribute('data-member-role')===activeRole);member.hidden=!matches;if(matches) visible++;});
        count.textContent=query || activeRole!=='all' ? phrases.filtered.replace('{visible}',visible).replace('{total}',members.length) : members.length+' '+(members.length===1 ? phrases.one : phrases.many);
        empty.hidden=visible!==0;
        clear.hidden=!query && activeRole==='all';
        buttons.forEach(function(button){button.setAttribute('aria-pressed',String(button.getAttribute('data-role-filter')===activeRole));});
    }
    input.addEventListener('input',update);
    buttons.forEach(function(button){button.addEventListener('click',function(){activeRole=button.getAttribute('data-role-filter');update();});});
    clear.addEventListener('click',function(){
        input.value='';activeRole='all';update();input.focus();
    });
})();
</script>
<?php
} catch(Exception $ex) {
    message('error', htmlspecialchars($ex->getMessage(), ENT_QUOTES, 'UTF-8'));
}
