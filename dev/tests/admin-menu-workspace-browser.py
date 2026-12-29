"""Socket-free browser gate for the assimilated production menu editor."""
import json
import os
from pathlib import Path
import subprocess
from playwright.sync_api import sync_playwright

root = Path(__file__).resolve().parents[2]
script = r'''
ob_start();require $argv[1].'/dev/tests/admin-config-ux.php';ob_end_clean();
echo json_encode($GLOBALS['menuWorkspaceBrowserFixtures'],JSON_THROW_ON_ERROR);
'''
pages = json.loads(subprocess.check_output(['C:/xampp/php/php.exe', '-r', script, str(root)]))
css = '\n'.join((root/'admincp/css'/name).read_text(encoding='utf-8') for name in
                ['style.min.css', 'components/shared.css', 'components/admin-menu.css'])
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
        for menu, markup in pages.items():
            page.set_content('<!doctype html><html lang="en"><meta charset="utf-8"><body>'+markup+'</body></html>')
            page.add_style_tag(content=css)
            page.add_script_tag(content=(root/'admincp/js/menu-workspace.js').read_text(encoding='utf-8'))
            nav = page.locator('nav[aria-label="Menu configuration"]')
            check(nav.count() == 1 and nav.locator('a').count() == 2, menu+': one menu selector')
            check('menu='+menu in nav.locator('[aria-current="page"]').get_attribute('href'), menu+': correct selected destination')
            forms = page.locator('.menu-entry-editor form')
            check(all('module=navbar' in form.get_attribute('action') and 'menu='+menu in form.get_attribute('action')
                      for form in forms.all()), menu+': canonical POST targets')
            check(page.locator('select[name="group"]').count() == (forms.count() if menu == 'navbar' else 0), menu+': distinct public grouping preserved')
            page.get_by_role('searchbox').fill('no-such-fixture-label')
            check(page.locator('[data-menu-empty]').is_visible(), menu+': empty search feedback')
            page.get_by_role('searchbox').fill('')
            page.locator('[data-menu-expand]').click()
            check(all(entry.evaluate('(entry) => entry.open') for entry in page.locator('[data-menu-entry]:visible').all()), menu+': shared expand behavior')
            ids = page.locator('[id]').evaluate_all('(nodes) => nodes.map(node => node.id)')
            check(len(ids) == len(set(ids)), menu+': unique editor control IDs')
        print(f'PASS: {checks} isolated menu workspace browser checks. No installed HTTP, SQL or providers.')
    finally:
        browser.close()