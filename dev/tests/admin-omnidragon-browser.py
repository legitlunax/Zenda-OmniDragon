"""Isolated host navigation + production CSS/JS; no installed bootstrap or HTTP."""
import os
from pathlib import Path
import subprocess
from playwright.sync_api import sync_playwright

root = Path(__file__).resolve().parents[2]
script = r'''
require $argv[1].'/includes/backend/autoload.php';
define('access','admincp'); define('__BASE_URL__','https://owned.invalid/');
define('__PATH_ADMINCP_HOME__',__BASE_URL__.'admincp/');
define('__PATH_ADMINCP_MODULES__',$argv[1].'/admincp/modules/');
function config($key,$return=false){return $key==='admins'?['owner'=>100,'moderator'=>1]:null;}
function check_value($v){return $v!==null&&$v!=='';}
function csrf_field(){return '<input type="hidden" name="csrf_token" value="owned-fixture">';}
require $argv[1].'/admincp/inc/functions.php';
$_SESSION=['username'=>$argv[2]]; $_GET=[]; $admincpModule='architecture_audit';
$admincpSidebar=[['Website',['managenews'=>'News','website_settings'=>'Website'],''],['Players',['players'=>'Players'],''],['Platform',['backend'=>'SDK','modules_manager'=>'Family'],''],['Support',['supporttickets'=>'Support'],'']];
require $argv[1].'/admincp/inc/navigation.php';
echo '<div class="page-wrapper"><main class="container-fluid" id="main-content" tabindex="-1">';
if($argv[2]==='owner')require $argv[1].'/admincp/modules/architecture_audit.php';
echo '<section class="card"><div class="card-header">Existing editor</div><div class="card-body"><label for="fixture-field">Name</label><input class="form-control" id="fixture-field"><button class="btn btn-primary">Save example (inert)</button></div></section></main></div>';
'''
css_files = ['style.min.css', 'components/shared.css', 'components/admin-configuration.css', 'components/admin-palette.css', 'components/admin-architecture-audit.css', 'components/admin-omnidragon.css']
css = '\n'.join((root/'admincp/css'/p).read_text(encoding='utf-8') for p in css_files)
checks = 0
def check(ok, label):
    global checks
    if not ok:
        raise AssertionError(label)
    checks += 1

with sync_playwright() as p:
    chrome = Path(os.environ.get('PROGRAMFILES','C:/Program Files'))/'Google/Chrome/Application/chrome.exe'
    browser = p.chromium.launch(executable_path=str(chrome), headless=True)
    try:
        page = browser.new_page(reduced_motion='reduce')
        errors = []
        page.on('pageerror', lambda error: errors.append(str(error)))
        page.route('**/*', lambda route: route.abort())
        for role in ['owner','moderator']:
            markup = subprocess.check_output(['C:/xampp/php/php.exe','-r',script,str(root),role]).decode('utf-8')
            page.set_content('<!doctype html><html lang="en"><head><meta charset="utf-8"></head><body class="admincp-compact od-admin"><div id="main-wrapper">'+markup+'</div></body></html>')
            page.add_style_tag(content=css)
            page.add_script_tag(content=(root/'admincp/js/admin-workspaces.js').read_text(encoding='utf-8'))
            check(page.locator('.admin-shell-header').count()==1 and page.locator('aside').count()==0, role+': one host shell')
            check(page.locator('.admin-shell-nav a[href*="control_center"]').count()==0, 'No separate Control Center tab')
            check(page.locator('button[name="admincp_lock"]').count()==1 and page.locator('input[name="csrf_token"]').count()==1, 'Protected lock preserved')
            page.locator('#admin-workspace-directory>summary').focus()
            page.keyboard.press('Enter')
            check(page.locator('#admin-workspace-search').is_visible(), 'Keyboard opens searchable workspace directory')
            page.locator('#admin-workspace-search').fill('no-such-permitted-page')
            check(page.locator('#admin-workspace-empty').is_visible(), 'Unmatched search reports empty state')
            page.locator('#admin-workspace-search').fill('News')
            check(page.locator('[data-admin-page]:visible').count()>0, 'Search finds permitted editor')
            page.locator('#admin-workspace-search').fill('')
            check(page.locator('#admin-workspace-system').count()==(1 if role=='owner' else 0), 'Role-filtered directory boundary')
            for width in [390,768,1440]:
                page.set_viewport_size({'width':width,'height':1000})
                check(page.evaluate('document.documentElement.scrollWidth <= window.innerWidth'), role+': no horizontal overflow '+str(width))
            page.locator('#admin-workspace-directory>summary').click()
            if role=='owner':
                page.locator('[data-admin-directory-link]').click()
                check(page.locator('#admin-workspace-directory').evaluate('(d)=>d.open'), 'Breadcrumb opens integrated directory')
                check(page.locator('#admin-workspace-system').evaluate('(e)=>e===document.activeElement'), 'Breadcrumb transfers focus to workspace')
        check(not errors, 'No browser errors')
        print(f'PASS: {checks} isolated unified AdminCP browser checks; no installed HTTP, SQL or providers.')
    finally:
        browser.close()