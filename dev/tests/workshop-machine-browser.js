'use strict';
/** Inert PHP fixture in an isolated Chrome profile. No live CMS, SQL, or HTTP. */
const fs = require('fs'), path = require('path'), os = require('os');
const {spawn, execFileSync} = require('child_process');
const root = path.resolve(__dirname, '../..');
const profile = fs.mkdtempSync(path.join(os.tmpdir(), 'workshop-machine-'));
const pause = ms => new Promise(resolve => setTimeout(resolve, ms));
let chrome, ws, checks = 0;
function check(ok, label) { if (!ok) throw new Error(label); checks++; }
(async () => {
    try {
        let html = execFileSync('C:/xampp/php/php.exe', [path.join(root, 'dev/tests/workshop-page.php'), '--preview', 'ready'], {encoding: 'utf8'});
        html = html.replace('</head>', '<style>:root{--gb-bg:#080d1a;--gb-panel:#0e172a;--gb-panel-2:#152235;--gb-text:#f8fafc;--gb-muted:#94a3b8;--gb-line:#304155;--gb-cyan:#38bdf8;--theme-frame-glow:#38bdf82e}body{color:var(--gb-text)}*{box-sizing:border-box}</style></head>');
        chrome = spawn(process.env.CHROME_PATH || 'C:/Program Files/Google/Chrome/Application/chrome.exe',
            ['--headless=new', '--disable-gpu', '--no-first-run', '--no-default-browser-check', '--remote-debugging-port=0', '--user-data-dir=' + profile, 'about:blank'], {stdio: 'ignore'});
        const portFile = path.join(profile, 'DevToolsActivePort');
        for (let i = 0; i < 100 && !fs.existsSync(portFile); i++) await pause(100);
        check(fs.existsSync(portFile), 'Isolated Chrome started.');
        const port = fs.readFileSync(portFile, 'utf8').split('\n')[0];
        const targets = await (await fetch('http://127.0.0.1:' + port + '/json/list')).json();
        ws = new WebSocket(targets.find(target => target.type === 'page').webSocketDebuggerUrl);
        await new Promise((resolve, reject) => { ws.onopen = resolve; ws.onerror = reject; });
        let id = 0; const pending = new Map();
        ws.onmessage = event => { const message = JSON.parse(event.data); if (pending.has(message.id)) { const task = pending.get(message.id); pending.delete(message.id); message.error ? task.reject(new Error(JSON.stringify(message.error))) : task.resolve(message.result); } };
        const cdp = (method, params = {}) => new Promise((resolve, reject) => { const key = ++id; pending.set(key, {resolve, reject}); ws.send(JSON.stringify({id: key, method, params})); });
        const evaluate = async expression => { const result = await cdp('Runtime.evaluate', {expression, returnByValue: true}); if (result.exceptionDetails) throw new Error(JSON.stringify(result.exceptionDetails)); return result.result.value; };
        await cdp('Page.enable');
        await cdp('Page.navigate', {url: 'data:text/html;base64,' + Buffer.from(html).toString('base64')});
        for (let i = 0; i < 100; i++) { if (await evaluate('document.readyState === "complete" && !!document.querySelector("[data-workshop-form]")')) break; await pause(50); }
        for (const width of [1440, 1024, 390]) {
            await cdp('Emulation.setDeviceMetricsOverride', {width, height: 1000, deviceScaleFactor: 1, mobile: false});
            await pause(100);
            const layout = await evaluate(`(() => {
                const rect = selector => {const r=document.querySelector(selector).getBoundingClientRect();return {x:r.x,y:r.y,right:r.right,width:r.width};};
                return {settings:rect('.workshop-machine-settings'),chamber:rect('.workshop-bench-main'),result:rect('.workshop-machine-result'),overflow:document.documentElement.scrollWidth>innerWidth};
            })()`);
            check(!layout.overflow, 'No horizontal page overflow at ' + width + 'px.');
            if (width === 1440) check(layout.settings.x < layout.chamber.x && layout.chamber.x < layout.result.x, 'Desktop displays selector, machine inventory and result left-to-right.');
            if (width === 1024) check(layout.result.y < layout.chamber.y, 'Tablet keeps the result preview above the inventory.');
            if (width === 390) check(layout.settings.y < layout.result.y && layout.result.y < layout.chamber.y, 'Mobile stacks selector, preview and machine inventory.');
            const shot = await cdp('Page.captureScreenshot', {format: 'png', captureBeyondViewport: true});
            fs.writeFileSync(path.join(os.tmpdir(), 'workshop-machine-' + width + '.png'), Buffer.from(shot.data, 'base64'));
        }
        check(await evaluate(`document.querySelector('[data-workshop-mix-selector]').form.id === 'workshop-recipe-navigation' && document.querySelector('[data-workshop-mix-selector]').form.method === 'get'`), 'Mix dropdown belongs to the GET navigation form, not crafting.');
        check(await evaluate(`(() => {const input=document.querySelector('input[name="slots[]"]:not(:disabled)');input.checked=true;input.dispatchEvent(new Event('change',{bubbles:true}));return document.querySelector('[data-workshop-count]').textContent==='1' && document.querySelectorAll('[data-workshop-staged] [data-workshop-stage-item]').length===1;})()`), 'Real browser selection places an item into the machine tray.');
        check(await evaluate(`(() => {document.querySelector('[data-workshop-staged] [data-workshop-remove]').click();return document.querySelector('[data-workshop-count]').textContent==='0' && !document.querySelector('[data-workshop-stage-empty]').hidden;})()`), 'Removing a staged item restores the empty machine state.');
        console.log('PASS: ' + checks + ' Chaos Machine browser checks at desktop, tablet and mobile sizes. Inert synthetic fixture only.');
    } finally {
        if (ws) ws.close();
        if (chrome && !chrome.killed) chrome.kill();
        await pause(500);
        fs.rmSync(profile, {recursive: true, force: true, maxRetries: 5, retryDelay: 200});
    }
})().catch(error => { console.error(error.stack); process.exitCode = 1; });