"""Render only the audit module in an owned browser page; no HTTP server or installed bootstrap."""
import os
from pathlib import Path
import subprocess
from playwright.sync_api import sync_playwright, expect

root = Path(__file__).resolve().parents[2]
php = 'C:/xampp/php/php.exe'
script = "define('access','admincp'); define('__BASE_URL__','/'); function admincp_allowed($m){return true;} function admincp_e($v){return htmlspecialchars((string)$v,ENT_QUOTES,'UTF-8');} require $argv[1];"
markup = subprocess.check_output([php, '-r', script, str(root / 'admincp/modules/architecture_audit.php')]).decode('utf-8')
css = (root / 'admincp/css/components/admin-architecture-audit.css').read_text(encoding='utf-8')
js = (root / 'admincp/js/architecture-audit.js').read_text(encoding='utf-8')
svg = (root / 'admincp/img/omnidragon-audit.svg').read_bytes()
browser_path = Path(os.environ.get('PROGRAMFILES', 'C:/Program Files')) / 'Google/Chrome/Application/chrome.exe'
checks = 0

def check(condition, label):
    global checks
    if not condition:
        raise AssertionError(label)
    checks += 1

with sync_playwright() as playwright:
    browser = playwright.chromium.launch(executable_path=str(browser_path), headless=True)
    try:
        page = browser.new_page(viewport={'width': 1440, 'height': 1000}, reduced_motion='reduce', accept_downloads=True)
        errors = []
        page.on('pageerror', lambda error: errors.append(str(error)))
        page.route('**/*', lambda route: route.fulfill(body=svg, content_type='image/svg+xml') if route.request.url.endswith('.svg') else route.abort())
        page.set_content('<!doctype html><html lang="en"><head><meta charset="utf-8"><base href="https://owned.invalid/"><title>Audit fixture</title></head><body>' + markup + '</body></html>')
        page.add_style_tag(content=css)
        page.add_script_tag(content=js)
        expect(page.locator('[data-score]').first).to_have_text('78')
        check(page.locator('[data-upgrade]').count() == 4, 'Four accessible upgrade checkboxes render.')
        check(page.locator('[data-roadmap]').count() == 4, 'Each upgrade has an independently accessible delivery brief.')
        page.locator('[data-roadmap="e2e"] summary').focus()
        page.keyboard.press('Enter')
        check(page.locator('[data-roadmap="e2e"]').evaluate('(d) => d.open'), 'Keyboard opens a delivery brief without changing a simulation selection.')
        check(page.locator('[data-upgrade]:checked').count() == 0, 'Roadmap navigation does not enable simulated upgrades.')
        expect(page.locator('[data-roadmap="e2e"] .oda-roadmap-body')).to_contain_text('Acceptance criteria')
        page.locator('[data-upgrade]').first.focus()
        page.keyboard.press('Space')
        expect(page.locator('[data-score]').first).to_have_text('86')
        check(page.locator('progress').first.evaluate('(p) => p.value') == 86, 'Keyboard toggle updates accessible progress.')
        for checkbox in page.locator('[data-upgrade]').all():
            checkbox.check()
        check(page.locator('[data-score]').all_text_contents() == ['96', '100', '91', '92'], 'All selected projections clamp power to 100.')
        page.locator('.oda-swot-card summary').first.click()
        check(not page.locator('.oda-swot-card').first.evaluate('(d) => d.open'), 'SWOT panel collapses with native details behavior.')
        page.evaluate("window.dispatchEvent(new Event('beforeprint'))")
        check(page.locator('.oda-swot-card').first.evaluate('(d) => d.open'), 'Print expands collapsed notes.')
        check(all(page.locator('[data-roadmap]').evaluate_all('(items) => items.map(d => d.open)')), 'Print expands every delivery brief.')
        page.emulate_media(media='print')
        check(page.locator('#audit-print').is_hidden(), 'Print stylesheet hides action controls.')
        page.emulate_media(media='screen')
        page.evaluate("window.dispatchEvent(new Event('afterprint'))")
        check(not page.locator('.oda-swot-card').first.evaluate('(d) => d.open'), 'After print restores original expansion.')
        check(page.locator('[data-roadmap="e2e"]').evaluate('(d) => d.open') and not page.locator('[data-roadmap="cache"]').evaluate('(d) => d.open'), 'Print restores mixed roadmap expansion states.')
        with page.expect_download() as download:
            page.locator('#audit-export').click()
        text = Path(download.value.path()).read_text(encoding='utf-8')
        check('NOT A MEASURED AUDIT' in text and '96/100' in text and 'WAF' in text, 'Export includes simulated scores, selected roadmap and disclaimer.')
        check('Rollback / stop condition' in text and 'PLANNED, NOT VERIFIED COMPLETE' in text, 'Export contains selected acceptance and rollback evidence boundaries.')
        page.locator('#audit-reset').click()
        check(page.locator('[data-score]').all_text_contents() == ['78', '88', '62', '70'], 'Reset restores exact baseline.')
        for width in [390, 768, 1440]:
            page.set_viewport_size({'width': width, 'height': 900})
            check(page.evaluate('document.documentElement.scrollWidth <= window.innerWidth'), f'No page-level horizontal overflow at {width}px.')
        check(not errors, 'No browser JavaScript errors.')
        static_page = browser.new_page(java_script_enabled=False)
        static_page.route('**/*', lambda route: route.abort())
        static_page.set_content(markup)
        static_page.locator('[data-roadmap="types"] summary').click()
        check(static_page.locator('[data-roadmap="types"] .oda-roadmap-body').is_visible(), 'Roadmap content remains accessible without JavaScript.')
        check(static_page.locator('[data-upgrade]').first.is_disabled(), 'No-JavaScript simulation remains disabled.')
        static_page.close()
        print(f'PASS: {checks} isolated architecture audit browser checks; keyboard, simulator, export, print and responsive layout. No installed HTTP.')
    finally:
        browser.close()