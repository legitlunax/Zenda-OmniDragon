"""Socket-free checks of owned PHP fixtures and the shared settings enhancement."""
import json
import os
from pathlib import Path
import subprocess
from playwright.sync_api import sync_playwright

root = Path(__file__).resolve().parents[2]
checks = 0

def check(ok, label):
    global checks
    if not ok:
        raise AssertionError(label)
    checks += 1

def fixture(service, mode):
    return json.loads(subprocess.check_output([
        'C:/xampp/php/php.exe', '-d', 'short_open_tag=1',
        str(root/'dev/tests/admin-module-workspace.php'), '--worker', service, mode, 'Owner'
    ]))['html']

with sync_playwright() as p:
    chrome = Path(os.environ.get('PROGRAMFILES', 'C:/Program Files'))/'Google/Chrome/Application/chrome.exe'
    browser = p.chromium.launch(executable_path=str(chrome), headless=True)
    try:
        page = browser.new_page()
        page.route('**/*', lambda route: route.abort())
        for service in ['login', 'register', 'forgotpassword', 'myaccount', 'myemail', 'mypassword', 'contact']:
            for mode in ['routed', 'alias']:
                page.set_content('<!doctype html><html><meta charset="utf-8"><body>'+fixture(service, mode)+'</body></html>')
                snapshot = '(forms) => forms.map(f => Array.from(f.elements).map(c => [c.name,c.type,c.value,c.checked]))'
                original = page.locator('form').evaluate_all(snapshot)
                page.add_script_tag(content=(root/'admincp/js/module-workspace.js').read_text(encoding='utf-8'))
                check(page.locator('[data-module-workspace="'+service+'"]').count() == 1, service+': one shared editor')
                check(original == page.locator('form').evaluate_all(snapshot), service+': enhancement preserves form controls')
                check(page.locator('form input[name="csrf_token"]').count() == page.locator('form').count(), service+': retained CSRF')
                check(all('module=modules_manager' in f.get_attribute('action') and 'config='+service in f.get_attribute('action') for f in page.locator('form').all()), service+': canonical POST destination')
                check(page.locator('[data-module-navigation] [aria-current="page"]').count() == 1, service+': selected service')
                page.locator('[data-module-navigation-search]').fill('Password Recovery')
                check(page.locator('[data-module-link]:visible').count() == 1, service+': shared navigation filtering')
                check(page.locator('[data-module-save-state]').inner_text() == 'Saved settings', service+': search does not dirty settings')
        page.set_content('<!doctype html><body>'+fixture('directory', 'workspace')+'</body>')
        page.add_script_tag(content=(root/'admincp/js/module-workspace.js').read_text(encoding='utf-8'))
        page.locator('[data-module-group="Account services"]').click()
        check(page.locator('[data-module-card]:visible').count() == 7, 'Seven account services use the shared directory filter')
        print(f'PASS: {checks} isolated account assimilation browser checks; no HTTP, SQL or providers.')
    finally:
        browser.close()