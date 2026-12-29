"""Socket-free News workspace browser gate using production handlers and owned service doubles."""
import json
import os
from pathlib import Path
import subprocess
from playwright.sync_api import sync_playwright, expect

root = Path(__file__).resolve().parents[2]
script = r'''
ob_start(); require $argv[1].'/dev/tests/admin-legacy-actions.php'; ob_end_clean();
$pages=[];
foreach(['library','create','edit','translate','edit-translation'] as $action) {
    $pages[$action]=legacyRender('managenews',['news_action'=>$action,'id'=>'1','language'=>'es']);
}
echo json_encode($pages,JSON_THROW_ON_ERROR);
'''
pages = json.loads(subprocess.check_output(['C:/xampp/php/php.exe', '-r', script, str(root)]))
css = '\n'.join((root/'admincp/css'/name).read_text(encoding='utf-8') for name in
                ['style.min.css', 'components/shared.css', 'components/admin-news.css'])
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
        for action, markup in pages.items():
            page.set_content('<!doctype html><html lang="en"><meta charset="utf-8"><body>'+markup+'</body></html>')
            page.add_style_tag(content=css)
            check(page.locator('nav[aria-label="News workspace"]').count() == 1, action+': single workspace')
            check(page.locator('nav a:not([href*="module=managenews"])').count() == 0, action+': canonical tabs')
            if action == 'library':
                page.add_script_tag(content=(root/'admincp/js/news.js').read_text(encoding='utf-8'))
                page.get_by_role('searchbox').fill('no-matching-article')
                expect(page.locator('#news-search-empty')).to_be_visible()
                check(page.locator('[data-news-article]:visible').count() == 0, 'Library search still filters articles')
                continue
            form = page.locator('form.news-editor-form')
            check(form.count() == 1 and form.get_attribute('method') == 'post'
                  and 'news_action='+action in form.get_attribute('action'), action+': one canonical POST editor')
            check(form.locator('input[name="csrf_token"]').count() == 1, action+': CSRF field retained')
            check(page.locator('script').count() == 0, action+': source content cannot escape textarea')
            page.get_by_label('Article title', exact=True).fill('Browser fixture title')
            page.locator('#news_content').fill('<h2>Safe fixture announcement</h2>')
            if action == 'translate':
                page.get_by_label('Language', exact=True).select_option('es')
            check(form.evaluate('(form) => form.checkValidity()'), action+': usable valid editor fields')
            check(form.locator('[name="news_author"]').count() == (0 if 'translat' in action else 1), action+': correct author semantics')
            if action == 'edit-translation':
                check(page.get_by_label('Language', exact=True).is_disabled()
                      and form.locator('input[name="news_language"]').input_value() == 'es', 'Editing translation keeps bound language')
        print(f'PASS: {checks} isolated News workspace browser checks. No installed HTTP, SQL or providers.')
    finally:
        browser.close()