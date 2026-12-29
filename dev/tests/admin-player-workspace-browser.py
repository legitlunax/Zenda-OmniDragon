"""Socket-free canonical Player workspace rendering; owned fixtures only."""
import json
import os
from pathlib import Path
import subprocess
from playwright.sync_api import sync_playwright

root = Path(__file__).resolve().parents[2]
script = r'''
ob_start();require $argv[1].'/dev/tests/admin-player-hub.php';ob_end_clean();
$pages=[];
foreach([100,50,1] as $level) {
    $hubRole=$level;
    foreach(['accounts','characters','ip','online','bans','ban','ipblocks','balances'] as $view)
        $pages[$level.'/'.$view]=hubEntry('players',['view'=>$view]);
}
$hubRole=100;
$pages['selected/account']=hubEntry('players',['view'=>'accounts','account'=>'Player','tab'=>'account']);
$pages['selected/character']=hubEntry('players',['view'=>'characters','account'=>'Player','name'=>'Hero','tab'=>'character']);
echo json_encode($pages,JSON_THROW_ON_ERROR);
'''
pages = json.loads(subprocess.check_output(['C:/xampp/php/php.exe', '-r', script, str(root)]))
css = '\n'.join((root/'admincp/css'/name).read_text(encoding='utf-8') for name in
                ['style.min.css', 'components/shared.css', 'components/admin-players.css'])
checks = 0
def check(ok, label):
    global checks
    if not ok:
        raise AssertionError(label)
    checks += 1

with sync_playwright() as p:
    chrome = Path(os.environ.get('PROGRAMFILES', 'C:/Program Files'))/'Google/Chrome/Application/chrome.exe'
    browser = p.chromium.launch(executable_path=str(chrome), headless=True)
    try:
        page = browser.new_page()
        page.route('**/*', lambda route: route.abort())
        for key, markup in pages.items():
            if key.startswith('selected/'):
                continue
            role, view = key.split('/')
            page.set_content('<!doctype html><html lang="en"><meta charset="utf-8"><body>'+markup+'</body></html>')
            page.add_style_tag(content=css)
            allowed = role != '1' or view not in ['ban','ipblocks','balances']
            nav = page.locator('nav[aria-label="Player management tools"]')
            check(nav.count() == int(allowed), key+': one operational tool navigation')
            # The retired SDK workspace is gone for every role and view.
            check(page.locator('#zenda-editor').count() == 0, key+': no retired SDK workspace')
            check(page.locator('[data-zenda-editor]').count() == 0, key+': no retired SDK binding')
            if allowed:
                check(nav.is_visible(), key+': operational tools are visible without opening preview')
                check('view='+view in nav.locator('[aria-current="page"]').get_attribute('href'), key+': correct selected tool')
                check(page.locator('[data-omnidragon-editor-tools]').count() == 1, key+': editor owns one navigation')
                check(page.locator('[data-omnidragon-editor-view="'+view+'"]').count() == 1, key+': selected operation is an editor view')
                check(page.get_by_role('heading', name='Player operations', exact=True).count() == 0, key+': no subordinate legacy workspace heading')
                check(page.locator('script, img').count() == 0, key+': unsafe fixture content cannot execute')
                check(page.get_by_role('heading', name='OmniDragon Editor', exact=True).count() == 1, key+': one primary editor identity')
                check(page.locator('#omnidragon-editor-operations').is_visible(), key+': operational component remains available')
        # The selected player renders the native save forms for the exact target.
        for target, marker in [('account', 'player_account'), ('character', 'player_name')]:
            markup = pages['selected/'+target]
            page.set_content('<!doctype html><html lang="en"><meta charset="utf-8"><body>'+markup+'</body></html>')
            page.add_style_tag(content=css)
            check(page.locator('#omnidragon-editor-operations').count() == 1, 'selected/'+target+': one operational workspace')
            check(page.locator('#zenda-editor').count() == 0, 'selected/'+target+': no retired SDK workspace')
            check(page.locator('form input[name="'+marker+'"]').count() > 0, 'selected/'+target+': native save forms render the exact target')
            check(page.locator('script, img').count() == 0, 'selected/'+target+': unsafe fixture content cannot execute')
        print(f'PASS: {checks} isolated Player workspace browser checks. No installed HTTP, SQL or providers.')
    finally:
        browser.close()
