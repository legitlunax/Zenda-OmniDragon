#!/usr/bin/env python3
"""Explicit owned-loopback integration gate; never runs against a supplied site URL."""
import argparse
from contextlib import closing
import json
import os
from pathlib import Path
import re
import shutil
import socket
import sqlite3
from urllib.parse import urlsplit, parse_qs
import subprocess
import tempfile
import time
from urllib.error import HTTPError, URLError
from urllib.request import Request, build_opener, ProxyHandler


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--screenshots', type=Path)
    args = parser.parse_args()
    from playwright.sync_api import sync_playwright, expect
    root = Path(__file__).resolve().parents[2]
    php = str(Path('C:/xampp/php/php.exe')) if os.name == 'nt' and Path('C:/xampp/php/php.exe').is_file() else shutil.which('php')
    chromium = shutil.which('chromium') or shutil.which('google-chrome')
    if os.name == 'nt':
        chromium = next((str(path) for path in [
            Path(os.environ.get('PROGRAMFILES', 'C:/Program Files')) / 'Google/Chrome/Application/chrome.exe',
            Path(os.environ.get('PROGRAMFILES(X86)', 'C:/Program Files (x86)')) / 'Microsoft/Edge/Application/msedge.exe',
        ] if path.is_file()), chromium)
    if not php or not chromium:
        raise RuntimeError('PHP and Chromium are required; install the documented browser tooling or activate its environment.')
    checks = 0

    def check(condition, label):
        nonlocal checks
        if not condition:
            raise AssertionError(label)
        checks += 1

    with tempfile.TemporaryDirectory(prefix='omni-native-browser-') as directory:
        package = Path(directory)
        sources = json.loads(subprocess.check_output([php, '-r', 'echo json_encode(require $argv[1]);', str(root / 'native/sources.php')]))
        for source in sources.values():
            target = package / source
            target.parent.mkdir(parents=True, exist_ok=True)
            shutil.copyfile(root / source, target)
        shutil.copytree(root / 'native', package / 'native')
        bootstrap = package / 'operator.php'
        shutil.copyfile(root / 'dev/fixtures/native-entry-composition.php', bootstrap)
        shutil.copyfile(root / 'dev/fixtures/native-login-draft.php', package / 'native-login-draft.php')
        shutil.copyfile(root / 'dev/fixtures/native-recovery.php', package / 'native-recovery.php')
        state = package / 'state'
        state.mkdir(mode=0o700)
        (state / '.owned-native-fixture').touch()
        environment = dict(os.environ, OMNIDRAGON_BOOTSTRAP=str(bootstrap), OMNIDRAGON_NATIVE_TEST_STATE=str(state))
        subprocess.run([php, str(bootstrap), '--init'], env=environment, check=True, capture_output=True)
        with socket.socket() as probe:
            probe.bind(('127.0.0.1', 0))
            port = probe.getsockname()[1]
        origin = f'http://127.0.0.1:{port}'
        environment['OMNIDRAGON_NATIVE_TEST_ORIGIN'] = origin
        opener = build_opener(ProxyHandler({}))  # This fixture owns this loopback listener.

        def request(path='/', method='GET', data=None):
            req = Request(origin + path, method=method, data=data)
            try:
                response = opener.open(req, timeout=5)
            except HTTPError as error:
                response = error
            with response:
                return response.status, response.read().decode(), response.headers

        def stop_server(process):
            process.terminate()
            try:
                process.wait(timeout=5)
            except subprocess.TimeoutExpired:
                process.kill()
                process.wait(timeout=5)

        def start_server(log):
            # File-replacement negative cases must not depend on a machine's OPcache revalidation delay.
            process = subprocess.Popen([php, '-d', 'opcache.enable_cli=0', '-S', f'127.0.0.1:{port}', '-t', str(package / 'native/public'),
                                        str(package / 'native/public/index.php')], env=environment, stdout=log, stderr=log)
            try:
                for _ in range(60):
                    if process.poll() is not None:
                        raise RuntimeError('Owned PHP server failed to start.')
                    try:
                        request()
                        return process
                    except URLError:
                        time.sleep(.05)
                raise RuntimeError('Owned PHP server did not become ready.')
            except BaseException:
                stop_server(process)
                raise

        with (package / 'server.log').open('w') as log:
            server = start_server(log)
            try:
                for _ in range(60):
                    try:
                        code, html, headers = request()
                        break
                    except URLError:
                        if server.poll() is not None:
                            raise RuntimeError('Owned PHP server failed to start.')
                        time.sleep(.05)
                else:
                    raise RuntimeError('Owned PHP server did not become ready.')
                check(code == 200 and '<title>Download library · OmniDragon CMS</title>' in html, 'Production entry serves the native page from the clean package.')
                check("script-src 'self'" in headers['Content-Security-Policy'] and headers['X-Frame-Options'] == 'DENY', 'Native page has restrictive script/frame policy.')
                check(headers['Cache-Control'] == 'no-store' and headers['X-Content-Type-Options'] == 'nosniff', 'Native page has response/cache boundaries.')
                for path in ['/includes/config/webengine.json', '/native/sources.php', '/operator.php', '/state/accounts.sqlite', '/assets/nope.js']:
                    check(request(path)[0] == 404, 'Public root cannot serve private or unregistered files: ' + path)
                check(request('/', 'POST', b'')[0] == 405, 'The page does not accept mutations.')
                check(request('/api/v1/login')[0] == 405 and request('/api/v1/logout')[0] == 405, 'GET cannot log in or log out.')
                check(request('/api/v1/admin/download-settings')[0] == 401, 'The native API denies anonymous administration.')
                # Startup failures must not reveal private configuration paths or exception material.
                original = bootstrap.read_text()
                bootstrap.write_text('<?php throw new RuntimeException("Synthetic-secret9 SQL SELECT private-path");')
                code, body, _ = request()
                check(code == 503 and 'Synthetic-secret9' not in body and 'SELECT' not in body and str(package) not in body, 'Private startup failures have a bounded public response.')
                bootstrap.write_text(original)
                bootstrap.write_text('<?php return [];')
                check(request()[0] == 503, 'Invalid operator composition cannot boot the native entry.')
                bootstrap.write_text(original.replace("$state.'/runtime',$logger", "__DIR__.'/native/public',$logger"))
                check(request()[0] == 503, 'Session/limiter storage inside the public directory is refused.')
                bootstrap.write_text(original)

                configuration = state / 'config/webengine.json'
                original_configuration = configuration.read_text()
                for missing in ['active', 'codec', 'username_min_len']:
                    candidate = json.loads(original_configuration)
                    if missing == 'active':
                        candidate['game_autodraft'].pop('active')
                    elif missing == 'codec':
                        candidate['game_autodraft']['active'].pop('codec')
                    else:
                        candidate['game_autodraft']['active']['limits'].pop(missing)
                    configuration.write_text(json.dumps(candidate))
                    code, body, _ = request()
                    check(code == 503 and 'synthetic-db-password' not in body, 'Missing draft login evidence refuses the native entry: ' + missing)
                configuration.write_text(original_configuration)

                with sync_playwright() as playwright:
                    profile = package / 'browser-profile'

                    def launch():
                        return playwright.chromium.launch_persistent_context(str(profile), executable_path=chromium, headless=True,
                            args=['--no-sandbox', '--disable-dev-shm-usage'], viewport={'width': 1280, 'height': 900})

                    context = launch()
                    try:
                        page = context.pages[0]
                        errors = []
                        page.on('pageerror', lambda error: errors.append(str(error)))
                        page.goto(origin)
                        expect(page.locator('#sign-in')).to_be_enabled()
                        check(page.locator('#login-panel').is_visible(), 'Anonymous browser sees a usable login form.')
                        check(page.locator('#login-form').get_attribute('method') == 'post', 'Fallback form submission cannot put credentials into a query string.')
                        anonymous = next(cookie for cookie in context.cookies() if cookie['name'].startswith('WESESSID_'))
                        check(anonymous['httpOnly'] and anonymous['sameSite'] == 'Lax', 'Native anonymous cookie is HttpOnly and SameSite Lax.')
                        check('WESESSID_' not in page.evaluate('document.cookie'), 'Browser JavaScript cannot read the session cookie.')
                        session = context.request.get(origin + '/api/v1/session').json()['data']
                        csrf = session['csrf_token']
                        check(context.request.post(origin + '/api/v1/login', data={'username': 'Owner', 'password': 'Synthetic9'}).status == 419, 'Public native login still requires CSRF.')
                        check(context.request.post(origin + '/api/v1/login', data='{' , headers={'Content-Type': 'application/json'}).status == 400, 'Malformed JSON is rejected.')
                        check(context.request.post(origin + '/api/v1/login', data='x' * 17000).status == 413, 'Native API enforces its body bound.')
                        page.get_by_label('Account name', exact=True).fill('Owner')
                        page.get_by_label('Password', exact=True).fill('Wrong9')
                        page.locator('#sign-in').click()
                        expect(page.locator('#status')).to_have_text('Invalid username or password.')
                        check(page.locator('#password').input_value() == '' and page.locator('#login-panel').is_visible(), 'Wrong-password UI clears the password without authenticating.')
                        page.get_by_label('Password', exact=True).fill('Synthetic9')
                        page.locator('#sign-in').click()
                        expect(page.locator('#settings-form')).to_be_visible()
                        expect(page.locator('#status')).to_have_text('Signed in. Your download settings are ready.')
                        owner = next(cookie for cookie in context.cookies() if cookie['name'].startswith('WESESSID_'))
                        check(owner['value'] != anonymous['value'] and owner['expires'] > time.time() + 86000, 'Verified native login rotates and persists the real cookie.')
                        fresh = context.request.get(origin + '/api/v1/session').json()['data']
                        check(fresh['csrf_token'] != csrf and fresh['user'] == {'id': 7, 'username': 'Owner', 'admin': True}, 'Native API returns bounded canonical identity and rotated CSRF.')
                        check(context.request.put(origin + '/api/v1/admin/download-settings', data={}, headers={'X-CSRF-Token': csrf}).status == 419, 'An old anonymous token cannot authorize a settings write.')
                        check(page.evaluate('localStorage.length === 0 && sessionStorage.length === 0'), 'No credentials or identity are placed in browser storage.')
                        page.locator('[name=show_patch_downloads]').check()
                        page.locator('#save').click()
                        expect(page.locator('#status')).to_have_text('Download settings saved.')
                        xml = state / 'config/modules/downloads.xml'
                        check('<show_patch_downloads>1</show_patch_downloads>' in xml.read_text(), 'Browser form persists through the production XML writer.')
                        check((state / 'audit.log').is_file(), 'Browser save uses the production audit writer.')
                        page.reload()
                        expect(page.locator('#settings-form')).to_be_visible()
                        check(page.locator('[name=show_patch_downloads]').is_checked(), 'Reload reads the persisted checkbox state.')
                        # Two real tabs hold independent revisions; a stale write cannot overwrite.
                        second = context.new_page()
                        second.goto(origin)
                        expect(second.locator('#settings-form')).to_be_visible()
                        page.locator('[name=show_patch_downloads]').uncheck()
                        page.locator('#save').click()
                        expect(page.locator('#status')).to_have_text('Download settings saved.')
                        second.locator('[name=show_tool_downloads]').uncheck()
                        second.locator('#save').click()
                        expect(second.locator('#status')).to_contain_text('Reload before saving.')
                        check(not second.locator('[name=show_tool_downloads]').is_checked(), 'Stale-save UI retains unsaved edits.')
                        check('<show_tool_downloads>1</show_tool_downloads>' in xml.read_text(), 'Stale browser revision does not overwrite the saved file.')
                        second.locator('#reload').click()
                        expect(second.locator('#status')).to_have_text('Latest saved settings loaded.')
                        check(second.locator('[name=show_tool_downloads]').is_checked() and not second.locator('[name=show_patch_downloads]').is_checked(), 'Explicit reload adopts the latest revision and values.')
                        second.close()
                        # Rotate only the owned server token to exercise stale-CSRF UI recovery.
                        current_cookie = next(cookie for cookie in context.cookies() if cookie['name'].startswith('WESESSID_'))
                        session_file = state / 'runtime/includes/cache/sessions' / ('sess_' + current_cookie['value'])
                        serialized, replacements = re.subn(r'csrf_token\|s:\d+:"[^"]*";', 'csrf_token|s:64:"' + 'c' * 64 + '";', session_file.read_text())
                        check(replacements == 1, 'Owned session fixture contains one server CSRF token.')
                        session_file.write_text(serialized)
                        before_csrf = xml.read_text()
                        page.locator('[name=show_tool_downloads]').uncheck()
                        page.locator('#save').click()
                        expect(page.locator('#status')).to_have_text('Invalid CSRF token.')
                        expect(page.locator('#save')).to_be_enabled()
                        check(xml.read_text() == before_csrf and not page.locator('[name=show_tool_downloads]').is_checked(), 'Stale CSRF refresh preserves edits and never retries a rejected write.')
                        page.locator('#save').click()
                        expect(page.locator('#status')).to_have_text('Download settings saved.')
                        check('<show_tool_downloads>0</show_tool_downloads>' in xml.read_text(), 'Only an explicit second save uses the refreshed CSRF token.')
                        if args.screenshots:
                            args.screenshots.mkdir(parents=True, exist_ok=True)
                            page.screenshot(path=str(args.screenshots / 'native-desktop.png'), full_page=True)
                        page.set_viewport_size({'width': 375, 'height': 812})
                        if args.screenshots:
                            page.screenshot(path=str(args.screenshots / 'native-mobile.png'), full_page=True)
                        check(page.evaluate('document.documentElement.scrollWidth <= innerWidth'), 'Mobile layout fits the viewport without horizontal scrolling.')
                        check(not errors, 'The native page has no browser execution errors.')
                    finally:
                        context.close()
                    # Actual Chromium process restart, retaining its private profile/cookies.
                    context = launch()
                    try:
                        page = context.pages[0]
                        page.goto(origin)
                        expect(page.locator('#settings-form')).to_be_visible()
                        check(page.locator('#account-name').inner_text() == 'Owner', 'Native login survives an actual browser process restart.')
                        cookie = next(cookie for cookie in context.cookies() if cookie['name'].startswith('WESESSID_'))
                        session_file = state / 'runtime/includes/cache/sessions' / ('sess_' + cookie['value'])
                        serialized = session_file.read_text()
                        session_file.write_text(re.sub(r'admincp_verified_at\|i:\d+;', f'admincp_verified_at|i:{int(time.time()) - 7200};', serialized))
                        page.reload()
                        expect(page.locator('#reauthenticate')).to_be_visible()
                        check(page.locator('#settings-form').is_hidden(), 'Expired elevation hides the editing form after server denial.')
                        page.locator('#reauthenticate').click()
                        page.get_by_label('Account name', exact=True).fill('Owner')
                        page.get_by_label('Password', exact=True).fill('Synthetic9')
                        page.locator('#sign-in').click()
                        expect(page.locator('#settings-form')).to_be_visible()
                        check(page.locator('#account-name').inner_text() == 'Owner', 'Fresh password login restores owner administration.')
                        cookie = next(cookie for cookie in context.cookies() if cookie['name'].startswith('WESESSID_'))
                        session_file = state / 'runtime/includes/cache/sessions' / ('sess_' + cookie['value'])
                        serialized = session_file.read_text()
                        session_file.write_text(re.sub(r'(?<![A-Za-z_])timeout\|i:\d+;', f'timeout|i:{int(time.time()) - 7200};', serialized))
                        before = xml.read_text()
                        page.locator('[name=show_tool_downloads]').uncheck()
                        page.locator('#save').click()
                        expect(page.locator('#login-panel')).to_be_visible()
                        check(xml.read_text() == before, 'Expired session cannot save and the UI returns to login without retrying the mutation.')
                        page.get_by_label('Account name', exact=True).fill('Owner')
                        page.get_by_label('Password', exact=True).fill('Synthetic9')
                        page.locator('#sign-in').click()
                        expect(page.locator('#settings-form')).to_be_visible()
                        replay = next(cookie for cookie in context.cookies() if cookie['name'].startswith('WESESSID_'))
                        page.locator('#sign-out').click()
                        expect(page.locator('#login-panel')).to_be_visible()
                        expect(page.locator('#sign-in')).to_be_enabled()
                        check(page.locator('#settings-form').is_hidden(), 'Guarded native logout returns to the anonymous form.')
                        replay_context = playwright.request.new_context()
                        response = replay_context.get(origin + '/api/v1/admin/download-settings', headers={'Cookie': replay['name'] + '=' + replay['value']})
                        check(response.status == 401, 'Replaying the destroyed browser cookie cannot restore administration.')
                        replay_context.dispose()
                        for user in ['Viewer', 'Staff']:
                            page.get_by_label('Account name', exact=True).fill(user)
                            page.get_by_label('Password', exact=True).fill('Synthetic9')
                            page.locator('#sign-in').click()
                            expect(page.locator('#account-name')).to_have_text(user)
                            expect(page.locator('#status')).to_contain_text('Owner access')
                            check(page.locator('#settings-form').is_hidden(), user + ' cannot view the settings form.')
                            session = context.request.get(origin + '/api/v1/session').json()['data']
                            response = context.request.put(origin + '/api/v1/admin/download-settings', data={}, headers={'X-CSRF-Token': session['csrf_token']})
                            check(response.status == 403 and xml.read_text() == before, user + ' cannot bypass the UI to write settings.')
                            page.locator('#sign-out').click()
                            expect(page.locator('#login-panel')).to_be_visible()
                            expect(page.locator('#sign-in')).to_be_enabled()
                        # Recovery uses the actual production forms and the same API authority.
                        api_context = context.request
                        csrf = api_context.get(origin + '/api/v1/session').json()['data']['csrf_token']
                        headers = {'X-CSRF-Token': csrf}
                        check(api_context.get(origin + '/api/v1/recovery/options').json()['data'] == {'enabled': True}, 'Explicit recovery composition is available.')
                        check(api_context.get(origin + '/api/v1/recovery/complete').status == 405, 'GET cannot complete account recovery.')
                        check(api_context.post(origin + '/api/v1/recovery/request', data={'email': 'owner@example.test'}).status == 419, 'Anonymous recovery still requires CSRF.')
                        known = api_context.post(origin + '/api/v1/recovery/request', data={'email': 'owner@example.test'}, headers=headers)
                        unknown = api_context.post(origin + '/api/v1/recovery/request', data={'email': 'missing@example.test'}, headers=headers)
                        check(known.status == unknown.status == 202 and known.json() == unknown.json(), 'Known and unknown addresses have the same recovery response.')
                        outbox = json.loads((state / 'outbox.json').read_text())
                        link = urlsplit(outbox[-1]['variables']['{LINK}'])
                        secret = parse_qs(link.fragment)
                        check(not link.query and len(outbox) == 1 and outbox[0]['address'] == 'owner@example.test', 'Only the account address receives the token, in a fragment-only link.')
                        body = {'user_id': secret['recover'][0], 'token': secret['token'][0], 'password': 'Updated9', 'confirmation': 'Updated9'}
                        wrong = dict(body, token='R' + '0' * 32)
                        check(api_context.post(origin + '/api/v1/recovery/complete', data=wrong, headers=headers).status == 400, 'A wrong recovery token is refused.')
                        check(api_context.post(origin + '/api/v1/recovery/complete', data=dict(body, password='x' * 20, confirmation='x' * 20), headers=headers).status == 422, 'Recovery keeps the reviewed password length policy.')
                        check(api_context.post(origin + '/api/v1/recovery/complete', data=dict(body, password='0e1', confirmation='0e2'), headers=headers).status == 422, 'Native password confirmation compares exact strings.')
                        with closing(sqlite3.connect(state / 'accounts.sqlite')) as database, database:
                            database.execute("CREATE TRIGGER FailRecovery BEFORE UPDATE OF Password ON Accounts BEGIN SELECT RAISE(ABORT, 'synthetic write failure'); END")
                        failed = api_context.post(origin + '/api/v1/recovery/complete', data=body, headers=headers)
                        with closing(sqlite3.connect(state / 'accounts.sqlite')) as database, database:
                            check(failed.status == 500 and database.execute('SELECT COUNT(*) FROM Requests').fetchone()[0] == 1 and database.execute('SELECT Password FROM Accounts WHERE Identity=7').fetchone()[0] == 'Synthetic9', 'Failed native password write rolls back token consumption and credentials.')
                            database.execute('DROP TRIGGER FailRecovery')
                        completed = api_context.post(origin + '/api/v1/recovery/complete', data=body, headers=headers)
                        check(completed.status == 200 and completed.json()['data']['csrf_token'] != csrf, 'Atomic recovery succeeds and renews the current browser session/CSRF.')
                        headers = {'X-CSRF-Token': completed.json()['data']['csrf_token']}
                        with closing(sqlite3.connect(state / 'accounts.sqlite')) as database, database:
                            check(database.execute('SELECT COUNT(*) FROM Requests').fetchone()[0] == 0 and database.execute('SELECT Password FROM Accounts WHERE Identity=7').fetchone()[0] == 'Updated9', 'Successful recovery consumes the token with the password update.')
                        check(api_context.post(origin + '/api/v1/recovery/complete', data=body, headers=headers).status == 400, 'A consumed recovery token cannot be replayed with fresh CSRF.')
                        signed_in = api_context.post(origin + '/api/v1/login', data={'username': 'Owner', 'password': 'Updated9'}, headers=headers)
                        check(signed_in.status == 200, 'The changed password works through the real draft-backed login route.')
                        headers = {'X-CSRF-Token': signed_in.json()['data']['csrf_token']}
                        check(api_context.post(origin + '/api/v1/recovery/request', data={'email': 'owner@example.test'}, headers=headers).status == 202, 'A later recovery issues a new request.')
                        last = parse_qs(urlsplit(json.loads((state / 'outbox.json').read_text())[-1]['variables']['{LINK}']).fragment)
                        with closing(sqlite3.connect(state / 'accounts.sqlite')) as database, database:
                            database.execute('UPDATE Requests SET request_date=?', [int(time.time()) - 7200])
                        expired = dict(body, user_id=last['recover'][0], token=last['token'][0])
                        check(api_context.post(origin + '/api/v1/recovery/complete', data=expired, headers=headers).status == 400, 'Expired native recovery is refused.')
                        with closing(sqlite3.connect(state / 'accounts.sqlite')) as database, database:
                            check(database.execute('SELECT COUNT(*) FROM Requests').fetchone()[0] == 0, 'Expired recovery removes only its matching pending token.')
                        api_context.post(origin + '/api/v1/logout', data={}, headers=headers)
                        headers = {'X-CSRF-Token': api_context.get(origin + '/api/v1/session').json()['data']['csrf_token']}
                        limited = api_context.post(origin + '/api/v1/recovery/request', data={'email': 'owner@example.test'}, headers=headers)
                        check(limited.status == 429 and int(limited.headers.get('retry-after', '0')) > 0, 'Recovery request throttling persists across session reset.')
                        recovery_config = state / 'config/modules/forgotpassword.xml'
                        recovery_config.write_text('<settings><active>0</active></settings>')
                        check(api_context.get(origin + '/api/v1/recovery/options').json()['data'] == {'enabled': False} and api_context.post(origin + '/api/v1/recovery/request', data={'email': 'owner@example.test'}, headers=headers).status == 403, 'Disabled recovery does not invoke delivery.')
                        page.reload()
                        expect(page.locator('#sign-in')).to_be_enabled()
                        check(page.locator('#open-recovery').is_hidden() and page.locator('#recovery-panel').is_hidden(), 'Disabled recovery hides browser controls.')
                        recovery_config.write_text('<settings><active>1</active></settings>')
                        # Reset only this owned fixture's durable budgets between API and form scenarios.
                        for budget in (state / 'runtime/rate-limits').glob('*'):
                            if budget.is_file():
                                budget.unlink()
                        page.reload()
                        expect(page.locator('#open-recovery')).to_be_visible()
                        page.locator('#open-recovery').click()
                        expect(page.locator('#recovery-request-form')).to_be_visible()
                        page.get_by_label('Account email', exact=True).fill('owner@example.test')
                        page.get_by_role('button', name='Send recovery link', exact=True).click()
                        expect(page.locator('#status')).to_contain_text('If the address matches')
                        check(page.locator('#recovery-email').input_value() == '', 'Browser request clears email and displays the uniform response.')
                        recovery_url = json.loads((state / 'outbox.json').read_text())[-1]['variables']['{LINK}']
                        observed = []
                        page.on('request', lambda req: observed.append((req.url, req.method)))
                        page.goto(recovery_url)
                        expect(page.locator('#recovery-complete-form')).to_be_visible()
                        check(page.url == origin + '/', 'Browser removes recovery fragment from its current history entry.')
                        with closing(sqlite3.connect(state / 'accounts.sqlite')) as database, database:
                            check(database.execute('SELECT Password FROM Accounts WHERE Identity=7').fetchone()[0] == 'Updated9', 'Opening recovery never changes credentials.')
                        check(not any('/recovery/complete' in url for url, method in observed), 'Opening recovery does not submit a reset.')
                        page.get_by_label('New password', exact=True).fill('Browser9')
                        page.get_by_label('Confirm new password', exact=True).fill('Different9')
                        page.get_by_role('button', name='Update password', exact=True).click()
                        expect(page.locator('#status')).to_have_text('Passwords do not match.')
                        check(page.locator('#recovery-password').input_value() == '' and page.locator('#recovery-confirmation').input_value() == '', 'Browser clears both passwords after rejection.')
                        page.get_by_label('New password', exact=True).fill('Browser9')
                        page.get_by_label('Confirm new password', exact=True).fill('Browser9')
                        page.get_by_role('button', name='Update password', exact=True).click()
                        expect(page.locator('#status')).to_have_text('Password updated. Sign in with your new password.')
                        check(page.locator('#login-panel').is_visible() and page.locator('#account-panel').is_hidden(), 'Successful browser recovery returns to anonymous login.')
                        check(all('token=' not in url and 'recover=' not in url for url, method in observed), 'Recovery credentials never enter browser request URLs.')
                        page.get_by_label('Account name', exact=True).fill('Owner')
                        page.get_by_label('Password', exact=True).fill('Browser9')
                        page.locator('#sign-in').click()
                        expect(page.locator('#settings-form')).to_be_visible()
                        check(page.locator('#account-name').inner_text() == 'Owner', 'Recovered password signs in through the real browser and draft-backed account reader.')
                        page.locator('#sign-out').click()
                        expect(page.locator('#sign-in')).to_be_enabled()
                        page.goto(origin + '/#recover=7&token=invalid')
                        expect(page.locator('#status')).to_contain_text('Recovery link is invalid')
                        check(page.url == origin + '/' and page.locator('#recovery-panel').is_hidden(), 'Malformed browser link is scrubbed and does not expose reset.')
                    finally:
                        context.close()
                    # Operational rehearsal is limited to this owned candidate and private files.
                    # Never restore account data: metadata recovery cannot undo credential changes.
                    settings_before_restart = xml.read_bytes()
                    configuration_before_restart = configuration.read_bytes()
                    audit_before_restart = (state / 'audit.log').read_bytes()
                    stop_server(server)
                    server = start_server(log)
                    check(request()[0] == 200, 'A fresh PHP server process boots the same clean candidate.')
                    check(xml.read_bytes() == settings_before_restart
                          and configuration.read_bytes() == configuration_before_restart
                          and (state / 'audit.log').read_bytes() == audit_before_restart,
                          'Restart preserves settings, activated configuration and existing audit bytes.')
                    composition_backup = bootstrap.read_bytes()
                    try:
                        bootstrap.write_text('<?php throw new RuntimeException("Recovery-private-secret9");')
                        stop_server(server)
                        server = start_server(log)
                        code, body, _ = request('/api/v1/admin/download-settings')
                        check(code == 503 and 'Recovery-private-secret9' not in body and str(package) not in body,
                              'Broken private composition fails closed after restart without exposing diagnostics.')
                        check(xml.read_bytes() == settings_before_restart
                              and configuration.read_bytes() == configuration_before_restart,
                              'Failed composition cannot rewrite settings or activated configuration.')
                    finally:
                        bootstrap.write_bytes(composition_backup)
                    stop_server(server)
                    server = start_server(log)
                    check(request()[0] == 200 and request('/api/v1/admin/download-settings')[0] == 401,
                          'Restored private composition recovers service without granting anonymous administration.')
                    context = launch()
                    try:
                        page = context.pages[0]
                        page.goto(origin)
                        expect(page.locator('#sign-in')).to_be_enabled()
                        page.get_by_label('Account name', exact=True).fill('Owner')
                        page.get_by_label('Password', exact=True).fill('Browser9')
                        page.locator('#sign-in').click()
                        expect(page.locator('#settings-form')).to_be_visible()
                        check(page.locator('#account-name').inner_text() == 'Owner'
                              and xml.read_bytes() == settings_before_restart,
                              'Recovered credentials and persisted settings remain usable after server restart and composition recovery.')
                        page.locator('#sign-out').click()
                        expect(page.locator('#sign-in')).to_be_enabled()
                    finally:
                        context.close()
                print(f'PASS: {checks} native entry/browser checks. Activated-draft provider, owned clean package, SQLite, files and loopback only; SQL Server integration remains unrun.')
            finally:
                stop_server(server)


if __name__ == '__main__':
    main()
