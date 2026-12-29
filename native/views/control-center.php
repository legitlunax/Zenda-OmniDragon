<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="color-scheme" content="dark">
    <title>Download library · OmniDragon CMS</title>
    <link rel="stylesheet" href="/assets/cms.css">
    <script src="/assets/cms.js" defer></script>
</head>
<body>
    <a class="skip" href="#workspace">Skip to workspace</a>
    <header class="topbar">
        <a class="brand" href="/" aria-label="OmniDragon CMS home"><span class="mark" aria-hidden="true">OD</span><span>OmniDragon <strong>CMS</strong></span></a>
        <span class="edition">Control Center</span>
    </header>
    <main id="workspace" tabindex="-1">
        <section class="intro">
            <p class="eyebrow">Website administration</p>
            <h1>Your download library.<br><span>Your rules.</span></h1>
            <p>Choose which downloads your community can see. Keep clients, patches and tools easy to find.</p>
            <div class="intro-note"><span class="dot" aria-hidden="true"></span>Visibility settings for your website</div>
        </section>
        <section class="panel" aria-label="Download library workspace">
            <div class="panel-heading"><span class="eyebrow">Download library</span><span id="connection" class="badge">Connecting</span></div>
            <p id="status" role="status" aria-live="polite" tabindex="-1">Connecting to your website…</p>
            <noscript><p>Enable JavaScript to sign in and manage your download library.</p></noscript>
            <section id="login-panel">
                <h2>Welcome back</h2>
                <p class="muted">Sign in with your game account. Website Owner access is required to change these settings.</p>
                <form id="login-form" method="post" action="/api/v1/login">
                    <label for="username">Account name</label>
                    <input id="username" name="username" type="text" autocomplete="username" required spellcheck="false" autocapitalize="none">
                    <label for="password">Password</label>
                    <input id="password" name="password" type="password" autocomplete="current-password" required>
                    <button type="submit" id="sign-in" disabled>Sign in</button>
                </form>
                <button id="open-recovery" class="quiet" type="button" hidden>Forgot your password?</button>
            </section>
            <section id="recovery-panel" hidden aria-labelledby="recovery-heading">
                <h2 id="recovery-heading">Recover your account</h2>
                <p class="muted">Request a one-time link using your account email. Recovery does not sign you in.</p>
                <form id="recovery-request-form" method="post" action="/api/v1/recovery/request">
                    <label for="recovery-email">Account email</label>
                    <input id="recovery-email" name="email" type="email" autocomplete="email" maxlength="254" required>
                    <button type="submit">Send recovery link</button>
                </form>
                <form id="recovery-complete-form" method="post" action="/api/v1/recovery/complete" hidden>
                    <p class="hint">Choose a new password that meets your server's account password policy. This link can be used once.</p>
                    <label for="recovery-password">New password</label>
                    <input id="recovery-password" name="password" type="password" autocomplete="new-password" required>
                    <label for="recovery-confirmation">Confirm new password</label>
                    <input id="recovery-confirmation" name="confirmation" type="password" autocomplete="new-password" required>
                    <button type="submit">Update password</button>
                </form>
                <button id="cancel-recovery" class="quiet" type="button">Back to sign in</button>
            </section>
            <section id="account-panel" hidden>
                <div class="account"><div><span class="muted">Signed in as</span><strong id="account-name"></strong></div><button id="sign-out" class="quiet" type="button">Sign out</button></div>
                <form id="settings-form" method="post" action="/api/v1/admin/download-settings" hidden>
                    <fieldset id="settings-fields" disabled>
                        <legend>Download visibility</legend>
                        <label class="option"><span><strong>Download library</strong><small>Make the downloads page available.</small></span><input name="active" type="checkbox"></label>
                        <label class="option"><span><strong>Game clients</strong><small>Full game downloads for new players.</small></span><input name="show_client_downloads" type="checkbox"></label>
                        <label class="option"><span><strong>Patches</strong><small>Updates for existing installations.</small></span><input name="show_patch_downloads" type="checkbox"></label>
                        <label class="option"><span><strong>Tools</strong><small>Utilities for your community.</small></span><input name="show_tool_downloads" type="checkbox"></label>
                        <label class="option"><span><strong>Android packages</strong><small>APK downloads for supported clients.</small></span><input name="show_apk_downloads" type="checkbox"></label>
                    </fieldset>
                    <div class="actions"><button id="save" type="submit">Save changes</button><button id="reload" class="quiet" type="button">Reload settings</button></div>
                    <p class="hint">Reloading replaces any unsaved changes with the latest saved settings.</p>
                </form>
                <button id="reauthenticate" class="quiet" type="button" hidden>Sign in again</button>
            </section>
            <button id="reconnect" class="quiet" type="button" hidden>Reconnect</button>
        </section>
    </main>
    <footer>OmniDragon CMS <span>Built for your community.</span></footer>
</body>
</html>
