'use strict';
// Runs the actual workspace script against synthetic DOM/history/transport only.
const fs = require('node:fs');
const vm = require('node:vm');
const assert = require('node:assert/strict');
const source = fs.readFileSync(require('node:path').join(__dirname, '../../admincp/js/omnidragon-editor.js'), 'utf8');
let checks = 0;
function check(value, label) { assert.ok(value, label); checks++; }
function fixture(query = '', extraNames = []) {
    let document;
    function element(tag = 'div') {
        return {tag, children: [], listeners: {}, attributes: {}, textContent: '', hidden: false, disabled: false, value: '', dataset: {}, style: {}, title: '', className: '',
            // A browser always delivers an event to a click listener.
            addEventListener(name, callback) { this.listeners[name] = function (event) { return callback(event || {preventDefault() {}, stopPropagation() {}}); }; },
            appendChild(node) { this.children.push(node); return node; },
            append(...nodes) { this.children.push(...nodes); },
            replaceChildren() { this.children = []; this.textContent = ''; },
            setAttribute(key, value) { this.attributes[key] = value; },
            querySelectorAll() { return this.children.filter(node => node.tag === 'button'); },
            focus() { document.activeElement = this; }
        };
    }
    const names = ['search','results','characters','detail','status','more','previous','retry','refresh','account','overview','page','capabilities','capability-retry'].concat(extraNames);
    const nodes = Object.fromEntries(names.map(name => [name, element()]));
    nodes.refresh.disabled = true;
    nodes.search.elements = {kind: {value: 'account'}, q: {value: ''}};
    const root = element(); root.dataset = {api: '/api/'};
    root.querySelector = selector => nodes[selector.slice(17, -1)];
    document = {querySelectorAll: () => [root], createElement: element, activeElement: null};
    const pending = [], events = {}, historyCalls = [], timers = new Map();
    let timerId = 0;
    const location = {href: 'https://fixture.invalid/admincp/?module=players&keep=1' + query};
    const window = {document, location,
        setTimeout(callback) { const id = ++timerId; timers.set(id, callback); return id; },
        clearTimeout(id) { timers.delete(id); },
        history: {pushState(state, title, url) { historyCalls.push(url); location.href = url; }},
        addEventListener(name, callback) { events[name] = callback; },
        fetch(url, options) { return new Promise(resolve => pending.push({url, options, resolve})); }
    };
    vm.runInNewContext(source, {window, document, URL, URLSearchParams, AbortController});
    async function respond(index, data, ok = true) {
        pending[index].resolve({ok, json: async () => ok ? {data} : {error: {message: data}}});
        for (let i = 0; i < 12; i++) await Promise.resolve();
    }
    return {nodes, root, pending, events, location, historyCalls, respond, document, timers};
}
(async function () {
    const f = fixture();
    check(f.pending.length === 1 && f.pending[0].url.includes('capabilities'), 'Independent capability request starts.');
    f.nodes.search.elements.q.value = 'A';
    f.nodes.search.listeners.submit({preventDefault() {}});
    check(!f.pending[0].options.signal.aborted, 'Search does not cancel capability banner.');
    await f.respond(0, {mode: 'read-only', character_read: {reason: 'Mappings unavailable'}});
    check(f.nodes.capabilities.textContent.includes('Mappings unavailable'), 'Mapping reason is visible.');
    await f.respond(1, {rows: [{account: 'Alpha'}, {account: 'Beta'}], has_more: true});
    check(f.nodes.results.children.length === 2 && !f.nodes.more.hidden && f.nodes.previous.hidden, 'Search results and first page controls render.');
    f.nodes.results.children[0].focus();
    f.nodes.results.listeners.keydown({key: 'ArrowDown', preventDefault() {}});
    check(f.document.activeElement === f.nodes.results.children[1], 'Arrow key moves result focus.');
    f.nodes.results.children[0].listeners.click();
    check(new URL(f.location.href).searchParams.get('ze_account') === 'Alpha', 'Account selection is persisted in URL.');
    await f.respond(2, {account: 'Alpha', characters: [{name: '<Hero>', level: '9007199254740993'}], overview: {exists: true, fields: {email: '<email>'}, connection: {state: 'unknown', reason: 'Missing evidence'}}});
    check(f.nodes.overview.children[1].textContent === '<email>' && f.nodes.overview.children[5].textContent === 'unknown', 'Account overview uses text and preserves unknown status.');
    check(f.nodes.characters.children[0].textContent === '<Hero>', 'Player names use text rather than HTML.');
    f.nodes.characters.children[0].listeners.click();
    await f.respond(3, {account: 'Alpha', character: {name: '<Hero>', class: '50', class_name: 'Duel Master', level: '9007199254740993'}});
    check(f.nodes.detail.children[3].textContent === 'Duel Master (50)', 'Character roster shows the class name beside the class code.');
    check(f.nodes.detail.children[5].textContent === '9007199254740993', 'Large decimal text remains exact.');
    check(f.nodes.characters.children[0].attributes['aria-current'] === 'true', 'Active character is announced.');
    check(new URL(f.location.href).searchParams.get('keep') === '1' && new URL(f.location.href).searchParams.get('ze_name') === '<Hero>', 'Selection retains unrelated URL parameters.');
    f.nodes.more.listeners.click();
    await f.respond(4, {rows: [], has_more: false});
    check(!f.nodes.previous.hidden && f.nodes.more.hidden && f.nodes.page.textContent === 'Page 2', 'Empty later page retains previous navigation.');
    check(!new URL(f.location.href).searchParams.has('ze_account') && f.nodes.detail.children.length === 0 && f.nodes.overview.children.length === 0, 'New search clears prior selection, overview and details.');
    f.nodes.previous.listeners.click();
    await f.respond(5, 'Read unavailable', false);
    check(!f.nodes.retry.hidden && f.root.attributes['aria-busy'] === 'false', 'Read failure offers retry and clears busy state.');
    f.nodes.retry.listeners.click();
    await f.respond(6, {rows: [{account: 'Beta'}], has_more: false});
    check(f.nodes.retry.hidden && f.nodes.results.children[0].textContent === 'Beta', 'Retry repeats failed read.');
    f.location.href = 'https://fixture.invalid/admincp/?module=players&ze_account=Beta&ze_name=Other';
    f.events.popstate();
    await f.respond(7, {account: 'Beta', characters: []});
    check(f.nodes.detail.children[0].textContent.includes('not returned'), 'Missing deep-linked character does not display stale details.');
    f.location.href = 'https://fixture.invalid/admincp/?module=players'; f.events.popstate();
    check(f.nodes.account.textContent === 'No account selected' && f.nodes.characters.children.length === 0, 'Back to initial URL clears the target.');
    const legacy = fixture('&account=Alpha&name=Hero');
    check(legacy.pending[1].url.includes('account=Alpha'), 'Legacy account deep link is restored.');
    check(legacy.historyCalls.length === 0, 'Restoration does not rewrite legacy URLs.');
    legacy.events.pagehide();
    check(legacy.pending.every(request => request.options.signal.aborted), 'Page exit cancels all reads.');
    const r = fixture();
    check(r.nodes.refresh.disabled, 'Refresh starts disabled without a selection.');
    r.nodes.refresh.listeners.click();
    check(r.pending.length === 1, 'Refresh without selection does not issue a request.');
    r.location.href += '&ze_account=Alpha&ze_name=Hero'; r.events.popstate();
    const overview = {exists: true, fields: {username: 'Alpha'}, connection: {state: 'offline', reason: 'Observation only'}};
    const snapshot = {account: 'Alpha', overview, characters: [{name: 'Hero', level: '42'}]};
    await r.respond(1, snapshot);
    check(!r.nodes.refresh.disabled && r.nodes.detail.children[3].textContent === '42', 'Loaded account enables refresh with character selection.');
    const before = r.historyCalls.length;
    r.nodes.refresh.listeners.click();
    check(r.nodes.refresh.disabled && r.nodes.overview.children.length === 0 && r.nodes.detail.children.length === 0, 'Refresh removes stale observations and details while busy.');
    r.nodes.refresh.listeners.click();
    check(r.pending.length === 3 && r.historyCalls.length === before, 'Busy refresh is ignored and refresh never adds history.');
    await r.respond(2, Object.assign({}, snapshot, {characters: [{name: 'Hero', level: '43'}]}));
    check(r.nodes.characters.children.length === 1 && r.nodes.detail.children[3].textContent === '43' && r.nodes.characters.children[0].attributes['aria-current'] === 'true', 'Refresh replaces data and retains active character.');
    r.nodes.characters.children[0].listeners.click();
    await r.respond(3, {account: 'Alpha', character: {name: 'Hero', level: '44'}});
    r.nodes.refresh.listeners.click();
    await r.respond(4, 'Read unavailable', false);
    check(!r.nodes.refresh.disabled && !r.nodes.retry.hidden && r.nodes.overview.children.length === 0, 'Failed refresh exposes retry without stale status.');
    r.nodes.retry.listeners.click();
    await r.respond(5, Object.assign({}, snapshot, {characters: []}));
    check(r.nodes.detail.children[0].textContent.includes('not returned') && r.nodes.characters.children.length === 0, 'Refresh retry reports a removed selected character.');
    // Reject malformed collections before rendering, then retry the same account.
    r.nodes.refresh.listeners.click();
    await r.respond(6, Object.assign({}, snapshot, {characters: [{name: 'Hero'}, null]}));
    check(!r.nodes.retry.hidden && r.nodes.characters.children.length === 0, 'Invalid collection offers retry without partial rendering.');
    r.nodes.retry.listeners.click(); await r.respond(7, snapshot);
    check(r.nodes.characters.children.length === 1 && r.nodes.overview.children.length === 10, 'Account render retry does not duplicate character buttons or fields.');
    r.nodes.refresh.listeners.click();
    r.location.href = 'https://fixture.invalid/admincp/?module=players&ze_account=Beta'; r.events.popstate();
    await r.respond(9, {account: 'Beta', characters: []});
    await r.respond(8, snapshot);
    check(r.nodes.account.textContent === 'Beta' && r.nodes.overview.children.length === 0, 'Late refresh response cannot overwrite a different selected account.');
    r.nodes.refresh.listeners.click();
    r.location.href = 'https://fixture.invalid/admincp/?module=players'; r.events.popstate();
    await r.respond(10, snapshot);
    check(r.nodes.refresh.disabled && r.nodes.account.textContent === 'No account selected' && r.nodes.overview.children.length === 0, 'Back to empty selection cancels refresh and keeps all details cleared.');
    const t = fixture('&ze_account=Alpha');
    await t.respond(0, {mode: 'read-only', character_read: {reason: 'Ready'}});
    check(t.timers.size === 1, 'Completed capability read releases its deadline independently.');
    t.timers.values().next().value();
    for (let i = 0; i < 20; i++) await Promise.resolve();
    check(t.nodes.status.textContent.includes('timed out') && !t.nodes.retry.hidden && !t.nodes.refresh.disabled && t.root.attributes['aria-busy'] === 'false', 'Timed-out account read clears busy state and offers retry/refresh.');
    check(t.pending[1].options.signal.aborted && t.timers.size === 0, 'Timeout aborts transport and releases its timer.');
    t.nodes.retry.listeners.click(); await t.respond(2, snapshot);
    await t.respond(1, {account: 'Stale', characters: []});
    check(t.nodes.account.textContent === 'Alpha' && t.nodes.retry.hidden && t.timers.size === 0, 'Retry succeeds and late timed-out response cannot render.');
    const d = fixture('&ze_account=Alpha');
    d.pending[1].resolve({ok: false, json: async () => ({error: {message: 'Account overview is temporarily unavailable.', request_id: '0123456789abcdef'}})});
    for (let i = 0; i < 20; i++) await Promise.resolve();
    check(d.nodes.status.textContent.includes('Reference: 0123456789abcdef') && !d.nodes.retry.hidden, 'Sanitized API error displays its diagnostic reference and retry action.');
    d.nodes.retry.listeners.click();
    d.pending[2].resolve({ok: true, json: async () => { throw new SyntaxError('private HTML response'); }});
    for (let i = 0; i < 20; i++) await Promise.resolve();
    check(d.nodes.status.textContent === 'Invalid server response. Please retry.' && d.root.attributes['aria-busy'] === 'false' && d.nodes.overview.children.length === 0, 'Malformed response produces generic retryable error without stale overview or parser details.');
    d.nodes.retry.listeners.click(); await d.respond(3, snapshot);
    check(d.nodes.account.textContent === 'Alpha' && d.nodes.retry.hidden, 'Retry recovers from malformed response.');
    d.events.pagehide();
    const c = fixture('&ze_account=Alpha');
    check(c.nodes['capability-retry'].disabled && c.nodes['capability-retry'].hidden, 'Capability retry is unavailable during initial check.');
    c.timers.values().next().value();
    for (let i = 0; i < 20; i++) await Promise.resolve();
    check(!c.nodes['capability-retry'].disabled && !c.nodes['capability-retry'].hidden && c.nodes.capabilities.textContent.includes('timed out'), 'Capability timeout exposes independent retry action.');
    check(!c.pending[1].options.signal.aborted && c.root.attributes['aria-busy'] === 'true', 'Capability timeout leaves pending navigation untouched.');
    const historyBeforeRetry = c.historyCalls.length;
    c.nodes['capability-retry'].listeners.click(); c.nodes['capability-retry'].listeners.click();
    check(c.pending.length === 3 && c.nodes['capability-retry'].disabled && !c.pending[1].options.signal.aborted, 'Repeated capability retry clicks do not duplicate requests or cancel account read.');
    await c.respond(1, snapshot);
    await c.respond(2, {mode: 'read-only', character_read: {reason: 'Ready'}});
    await c.respond(0, {mode: 'stale', character_read: {reason: 'Old'}});
    check(c.nodes.capabilities.textContent.includes('Ready') && c.nodes['capability-retry'].hidden && c.nodes.account.textContent === 'Alpha', 'Capability retry recovers without stale overwrite or losing account.');
    check(c.historyCalls.length === historyBeforeRetry && c.timers.size === 0, 'Capability retry neither rewrites URL nor leaks deadlines.');
    c.events.pagehide(); c.events.pageshow({persisted: true});
    check(c.pending.length === 5 && c.nodes['capability-retry'].disabled, 'History-cache restoration starts fresh independent reads.');
    await c.respond(3, {mode: 'read-only'});
    check(!c.nodes['capability-retry'].hidden && c.nodes.capabilities.textContent.includes('Invalid server response'), 'Malformed capability projection offers retry without raw renderer error.');
    c.nodes['capability-retry'].listeners.click();
    check(!c.pending[4].options.signal.aborted, 'Capability recovery remains independent after history-cache restoration.');
    c.events.pagehide();
    await c.respond(5, {mode: 'read-only', character_read: {reason: 'Too late'}});
    check(c.nodes['capability-retry'].disabled && !c.nodes.capabilities.textContent.includes('Too late') && c.timers.size === 0, 'Page exit cancels capability retry and suppresses late updates.');
    for (const payload of [
        {rows: [{account: 'Alpha'}, null], has_more: false},
        {rows: [{account: 'Alpha'}], has_more: 'false'},
        {rows: [{account: {private: 'data'}}], has_more: false}
    ]) {
        const bad = fixture('&ze_q=A');
        await bad.respond(1, payload);
        check(bad.nodes.results.children.length === 0 && bad.nodes.status.textContent === 'Invalid server response. Please retry.' && !bad.nodes.retry.hidden, 'Malformed search is rejected before any partial result renders.');
        bad.events.pagehide();
        check(bad.timers.size === 0, 'Malformed search cleanup releases all timers.');
    }
    for (const payload of [
        {account: 'Beta', characters: []},
        {account: 'Alpha', characters: [{name: 'Hero'}, null]},
        {account: 'Alpha', characters: [{name: 'Hero', level: 42}]},
        ...['Beta', '', '   '].map(username => ({account: 'Alpha', characters: [], overview: {exists: true, fields: {username}, connection: {state: 'unknown', reason: 'Missing'}}})),
        {account: 'Alpha', characters: [], overview: {exists: true, fields: {}, connection: {state: 'invalid', reason: 'Invalid'}}},
        {account: 'Alpha', characters: [], overview: {exists: true, fields: {email: {}}, connection: {state: 'unknown', reason: 'Missing'}}}
    ]) {
        const bad = fixture('&ze_account=Alpha');
        await bad.respond(1, payload);
        check(bad.nodes.account.textContent === 'No account selected' && bad.nodes.characters.children.length === 0 && bad.nodes.overview.children.length === 0 && bad.nodes.status.textContent === 'Invalid server response. Please retry.', 'Malformed or mismatched account is rejected before rendering.');
        bad.nodes.retry.listeners.click();
        await bad.respond(2, snapshot);
        check(bad.nodes.account.textContent === 'Alpha' && bad.nodes.retry.hidden, 'Validated account retry recovers.');
        bad.events.pagehide();
    }
    const overviewIdentity = fixture('&ze_account=Alpha');
    await overviewIdentity.respond(1, {account: 'alpha', characters: [], overview: {exists: true, fields: {username: 'ALPHA'}, connection: {state: 'unknown', reason: 'Missing'}}});
    check(overviewIdentity.nodes.account.textContent === 'alpha' && overviewIdentity.nodes.overview.children.some(node => node.textContent === 'ALPHA') && overviewIdentity.nodes.retry.hidden, 'Overview username accepts matching identity case-insensitively and preserves display text.');
    overviewIdentity.events.pagehide();
    check(overviewIdentity.timers.size === 0, 'Overview identity validation leaves no timers after exit.');
    const safe = fixture('&ze_account=Alpha&ze_name=Hero');
    await safe.respond(1, {account: 'Alpha', characters: [{name: 'Hero', level: '42', inventory: 'hidden'}], overview: {...overview, fields: {username: 'Alpha', password: 'hidden'}}});
    check(safe.nodes.detail.children.length === 4 && !safe.nodes.overview.children.some(node => node.textContent === 'hidden'), 'Detail and overview ignore unexpected fields even in valid payloads.');
    for (const payload of [
        {account: 'Beta', character: {name: 'Hero'}},
        {account: 'Alpha', character: {name: 'Other'}},
        {account: 'Alpha', character: {name: 'Hero', level: {private: 'data'}}}
    ]) {
        safe.nodes.characters.children[0].listeners.click();
        await safe.respond(safe.pending.length - 1, payload);
        check(safe.nodes.detail.children.length === 0 && safe.nodes.status.textContent === 'Invalid server response. Please retry.' && !safe.nodes.retry.hidden, 'Mismatched or malformed character cannot render.');
    }
    safe.nodes.retry.listeners.click();
    await safe.respond(safe.pending.length - 1, {account: 'alpha', character: {name: 'hero', level: '9007199254740993', password: 'hidden'}});
    check(safe.nodes.detail.children.length === 4 && safe.nodes.detail.children[3].textContent === '9007199254740993', 'Validated character retry accepts case-insensitive identity and preserves decimal precision without extra fields.');
    safe.events.pagehide();
    check(safe.timers.size === 0, 'Projection validation and retries leave no timers after exit.');
    const lifecycle = fixture('&ze_account=Alpha');
    lifecycle.nodes.retry.listeners.click();
    check(lifecycle.pending.length === 2 && lifecycle.nodes.retry.disabled, 'Navigation retry cannot run during initial load.');
    await lifecycle.respond(1, 'Read unavailable', false);
    check(!lifecycle.nodes.retry.hidden && !lifecycle.nodes.retry.disabled, 'Failed navigation enables retry.');
    const retryHistory = lifecycle.historyCalls.length;
    lifecycle.nodes.retry.listeners.click(); lifecycle.nodes.retry.listeners.click();
    check(lifecycle.pending.length === 3 && lifecycle.nodes.retry.disabled && lifecycle.nodes.retry.hidden, 'Repeated navigation retry clicks start only one request.');
    check(!lifecycle.pending[0].options.signal.aborted && lifecycle.historyCalls.length === retryHistory, 'Navigation retry preserves capability request and history.');
    await lifecycle.respond(2, snapshot);
    lifecycle.nodes.retry.listeners.click();
    check(lifecycle.pending.length === 3 && lifecycle.nodes.retry.disabled && lifecycle.nodes.account.textContent === 'Alpha', 'Successful retry remains inactive.');
    lifecycle.nodes.refresh.listeners.click();
    await lifecycle.respond(3, 'Read unavailable', false);
    lifecycle.location.href = 'https://fixture.invalid/admincp/?module=players'; lifecycle.events.popstate();
    lifecycle.nodes.retry.listeners.click();
    check(lifecycle.pending.length === 4 && lifecycle.nodes.retry.disabled && lifecycle.nodes.retry.hidden && lifecycle.nodes.account.textContent === 'No account selected', 'Returning to initial URL invalidates failed read retry.');
    lifecycle.location.href += '&ze_account=Beta'; lifecycle.events.popstate();
    await lifecycle.respond(4, 'Read unavailable', false);
    lifecycle.events.pagehide(); lifecycle.nodes.retry.listeners.click();
    check(lifecycle.pending.length === 5 && lifecycle.nodes.retry.disabled && lifecycle.nodes.retry.hidden && lifecycle.timers.size === 0, 'Page exit invalidates failed navigation retry and releases timers.');
    lifecycle.events.pageshow({persisted: true});
    check(lifecycle.pending.length === 7 && lifecycle.nodes.retry.disabled, 'History-cache restoration starts fresh reads with retry inactive.');
    await lifecycle.respond(5, {mode: 'read-only', character_read: {reason: 'Ready'}});
    await lifecycle.respond(6, 'Read unavailable', false);
    lifecycle.nodes.retry.listeners.click(); lifecycle.nodes.retry.listeners.click();
    check(lifecycle.pending.length === 8, 'Fresh restored failure supports one retry, not the obsolete callback.');
    await lifecycle.respond(7, {account: 'Beta', characters: []});
    check(lifecycle.nodes.account.textContent === 'Beta' && lifecycle.nodes.retry.disabled && lifecycle.root.attributes['aria-busy'] === 'false' && lifecycle.timers.size === 0, 'Restored navigation retry recovers current selection and cleans up.');
    lifecycle.events.pagehide();
    const keyboard = fixture('&ze_account=Alpha');
    await keyboard.respond(1, {account: 'Alpha', characters: [{name: 'First'}, {name: 'Middle'}, {name: 'Last'}]});
    keyboard.nodes.search.elements.q.value = 'A';
    keyboard.nodes.search.listeners.submit({preventDefault() {}});
    await keyboard.respond(keyboard.pending.length - 1, {rows: [{account: 'First'}, {account: 'Middle'}, {account: 'Last'}], has_more: false});
    // Test both real list handlers with three distinct focus targets.
    for (const list of [keyboard.nodes.results, keyboard.nodes.characters]) {
        // Search clears account characters; supply synthetic focus targets only.
        if (!list.children.length) {
            for (let i = 0; i < 3; i++) list.appendChild(keyboard.document.createElement('button'));
        }
        function press(key) {
            let prevented = false;
            list.listeners.keydown({key, preventDefault() { prevented = true; }});
            return prevented;
        }
        keyboard.document.activeElement = keyboard.nodes.search;
        check(press('ArrowUp') && keyboard.document.activeElement === list.children[2], 'ArrowUp enters list from outside at the last button.');
        keyboard.document.activeElement = keyboard.nodes.search;
        check(press('ArrowDown') && keyboard.document.activeElement === list.children[0], 'ArrowDown enters list from outside at the first button.');
        check(press('ArrowUp') && keyboard.document.activeElement === list.children[2], 'ArrowUp wraps from first to last button.');
        check(press('ArrowDown') && keyboard.document.activeElement === list.children[0], 'ArrowDown wraps from last to first button.');
        check(press('End') && keyboard.document.activeElement === list.children[2], 'End focuses the last button.');
        check(press('Home') && keyboard.document.activeElement === list.children[0], 'Home focuses the first button.');
        check(!press('Tab') && keyboard.document.activeElement === list.children[0], 'Unrelated keys retain native behavior.');
        list.replaceChildren();
        keyboard.document.activeElement = keyboard.nodes.search;
        check(!press('ArrowUp') && keyboard.document.activeElement === keyboard.nodes.search, 'Empty list does not swallow navigation keys or move focus.');
    }
    keyboard.events.pagehide();
    check(keyboard.timers.size === 0, 'Keyboard fixture cancels remaining capability work on exit.');

    // Original visual storage interactions. Unsupported writes must not be advertised.
    const interactive = fixture('&ze_account=Alpha', ['save', 'inventory', 'backup', 'editor-pane']);
    await interactive.respond(0, {mode: 'visual-read', character_read: {reason: 'Ready'}});
    await interactive.respond(1, snapshot);
    check(!interactive.nodes.inventory.disabled, 'Account selection enables original warehouse viewer.');
    check(interactive.nodes.backup.disabled, 'Unverified backups remain disabled.');
    check(!interactive.nodes.capabilities.textContent.includes('backups online'), 'Capability banner does not claim unverified services.');
    const walk = node => [node, ...(node.children || []).flatMap(walk)];
    const item = {name: 'Synthetic Sword', title: 'Excellent Synthetic Sword', image: '/fixture/sword.png', tooltip_html: '<div>Fixture tooltip</div>', width: 2, height: 3, level: 7, serial: '123', raw_hex: '0'.repeat(32), excellent: true};
    interactive.nodes.inventory.listeners.click();
    await interactive.respond(2, {account: 'Alpha', resource: {type: 'warehouse'}, geometry: {width: 8, height: 15, offset: 0, item_bytes: 16}, state: {items_hex: 'F'.repeat(3840), items: {0: item}, locked: false}, expected_version: 'a'.repeat(64)});
    const nodes = walk(interactive.nodes['editor-pane']);
    check(nodes.some(n => n.className === 'omnidragon-warehouse-grid'), 'Original warehouse grid renders.');
    check(nodes.some(n => n.tag === 'img' && n.src === item.image), 'Commerce item icon renders inside original grid.');
    check(nodes.some(n => n._tooltipHtml === item.tooltip_html), 'Commerce tooltip attaches to visual item.');
    check(nodes.some(n => n.textContent.includes('120 slots')), 'Warehouse uses SDK geometry.');
    check(nodes.some(n => n.className.includes('omnidragon-btn-maker') && n.disabled), 'Item maker does not enable unverified writes.');
    const occupied = nodes.find(n => n.onclick && n._tooltipHtml);
    occupied.onclick();
    check(walk(interactive.nodes['editor-pane']).some(n => n.className === 'omnidragon-item-card-tooltip' && n.innerHTML === item.tooltip_html), 'Clicking item opens original detail tooltip.');
    interactive.events.pagehide();
    const inv = fixture('&ze_account=Alpha&ze_name=Hero', ['save', 'inventory', 'backup', 'editor-pane']);
    await inv.respond(0, {mode: 'visual-read', character_read: {reason: 'Ready'}});
    await inv.respond(1, snapshot);
    check(inv.pending[2].url.includes('type=inventory'), 'Character selection opens original visual equipment and bag.');
    await inv.respond(2, {account: 'Alpha', resource: {type: 'inventory'}, geometry: {width: 8, height: 8, offset: 12, item_bytes: 16}, state: {equipment: {0: item}, bag: {0: item}}, expected_version: 'b'.repeat(64)});
    const inventoryNodes = walk(inv.nodes['editor-pane']);
    check(inventoryNodes.some(n => n.className === 'omnidragon-paperdoll-grid'), 'Original equipment paperdoll renders.');
    check(inventoryNodes.some(n => n.className === 'omnidragon-bag-grid'), 'Original inventory bag renders.');
    check(inventoryNodes.filter(n => n.tag === 'img' && n.src === item.image).length >= 2, 'Equipment and bag both render item icons.');
    check(inv.nodes.save.disabled, 'Visual reads do not grant save authority.');
    // The class vocabulary owns the class name. The roster publishes the name
    // beside the code and the class picker offers the published names.
    const editorNodes = walk(inv.nodes['editor-pane']);
    const editAttributes = editorNodes.find(n => n.tag === 'button' && n.textContent.includes('Edit Character Attributes'));
    check(!!editAttributes, 'Character attributes entry point renders.');
    editAttributes.listeners.click();
    await inv.respond(3, {account: 'Alpha', resource: {type: 'character-fields', character: 'Hero'}, state: {class: 50, level: 375, resets: 1}, extended: {zen: 100, class: 50, class_name: 'Duel Master', classes: {0: 'Dark Wizard', 16: 'Dark Knight', 50: 'Duel Master'}}, expected_version: 'c'.repeat(64)});
    const editorAfter = walk(inv.nodes['editor-pane']);
    const classOptions = editorAfter.filter(n => n.tag === 'option');
    check(classOptions.some(n => n.textContent === '50: Duel Master' && n.selected === true), 'Class picker publishes the class name and preselects the current class.');
    check(classOptions.every(n => !/^\\d+: Class \\d+$/.test(n.textContent)), 'Class picker never shows a neutral numeric class label.');
    inv.events.pagehide();
    console.log('PASS: ' + checks + ' OmniDragon Editor DOM/navigation/visual grid checks. Synthetic fixtures only.');
}()).catch(error => { console.error(error); process.exitCode = 1; });
