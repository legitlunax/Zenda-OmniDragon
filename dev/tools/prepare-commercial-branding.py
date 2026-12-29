"""One-time, scoped source migration. Installed settings and runtime data are untouched."""
from pathlib import Path
import re, json, shutil

root = Path(__file__).resolve().parents[2]
backup = root / 'dev/artifacts/commercial-branding-before'
changed = []

def save(path, text):
    original = path.read_text(encoding='utf-8-sig')
    if original == text:
        return
    relative = path.relative_to(root)
    target = backup / relative
    if not target.exists():
        target.parent.mkdir(parents=True, exist_ok=True)
        shutil.copy2(path, target)
    path.write_text(text, encoding='utf-8', newline='\n')
    changed.append(relative.as_posix())

files = [
    'modules/downloads.php', 'modules/info.php', 'modules/tos.php',
    'modules/rules.php', 'modules/refunds.php', 'modules/privacy.php',
    'modules/login.php', 'modules/register.php', 'modules/profile/player.php',
    'modules/profile/guild.php', 'admincp/inc/navigation.php',
    'templates/default/inc/modules/home.php', 'templates/default/inc/modules/footer.php',
    'templates/default/inc/supporttickets/page.php', 'includes/classes/class.newrankings.php',
    'includes/classes/class.legalpages.php',
]
for relative in files:
    path = root / relative
    text = path.read_text(encoding='utf-8-sig')
    pieces = re.split(r'(<\?php.*?\?>|<\?php.*\Z)', text, flags=re.S)
    for i, piece in enumerate(pieces):
        if piece.startswith('<?php'):
            def literal(match):
                value = match.group(0)
                method = 'html' if relative.endswith('class.legalpages.php') else 'name'
                return re.sub(r'zenda\s*mu', "' . SiteBranding::"+method+"() . '", value, flags=re.I)
            pieces[i] = re.sub(r"'(?:[^'\\]|\\.)*'", literal, piece)
        else:
            pieces[i] = re.sub(r'zenda\s*mu', '<?php echo SiteBranding::html(); ?>', piece, flags=re.I)
    text = ''.join(pieces)
    depth = len(Path(relative).parent.parts)
    load = "require_once dirname(__DIR__, %d).'/includes/classes/class.sitebranding.php';" % depth
    text = text.replace('<?php', '<?php\n'+load, 1)
    if relative.endswith('footer.php'):
        text = text.replace("$discordLink = check_value($discord) ? $discord : 'https://discord.gg/fbjDGJcASn';", "$discordLink = SiteBranding::url('social_link_discord');")
        text = text.replace("<?php config('server_name'); ?>", '<?php echo SiteBranding::html(); ?>')
        text = text.replace('<a class="zf-discord"', '<?php if ($discordLink !== \'\'): ?><a class="zf-discord"')
        text = text.replace("<?php echo htmlspecialchars($t['discord']); ?></a>", "<?php echo htmlspecialchars($t['discord']); ?></a><?php endif; ?>")
        text = text.replace('<a href="<?php echo htmlspecialchars($discordLink); ?>"', '<?php if ($discordLink !== \'\'): ?><a href="<?php echo htmlspecialchars($discordLink); ?>"')
        text = text.replace('>Discord</a>', '>Discord</a><?php endif; ?>')
    save(path, text)

path = root / 'templates/default/inc/header.php'
text = '''<?php
if (!defined('access')) exit;
require_once dirname(__DIR__, 3).'/includes/classes/class.sitebranding.php';
$siteLogo = SiteBranding::url('website_logo_url');
?>
<header class="site-hero" aria-labelledby="site-hero-title">
    <div class="blue-shell site-hero-inner">
        <div class="site-hero-content">
            <p id="site-hero-title" class="site-hero-logo">
                <?php if ($siteLogo !== ''): ?>
                <img src="<?php echo htmlspecialchars($siteLogo, ENT_QUOTES, 'UTF-8'); ?>" width="600" height="240" alt="<?php echo SiteBranding::html(); ?>" decoding="async" fetchpriority="high">
                <?php else: ?>
                <span class="site-hero-name"><?php echo SiteBranding::html(); ?></span>
                <?php endif; ?>
            </p>
        </div>
    </div>
</header>
'''
save(path, text)
path = root / 'templates/default/css/masthead.css'
text = path.read_text(encoding='utf-8')
text += '\n.site-hero-name{display:block;text-align:center;font-size:clamp(2rem,6vw,4rem);font-weight:800;line-height:1.15;overflow-wrap:anywhere;color:var(--gb-text,#fff);text-shadow:0 4px 12px #0008}\n'
save(path, text)
path = root / 'admincp/modules/website_settings.php'
text = path.read_text(encoding='utf-8')
text = text.replace("        'website_title'=>", "        'website_logo_url'=>['type'=>'url','label'=>'Website logo URL','required'=>false,'description'=>'Optional complete image URL, for example https://example.com/assets/logo.png. Leave blank to display the configured server name.'],\n        'website_title'=>", 1)
text = text.replace("['server_name','website_title'", "['server_name','website_logo_url','website_title'")
save(path, text)
for relative in ['admincp/modules/socialshares.php', 'includes/backend/src/SocialSharing/Campaigns.php', 'includes/backend/src/Discord/Client.php']:
    path = root / relative
    text = path.read_text(encoding='utf-8')
    text = text.replace('https://www.zendamu.com/', 'https://example.com/')
    text = re.sub(r' #ZendaMU', '', text, flags=re.I)
    text = re.sub('ZendaMU', 'MU Online', text, flags=re.I)
    save(path, text)
(backup / 'changed.json').write_text(json.dumps(changed, indent=2), encoding='utf-8')
print('Updated', len(changed), 'source files; originals retained in the private developer artifacts directory.')
