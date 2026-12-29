(function (global) {
    'use strict';
    // Generation checks remain necessary even when abort arrives after a response.
    function requests(fetcher, base, clock) {
        clock = clock || global;
        var generation = 0, active = null;
        return {
            cancel: function () { generation++; if (active) active.cancel(); },
            read: async function (action, query) {
                this.cancel();
                var ticket = generation;
                var controller = new AbortController(), timer, release;
                var stopped = new Promise(function (resolve, reject) {
                    release = resolve;
                    timer = clock.setTimeout(function () {
                        // Settle the deadline before abort can reject the fetch.
                        reject(new Error('Read timed out. Please retry.'));
                        controller.abort();
                    }, 15000);
                });
                var pending = {cancel: function () { clock.clearTimeout(timer); release(null); controller.abort(); }};
                active = pending;
                try {
                    var work = (async function () {
                        var response = await fetcher(base + action + '?' + new URLSearchParams(query || {}), {credentials: 'same-origin', cache: 'no-store', signal: controller.signal});
                        var body;
                        try { body = await response.json(); }
                        catch (error) {
                            if (error && error.name === 'AbortError') throw error;
                            throw new Error('Invalid server response. Please retry.');
                        }
                        if (!body || typeof body !== 'object' || Array.isArray(body)) throw new Error('Invalid server response. Please retry.');
                        if (!response.ok) {
                            var failure = body.error;
                            var message = failure && typeof failure.message === 'string' && failure.message.trim() ? failure.message : 'Read unavailable.';
                            // Opaque diagnostic reference only: never echo arbitrary response metadata.
                            var reference = failure && failure.request_id;
                            if (typeof reference === 'string' && /^[A-Za-z0-9_-]{8,64}$/.test(reference)) message += ' Reference: ' + reference;
                            throw new Error(message);
                        }
                        if (!Object.prototype.hasOwnProperty.call(body, 'data') || !body.data || typeof body.data !== 'object' || Array.isArray(body.data)) throw new Error('Invalid server response. Please retry.');
                        return body.data;
                    }());
                    var data = await Promise.race([work, stopped]);
                    if (ticket !== generation) return null;
                    return data;
                } catch (error) {
                    if (ticket !== generation || error.name === 'AbortError') return null;
                    throw error;
                } finally {
                    clock.clearTimeout(timer);
                    if (active === pending) active = null;
                }
            },
            post: async function (action, data, csrfToken) {
                var controller = new AbortController(), timer;
                var stopped = new Promise(function (resolve, reject) {
                    timer = clock.setTimeout(function () {
                        reject(new Error('Request timed out. Please retry.'));
                        controller.abort();
                    }, 15000);
                });
                try {
                    var work = (async function () {
                        var headers = {'Content-Type': 'application/json', 'Accept': 'application/json'};
                        if (csrfToken) headers['X-CSRF-Token'] = csrfToken;
                        var response = await fetcher(base + action, {
                            method: 'POST',
                            credentials: 'same-origin',
                            cache: 'no-store',
                            headers: headers,
                            body: JSON.stringify(data),
                            signal: controller.signal
                        });
                        var body;
                        try { body = await response.json(); }
                        catch (error) {
                            if (error && error.name === 'AbortError') throw error;
                            throw new Error('Invalid server response. Please retry.');
                        }
                        if (!body || typeof body !== 'object' || Array.isArray(body)) throw new Error('Invalid server response. Please retry.');
                        if (!response.ok) {
                            var failure = body.error;
                            var message = failure && typeof failure.message === 'string' && failure.message.trim() ? failure.message : 'Operation failed.';
                            var reference = failure && failure.request_id;
                            if (typeof reference === 'string' && /^[A-Za-z0-9_-]{8,64}$/.test(reference)) message += ' Reference: ' + reference;
                            throw new Error(message);
                        }
                        if (!Object.prototype.hasOwnProperty.call(body, 'data') || !body.data || typeof body.data !== 'object' || Array.isArray(body.data)) throw new Error('Invalid server response. Please retry.');
                        return body.data;
                    }());
                    return await Promise.race([work, stopped]);
                } finally {
                    clock.clearTimeout(timer);
                }
            }
        };
    }
    if (typeof module !== 'undefined' && module.exports) module.exports = requests;
    if (!global.document) return;
    global.document.querySelectorAll('[data-omnidragon-editor]').forEach(function (root) {
        var api = requests(global.fetch.bind(global), root.dataset.api);
        var capabilityApi = requests(global.fetch.bind(global), root.dataset.api);
        var get = function (name) { return root.querySelector('[data-omnidragon-' + name + ']'); };
        var form = get('search'), results = get('results'), characters = get('characters'), detail = get('detail');
        var status = get('status'), more = get('more'), previous = get('previous'), retry = get('retry'), refresh = get('refresh');
        var capabilityRetry = get('capability-retry'), capabilityGeneration = 0;
        var saveBtn = get('save'), inventoryBtn = get('inventory'), vaultBtn = get('vault'), backupBtn = get('backup'), editorPane = get('editor-pane');
        var csrf = root.dataset.csrf || '';
        var account = '', selectedCharacter = '', activeCharacterTab = 'attributes', page = 1, search = {kind: 'account', q: ''}, retryRead = null, navigation = 0, configuredCurrencies = [], itemWritesEnabled = false;
        // Offline fallback only: the server publishes the class names with the
        // snapshot, so the editor never carries a second vocabulary of its own.
        var CLASS_NAMES = {
            0: 'Dark Wizard', 1: 'Soul Master', 2: 'Grand Master', 3: 'Grand Master',
            16: 'Dark Knight', 17: 'Blade Knight', 18: 'Blade Master', 19: 'Blade Master',
            32: 'Fairy Elf', 33: 'Muse Elf', 34: 'High Elf', 35: 'High Elf',
            48: 'Magic Gladiator', 49: 'Duel Master', 50: 'Duel Master',
            64: 'Dark Lord', 65: 'Lord Emperor', 66: 'Lord Emperor',
            80: 'Summoner', 81: 'Bloody Summoner', 82: 'Dimension Master', 83: 'Dimension Master',
            96: 'Rage Fighter', 97: 'Fist Master', 98: 'Fist Master'
        };
        var EQUIP_SLOTS = [
            {slot: 0, label: 'Right Hand', short: 'WEAPON 1'},
            {slot: 1, label: 'Left Hand', short: 'SHIELD / W2'},
            {slot: 2, label: 'Helm', short: 'HELM'},
            {slot: 3, label: 'Armor', short: 'ARMOR'},
            {slot: 4, label: 'Pants', short: 'PANTS'},
            {slot: 5, label: 'Gloves', short: 'GLOVES'},
            {slot: 6, label: 'Boots', short: 'BOOTS'},
            {slot: 7, label: 'Wings', short: 'WINGS'},
            {slot: 8, label: 'Pet / Mount', short: 'PET'},
            {slot: 9, label: 'Pendant', short: 'PENDANT'},
            {slot: 10, label: 'Ring 1', short: 'RING 1'},
            {slot: 11, label: 'Ring 2', short: 'RING 2'}
        ];
        function setStyle(node, prop, val) {
            if (node && node.style) node.style[prop] = val;
        }
        function addClass(node, cls) {
            if (!node || !cls) return;
            if (node.classList && typeof node.classList.add === 'function') { node.classList.add(cls); return; }
            if (!node.className) { node.className = cls; return; }
            if ((' ' + node.className + ' ').indexOf(' ' + cls + ' ') === -1) {
                node.className = (node.className + ' ' + cls).trim();
            }
        }
        function removeClass(node, cls) {
            if (!node || !cls) return;
            if (node.classList && typeof node.classList.remove === 'function') { node.classList.remove(cls); return; }
            if (node.className) {
                node.className = (' ' + node.className + ' ').replace(' ' + cls + ' ', ' ').trim();
            }
        }
        var floatingTooltip = null;
        function ensureTooltipElement() {
            if (floatingTooltip) return;
            if (global.document && global.document.createElement) {
                floatingTooltip = global.document.createElement('div');
                floatingTooltip.className = 'omnidragon-tooltip-popover';
                setStyle(floatingTooltip, 'display', 'none');
                if (global.document.body && global.document.body.appendChild) {
                    global.document.body.appendChild(floatingTooltip);
                }
            }
        }
        var tooltipRafId = 0;
        var tooltipDimensions = { width: 250, height: 150, valid: false };

        function updateTooltipDimensions() {
            if (!tooltipDimensions.valid && floatingTooltip && floatingTooltip.getBoundingClientRect) {
                var r = floatingTooltip.getBoundingClientRect();
                if (r && r.width > 0 && r.height > 0) {
                    tooltipDimensions.width = r.width;
                    tooltipDimensions.height = r.height;
                    tooltipDimensions.valid = true;
                }
            }
        }

        function attachTooltip(element, htmlContent) {
            if (!element || !htmlContent || typeof element.addEventListener !== 'function') return;
            element._tooltipHtml = htmlContent;
            if (element._tooltipAttached) return;
            element._tooltipAttached = true;
            element.addEventListener('mouseenter', function (e) {
                ensureTooltipElement();
                if (!floatingTooltip) return;
                floatingTooltip.innerHTML = element._tooltipHtml || htmlContent;
                tooltipDimensions.valid = false;
                setStyle(floatingTooltip, 'display', 'block');
                updateTooltipDimensions();
                positionTooltip(e);
            });
            element.addEventListener('mousemove', function (e) {
                positionTooltip(e);
            }, { passive: true });
            element.addEventListener('mouseleave', function () {
                if (tooltipRafId && global.cancelAnimationFrame) {
                    global.cancelAnimationFrame(tooltipRafId);
                    tooltipRafId = 0;
                }
                tooltipDimensions.valid = false;
                if (floatingTooltip) setStyle(floatingTooltip, 'display', 'none');
            });
        }
        function positionTooltip(e) {
            if (!floatingTooltip || !floatingTooltip.style) return;
            var clientX = e ? (e.clientX || 0) : 0;
            var clientY = e ? (e.clientY || 0) : 0;

            var schedule = (global.requestAnimationFrame && typeof global.requestAnimationFrame === 'function')
                ? global.requestAnimationFrame
                : function (fn) { fn(); return 0; };

            if (tooltipRafId && global.cancelAnimationFrame) {
                global.cancelAnimationFrame(tooltipRafId);
            }

            tooltipRafId = schedule(function () {
                tooltipRafId = 0;
                var x = clientX + 16, y = clientY + 16;
                var tw = tooltipDimensions.width;
                var th = tooltipDimensions.height;
                var winW = global.innerWidth || 1024, winH = global.innerHeight || 768;
                if (x + tw > winW) x = clientX - tw - 16;
                if (y + th > winH) y = clientY - th - 16;
                setStyle(floatingTooltip, 'left', Math.max(8, x) + 'px');
                setStyle(floatingTooltip, 'top', Math.max(8, y) + 'px');
            });
        }
        retry.disabled = true;
        function remember(name) {
            var url = new URL(global.location.href);
            ['kind', 'q', 'page', 'account', 'name'].forEach(function (key) { url.searchParams.delete('ze_' + key); });
            Object.entries({kind: search.kind, q: search.q, page: page, account: account, name: name || ''}).forEach(function (entry) {
                if (entry[1] !== '') url.searchParams.set('ze_' + entry[0], entry[1]);
            });
            if (url.href !== global.location.href) global.history.pushState(null, '', url.toString());
        }
        function clearTarget() {
            account = ''; selectedCharacter = ''; refresh.disabled = true;
            characters.replaceChildren(); detail.replaceChildren(); get('overview').replaceChildren();
            get('account').textContent = 'No account selected';
            if (editorPane) { editorPane.replaceChildren(); editorPane.hidden = true; }
            if (saveBtn) { saveBtn.disabled = true; saveBtn.textContent = 'Save unavailable'; saveBtn.onclick = null; }
            if (inventoryBtn) { inventoryBtn.disabled = true; inventoryBtn.textContent = 'Inventory unavailable'; }
            if (vaultBtn) { vaultBtn.disabled = true; vaultBtn.textContent = 'Additional vaults unavailable'; }
            if (backupBtn) { backupBtn.disabled = true; backupBtn.textContent = 'Backup unavailable'; }
        }
        function button(parent, label, handler) { var node = document.createElement('button'); node.type = 'button'; node.textContent = label; node.addEventListener('click', handler); parent.appendChild(node); return node; }
        function validateRead(action, data, query) {
            function object(value) { return value !== null && typeof value === 'object' && !Array.isArray(value); }
            function text(value) { return typeof value === 'string' && value.trim() !== ''; }
            function same(value, expected) { return text(value) && text(expected) && value.toLowerCase() === expected.toLowerCase(); }
            function summary(row) {
                return object(row) && text(row.name) && ['class', 'level', 'resets'].every(function (key) {
                    return row[key] === undefined || typeof row[key] === 'string';
                });
            }
            var valid = false;
            if (action === 'search' || action === 'directory') {
                valid = Array.isArray(data.rows) && typeof data.has_more === 'boolean' && data.rows.every(function (row) {
                    return object(row) && text(row.account) && (row.name === undefined || text(row.name));
                });
            } else if (action === 'catalog') {
                valid = object(data) && object(data.categories) && Array.isArray(data.items);
            } else if (action === 'account') {
                valid = same(data.account, query.account) && Array.isArray(data.characters) && data.characters.every(summary);
                if (valid && data.overview !== undefined) {
                    var info = data.overview;
                    valid = object(info) && [true, false, null].includes(info.exists) && object(info.fields)
                        && ['username', 'email', 'block_code'].every(function (key) { return info.fields[key] === undefined || typeof info.fields[key] === 'string'; })
                        && (info.fields.username === undefined || same(info.fields.username, query.account))
                        && object(info.connection) && ['online', 'offline', 'unknown'].includes(info.connection.state) && text(info.connection.reason);
                }
            } else if (action === 'character') {
                valid = same(data.account, query.account) && summary(data.character) && same(data.character.name, query.name);
            } else if (action === 'snapshot') {
                valid = object(data) && same(data.account, query.account) && object(data.resource) && object(data.state) && text(data.expected_version);
            } else if (action === 'backup/history') {
                valid = object(data) && Array.isArray(data.entries);
            } else if (action === 'backup/export') {
                valid = object(data) && text(data.content);
            }
            if (!valid) throw new Error('Invalid server response. Please retry.');
        }
        async function read(action, query, render) {
            var ticket = ++navigation;
            retryRead = function () { return read(action, query, render); };
            retry.hidden = true;
            retry.disabled = true;
            refresh.disabled = true;
            root.setAttribute('aria-busy', 'true');
            status.textContent = 'Loading…';
            try { var data = await api.read(action, query); if (ticket === navigation && data !== null) { validateRead(action, data, query); render(data); status.textContent = 'Read-only data loaded.'; } }
            catch (error) { if (ticket === navigation) { status.textContent = error.message; retry.hidden = false; retry.disabled = false; } }
            finally { if (ticket === navigation) { root.setAttribute('aria-busy', 'false'); refresh.disabled = !account; } }
        }
        function openAccount(selected, selectedName, persist, itemContext) {
            clearTarget(); account = selected; selectedCharacter = selectedName || '';
            if (backupBtn) { backupBtn.disabled = true; backupBtn.textContent = 'Backups unavailable'; }
            if (inventoryBtn) { inventoryBtn.disabled = false; inventoryBtn.textContent = 'Warehouse'; }
            if (vaultBtn) { vaultBtn.disabled = false; vaultBtn.textContent = 'Additional vaults'; }
            if (persist !== false) remember(selectedName);
            return read('account', {account: selected}, function (data) {
                // A retry can run after a render exception: replace, never append to old state.
                characters.replaceChildren(); detail.replaceChildren();
                get('account').textContent = data.account;
                var overview = get('overview'); overview.replaceChildren();
                if (data.overview) {
                    var info = data.overview;
                    ['username', 'email', 'block_code'].forEach(function (key) { if (info.fields[key] !== undefined) field(overview, key, info.fields[key]); });
                    field(overview, 'Account record', info.exists === true ? 'Found' : info.exists === false ? 'Not found' : 'Mapping unavailable');
                    field(overview, 'Connection status', info.connection.state);
                    field(overview, 'Status evidence', info.connection.reason);
                    field(overview, 'Write authorization', 'Owner elevation verified');
                }
                if (!data.characters.length) characters.textContent = 'No characters returned for this account.';
                data.characters.forEach(function (row) { var node = button(characters, row.name, function () {
                    detail.replaceChildren();
                    selectedCharacter = row.name;
                    remember(row.name);
                    characters.querySelectorAll('button').forEach(function (candidate) { candidate.setAttribute('aria-current', candidate === node ? 'true' : 'false'); });
                    read('character', {account: selected, name: row.name}, function (response) {
                        showCharacter(response.character);
                        if (editorPane) renderCharacterInventory(selected, response.character.name);
                    });
                }); node.setAttribute('aria-current', selectedName && row.name.trim().toLowerCase() === selectedName.trim().toLowerCase() ? 'true' : 'false'); });
                if (selectedName) {
                    var row = data.characters.find(function (r) { return r.name.trim().toLowerCase() === selectedName.trim().toLowerCase(); });
                    if (row) {
                        showCharacter(row);
                        if (editorPane) renderCharacterInventory(selected, row.name);
                    }
                    else { var warning = document.createElement('p'); warning.textContent = 'Selected character was not returned for this account.'; detail.appendChild(warning); }
                } else if (editorPane) {
                    editorPane.replaceChildren();
                    editorPane.hidden = false;
                    var paneH = document.createElement('div');
                    paneH.className = 'omnidragon-pane-header';
                    var h4 = document.createElement('h4');
                    h4.textContent = 'Account Workspace · ' + selected;
                    paneH.appendChild(h4);
                    editorPane.appendChild(paneH);

                    var p = document.createElement('p');
                    p.textContent = 'Select a character from the list above to edit character statistics, inspect the primary warehouse vault, or manage account settings and balances below.';
                    editorPane.appendChild(p);

                    var editBtn = button(editorPane, 'Edit Account Settings', function () {
                        renderAccountEditor(selected);
                    });
                    editBtn.className = 'omnidragon-btn-action';

                    var vaultBtn = button(editorPane, 'Inspect Warehouse Vault', function () {
                        if (inventoryBtn && !inventoryBtn.disabled) inventoryBtn.click();
                    });
                    vaultBtn.className = 'omnidragon-btn-secondary';

                    var backupActionBtn = button(editorPane, 'View Backups & Restore', function () {
                        if (backupBtn && !backupBtn.disabled) backupBtn.click();
                    });
                    backupActionBtn.className = 'omnidragon-btn-secondary'; backupActionBtn.disabled = true;
                }
                if (itemContext) {
                    if (itemContext.container === 'warehouse') {
                        if (inventoryBtn && !inventoryBtn.disabled) inventoryBtn.click();
                    } else if (itemContext.container === 'ext_warehouse') {
                        var targetVault = itemContext.vault || 1;
                        read('snapshot', {account: selected, type: 'ext_warehouse', vault: targetVault}, function (response) {
                            renderVaultPage(response, targetVault);
                        });
                    } else if (itemContext.container === 'inventory') {
                        if (editorPane) renderCharacterInventory(selected, itemContext.name || selectedName);
                    }
                }
            });
        }
        function showCharacter(row) {
            detail.replaceChildren();
            ['name', 'class', 'level', 'resets'].forEach(function (key) {
                if (row[key] === undefined) return;
                // The server publishes the class name beside the code, so the
                // roster never presents a bare number where a class name
                // belongs.
                if (key === 'class' && row.class_name) {
                    field(detail, 'class', row.class_name + ' (' + row[key] + ')');
                    return;
                }
                field(detail, key, row[key]);
            });
        }
        function field(parent, label, content) { var term = document.createElement('dt'), value = document.createElement('dd'); term.textContent = label; value.textContent = content; parent.append(term, value); }
        function searchPage(persist) {
            clearTarget(); results.replaceChildren(); more.hidden = true; previous.hidden = true; get('page').textContent = '';
            if (persist !== false) remember();
            var isDir = ['ip', 'online', 'bans'].includes(search.kind);
            var action = isDir ? 'directory' : 'search';
            return read(action, Object.assign({}, search, {page: page}), function (data) {
                data.rows.forEach(function (row) {
                    var label;
                    if (row.item_name) {
                        var prefix = row.name ? row.name + ' (' + row.account + ')' : row.account;
                        var loc = row.container === 'inventory' ? ' [Inv Slot ' + row.slot + ']' : (row.vault && row.vault > 1 ? ' [Vault ' + row.vault + ' Slot ' + row.slot + ']' : ' [WH Slot ' + row.slot + ']');
                        var lvl = row.level > 0 ? ' +' + row.level : '';
                        label = prefix + ' · ' + row.item_name + lvl + loc;
                    } else {
                        label = row.name ? row.name + ' · ' + row.account : row.account;
                        if (row.ip) label += ' (' + row.ip + ')';
                        if (row.blocked === '1' || row.blocked === 1) label += ' [BANNED]';
                    }
                    button(results, label, function () { openAccount(row.account, row.name, true, row); });
                });
                more.hidden = !data.has_more;
                previous.hidden = page <= 1;
                get('page').textContent = 'Page ' + page;
                if (!data.rows.length) results.textContent = 'No matching players.';
            });
        }

        async function renderCharacterEditor(acc, charName) {
            if (!editorPane) return;
            editorPane.replaceChildren();
            editorPane.hidden = false;
            var loading = document.createElement('p');
            loading.textContent = 'Loading editable snapshot for ' + charName + '…';
            editorPane.appendChild(loading);
            try {
                var snap = await api.read('snapshot', {account: acc, type: 'character-fields', character: charName});
                if (!snap || acc.trim().toLowerCase() !== account.trim().toLowerCase() || (selectedCharacter && charName.trim().toLowerCase() !== selectedCharacter.trim().toLowerCase())) return;
                editorPane.replaceChildren();

                var ext = snap.extended || {};
                var header = document.createElement('div');
                header.className = 'omnidragon-pane-header';
                var heading = document.createElement('h4');
                var classTitle = ext.class_name || (CLASS_NAMES[snap.state ? snap.state.class : 0] || 'Character');
                heading.textContent = 'Character Editor · ' + charName + ' (' + classTitle + ')';
                header.appendChild(heading);

                var inspectEquipBtn = button(header, 'Inspect Equipment & Bag', function () {
                    renderCharacterInventory(acc, charName);
                });
                inspectEquipBtn.className = 'omnidragon-btn-secondary';

                var editAccountBtn = button(header, 'Edit Account Settings', function () {
                    renderAccountEditor(acc);
                });
                editAccountBtn.className = 'omnidragon-btn-secondary';
                editorPane.appendChild(header);

                // Quick Actions Toolbar
                var toolbar = document.createElement('div');
                toolbar.className = 'omnidragon-actions-toolbar';

                button(toolbar, '⚡ Clear PK', async function () {
                    if (!confirm('Clear PK level, kills, and penalty time for ' + charName + '?')) return;
                    status.textContent = 'Clearing PK for ' + charName + '…';
                    try {
                        var res = await api.post('character/action', {account: acc, character: charName, action: 'clear_pk'}, csrf);
                        status.textContent = res.message;
                        read('character', {account: acc, name: charName}, function (response) {
                            showCharacter(response.character);
                        });
                        renderCharacterEditor(acc, charName);
                    } catch (e) { status.textContent = e.message; }
                }).className = 'omnidragon-btn-action omnidragon-btn-pk';

                button(toolbar, '🚀 Unstick (Lorencia)', async function () {
                    if (!confirm('Warp ' + charName + ' to Lorencia safe zone (125, 125)?')) return;
                    status.textContent = 'Unsticking ' + charName + '…';
                    try {
                        var res = await api.post('character/action', {account: acc, character: charName, action: 'unstick'}, csrf);
                        status.textContent = res.message;
                        read('character', {account: acc, name: charName}, function (response) {
                            showCharacter(response.character);
                        });
                        renderCharacterEditor(acc, charName);
                    } catch (e) { status.textContent = e.message; }
                }).className = 'omnidragon-btn-action omnidragon-btn-unstick';

                button(toolbar, '🔄 Reset Stats', async function () {
                    if (!confirm('Reset stats for ' + charName + ' to class base and reclaim spent points into LevelUp points?')) return;
                    status.textContent = 'Resetting stats for ' + charName + '…';
                    try {
                        var res = await api.post('character/action', {account: acc, character: charName, action: 'reset_stats'}, csrf);
                        status.textContent = res.message;
                        read('character', {account: acc, name: charName}, function (response) {
                            showCharacter(response.character);
                        });
                        renderCharacterEditor(acc, charName);
                    } catch (e) { status.textContent = e.message; }
                }).className = 'omnidragon-btn-action omnidragon-btn-reset';

                button(toolbar, '🎒 Equipment & Bag', function () {
                    renderCharacterInventory(acc, charName);
                }).className = 'omnidragon-btn-action';

                button(toolbar, '🛠️ Open Item Maker', function () {
                    openItemMakerModal(acc, 'inventory', charName, -1, null, function () {
                        renderCharacterInventory(acc, charName);
                    });
                }).className = 'omnidragon-btn-action omnidragon-btn-maker';

                editorPane.appendChild(toolbar);

                var form = document.createElement('form');
                form.className = 'omnidragon-editor-form';
                form.onsubmit = function (e) { e.preventDefault(); };

                // Tab navigation for Character Editor
                var tabNav = document.createElement('div');
                tabNav.className = 'omnidragon-editor-tabs';
                tabNav.setAttribute('role', 'tablist');
                tabNav.setAttribute('aria-label', 'Character Editor Sections');

                var tabDefs = [
                    {id: 'attributes', icon: 'fas fa-shield-alt', label: 'Attributes & Stats'},
                    {id: 'location', icon: 'fas fa-map-marker-alt', label: 'Location & Coordinates'},
                    {id: 'pk', icon: 'fas fa-skull', label: 'PK Status & Access'},
                    {id: 'master', icon: 'fas fa-tree', label: 'Master Skill Tree'},
                    {id: 'identity', icon: 'fas fa-user-tag', label: 'Race & Character Identity'}
                ];

                var tabButtons = {};
                var tabPanels = {};

                tabDefs.forEach(function (td) {
                    var tabBtn = document.createElement('button');
                    tabBtn.type = 'button';
                    tabBtn.role = 'tab';
                    tabBtn.className = 'omnidragon-tab-btn' + (activeCharacterTab === td.id ? ' is-active' : '');
                    tabBtn.setAttribute('aria-selected', activeCharacterTab === td.id ? 'true' : 'false');
                    tabBtn.innerHTML = '<i class="' + td.icon + '"></i> ' + td.label;
                    tabBtn.onclick = function () {
                        switchCharacterTab(td.id);
                    };
                    tabButtons[td.id] = tabBtn;
                    tabNav.appendChild(tabBtn);

                    var panel = document.createElement('div');
                    panel.className = 'omnidragon-tab-panel' + (activeCharacterTab === td.id ? ' is-active' : '');
                    setStyle(panel, 'display', activeCharacterTab === td.id ? 'block' : 'none');
                    panel.setAttribute('role', 'tabpanel');
                    tabPanels[td.id] = panel;
                });

                function switchCharacterTab(targetId) {
                    activeCharacterTab = targetId;
                    tabDefs.forEach(function (td) {
                        var isTarget = td.id === targetId;
                        if (tabButtons[td.id]) {
                            if (isTarget) {
                                addClass(tabButtons[td.id], 'is-active');
                                tabButtons[td.id].setAttribute('aria-selected', 'true');
                            } else {
                                removeClass(tabButtons[td.id], 'is-active');
                                tabButtons[td.id].setAttribute('aria-selected', 'false');
                            }
                        }
                        if (tabPanels[td.id]) {
                            if (isTarget) {
                                addClass(tabPanels[td.id], 'is-active');
                                setStyle(tabPanels[td.id], 'display', 'block');
                            } else {
                                removeClass(tabPanels[td.id], 'is-active');
                                setStyle(tabPanels[td.id], 'display', 'none');
                            }
                        }
                    });
                }

                form.appendChild(tabNav);

                // ==================== TAB 1: ATTRIBUTES & STATS ====================
                var attrBox = document.createElement('div');
                attrBox.className = 'omnidragon-section-box';
                attrBox.innerHTML = '<h5><i class="fas fa-shield-alt"></i> Character Progression & Attributes</h5>';

                var grid = document.createElement('div');
                grid.className = 'omnidragon-stats-grid';

                var statConfigs = [
                    {field: 'level', label: 'Level', min: 1, max: 400},
                    {field: 'resets', label: 'Resets', min: 0, max: 32767},
                    {field: 'master_resets', label: 'Master Resets', min: 0, max: 32767},
                    {field: 'strength', label: 'Strength', min: 0, max: 65535},
                    {field: 'dexterity', label: 'Agility / Dexterity', min: 0, max: 65535},
                    {field: 'vitality', label: 'Vitality', min: 0, max: 65535},
                    {field: 'energy', label: 'Energy', min: 0, max: 65535},
                    {field: 'leadership', label: 'Leadership', min: 0, max: 65535},
                    {field: 'level_up_points', label: 'Points', min: 0, max: 2147483647}
                ];

                var inputs = {};

                statConfigs.forEach(function (cfg) {
                    var label = document.createElement('label');
                    label.textContent = cfg.label;
                    var input = document.createElement('input');
                    input.type = 'number';
                    input.name = cfg.field;
                    input.min = String(cfg.min);
                    input.max = String(cfg.max);
                    var val = snap.state && snap.state[cfg.field] !== undefined ? String(snap.state[cfg.field]) : '';
                    input.value = val;
                    input.dataset.original = val;
                    input.addEventListener('input', function () {
                        if (saveBtn) {
                            saveBtn.disabled = false;
                            saveBtn.textContent = 'Save changes';
                        }
                    });
                    inputs[cfg.field] = input;
                    label.appendChild(input);
                    grid.appendChild(label);
                });

                // Zen Money
                var zenLabel = document.createElement('label');
                zenLabel.textContent = 'Zen (Money)';
                var zenInput = document.createElement('input');
                zenInput.type = 'number';
                zenInput.name = 'zen';
                zenInput.min = '0';
                zenInput.max = '2000000000';
                zenInput.value = String(ext.zen || '0');
                zenInput.addEventListener('input', function () {
                    if (saveBtn) {
                        saveBtn.disabled = false;
                        saveBtn.textContent = 'Save changes';
                    }
                });
                zenLabel.appendChild(zenInput);
                grid.appendChild(zenLabel);

                attrBox.appendChild(grid);
                tabPanels.attributes.appendChild(attrBox);

                // ==================== TAB 2: LOCATION & COORDINATES ====================
                var locBox = document.createElement('div');
                locBox.className = 'omnidragon-section-box';
                locBox.innerHTML = '<h5><i class="fas fa-map-marker-alt"></i> Location & Coordinates</h5>';

                var locGrid = document.createElement('div');
                locGrid.className = 'omnidragon-stats-grid';

                var mapLabel = document.createElement('label');
                mapLabel.textContent = 'Map';
                var mapSelect = document.createElement('select');
                var defaultMaps = {
                    0: 'Lorencia', 1: 'Dungeon', 2: 'Devias', 3: 'Noria', 4: 'Lost Tower',
                    6: 'Arena', 7: 'Atlans', 8: 'Tarkan', 9: 'Devil Square', 10: 'Icarus',
                    11: 'Blood Castle', 24: 'Kalima', 30: 'Valley of Loren', 31: 'Land of Trials',
                    33: 'Aida', 34: 'Crywolf', 37: 'Kanturu', 40: 'Silent Map', 41: 'Barracks', 51: 'Elbeland'
                };
                var mapsList = Object.assign({}, defaultMaps, ext.maps || {});
                Object.keys(mapsList).forEach(function (mId) {
                    var mOpt = document.createElement('option');
                    mOpt.value = mId;
                    mOpt.textContent = mId + ': ' + mapsList[mId];
                    if (parseInt(mId, 10) === (ext.map || 0)) mOpt.selected = true;
                    mapSelect.appendChild(mOpt);
                });
                mapLabel.appendChild(mapSelect);
                locGrid.appendChild(mapLabel);

                var xLabel = document.createElement('label');
                xLabel.textContent = 'Position X';
                var xInput = document.createElement('input');
                xInput.type = 'number';
                xInput.min = '0';
                xInput.max = '255';
                xInput.value = String(ext.x !== undefined ? ext.x : 125);
                xLabel.appendChild(xInput);
                locGrid.appendChild(xLabel);

                var yLabel = document.createElement('label');
                yLabel.textContent = 'Position Y';
                var yInput = document.createElement('input');
                yInput.type = 'number';
                yInput.min = '0';
                yInput.max = '255';
                yInput.value = String(ext.y !== undefined ? ext.y : 125);
                yLabel.appendChild(yInput);
                locGrid.appendChild(yLabel);

                locBox.appendChild(locGrid);

                var locActions = document.createElement('div');
                locActions.className = 'omnidragon-flex-row';
                setStyle(locActions, 'marginTop', '12px');

                var warpLorenciaBtn = document.createElement('button');
                warpLorenciaBtn.type = 'button';
                warpLorenciaBtn.className = 'omnidragon-btn-action omnidragon-btn-unstick';
                warpLorenciaBtn.innerHTML = '<i class="fas fa-compass"></i> Set to Lorencia Safe Zone (125, 125)';
                warpLorenciaBtn.onclick = function () {
                    mapSelect.value = '0';
                    xInput.value = '125';
                    yInput.value = '125';
                    if (saveBtn) { saveBtn.disabled = false; saveBtn.textContent = 'Save changes'; }
                };
                locActions.appendChild(warpLorenciaBtn);
                locBox.appendChild(locActions);

                tabPanels.location.appendChild(locBox);

                // ==================== TAB 3: PK STATUS & GM ACCESS ====================
                var pkBox = document.createElement('div');
                pkBox.className = 'omnidragon-section-box';
                pkBox.innerHTML = '<h5><i class="fas fa-skull"></i> PK Status & Character Access</h5>';

                var pkGrid = document.createElement('div');
                pkGrid.className = 'omnidragon-stats-grid';

                var pkLvlLabel = document.createElement('label');
                pkLvlLabel.textContent = 'PK Level';
                var pkLvlSelect = document.createElement('select');
                var pkTitles = {
                    1: 'Hero 2 (Dark Blue)',
                    2: 'Hero 1 (Light Blue)',
                    3: 'Commoner (Normal)',
                    4: 'Warning (Stage 1)',
                    5: 'Murderer (Stage 2)',
                    6: 'Phono (Outlaw)'
                };
                if (ext.pk_titles) pkTitles = Object.assign(pkTitles, ext.pk_titles);
                Object.keys(pkTitles).forEach(function (pId) {
                    var pOpt = document.createElement('option');
                    pOpt.value = pId;
                    pOpt.textContent = pId + ': ' + pkTitles[pId];
                    if (parseInt(pId, 10) === (ext.pk_level !== undefined ? ext.pk_level : 3)) pOpt.selected = true;
                    pkLvlSelect.appendChild(pOpt);
                });
                pkLvlLabel.appendChild(pkLvlSelect);
                pkGrid.appendChild(pkLvlLabel);

                var pkKillsLabel = document.createElement('label');
                pkKillsLabel.textContent = 'PK Kills';
                var pkKillsInput = document.createElement('input');
                pkKillsInput.type = 'number';
                pkKillsInput.min = '0';
                pkKillsInput.max = '32767';
                pkKillsInput.value = String(ext.pk_count || 0);
                pkKillsLabel.appendChild(pkKillsInput);
                pkGrid.appendChild(pkKillsLabel);

                var ctlLabel = document.createElement('label');
                ctlLabel.textContent = 'Control Code (GM Status)';
                var ctlSelect = document.createElement('select');
                [
                    {val: 0, text: 'Normal Player (0)'},
                    {val: 1, text: 'Blocked Character (1)'},
                    {val: 8, text: 'Game Master (8)'},
                    {val: 32, text: 'Game Master (32)'}
                ].forEach(function (cDef) {
                    var cOpt = document.createElement('option');
                    cOpt.value = cDef.val;
                    cOpt.textContent = cDef.text;
                    if (cDef.val === (ext.control_code || 0)) cOpt.selected = true;
                    ctlSelect.appendChild(cOpt);
                });
                ctlLabel.appendChild(ctlSelect);
                pkGrid.appendChild(ctlLabel);

                pkBox.appendChild(pkGrid);

                var pkActions = document.createElement('div');
                pkActions.className = 'omnidragon-flex-row';
                setStyle(pkActions, 'marginTop', '12px');

                var quickClearPk = document.createElement('button');
                quickClearPk.type = 'button';
                quickClearPk.className = 'omnidragon-btn-action omnidragon-btn-pk';
                quickClearPk.innerHTML = '<i class="fas fa-bolt"></i> Set to Commoner (0 Kills)';
                quickClearPk.onclick = function () {
                    pkLvlSelect.value = '3';
                    pkKillsInput.value = '0';
                    if (saveBtn) { saveBtn.disabled = false; saveBtn.textContent = 'Save changes'; }
                };
                pkActions.appendChild(quickClearPk);
                pkBox.appendChild(pkActions);

                tabPanels.pk.appendChild(pkBox);

                // ==================== TAB 4: MASTER SKILL TREE ====================
                var mlBox = document.createElement('div');
                mlBox.className = 'omnidragon-section-box';
                mlBox.innerHTML = '<h5><i class="fas fa-tree"></i> Master Skill Tree</h5>';

                var mlGrid = document.createElement('div');
                mlGrid.className = 'omnidragon-stats-grid';

                var mlLvlLabel = document.createElement('label');
                mlLvlLabel.textContent = 'Master Level';
                var mlLvlInput = document.createElement('input');
                mlLvlInput.type = 'number';
                mlLvlInput.min = '0';
                mlLvlInput.max = '400';
                mlLvlInput.value = String(ext.master_level !== undefined ? ext.master_level : 0);
                mlLvlLabel.appendChild(mlLvlInput);
                mlGrid.appendChild(mlLvlLabel);

                var mlPtsLabel = document.createElement('label');
                mlPtsLabel.textContent = 'Master Points';
                var mlPtsInput = document.createElement('input');
                mlPtsInput.type = 'number';
                mlPtsInput.min = '0';
                mlPtsInput.max = '2147483647';
                mlPtsInput.value = String(ext.master_points !== undefined ? ext.master_points : 0);
                mlPtsLabel.appendChild(mlPtsInput);
                mlGrid.appendChild(mlPtsLabel);

                mlBox.appendChild(mlGrid);
                tabPanels.master.appendChild(mlBox);

                // ==================== TAB 5: RACE & CHARACTER IDENTITY ====================
                var classBox = document.createElement('div');
                classBox.className = 'omnidragon-section-box';
                classBox.innerHTML = '<h5><i class="fas fa-user-tag"></i> Race & Character Identity</h5>';

                var identityGrid = document.createElement('div');
                identityGrid.className = 'omnidragon-maker-row';

                var chClassWrap = document.createElement('div');
                setStyle(chClassWrap, 'display', 'flex');
                setStyle(chClassWrap, 'flexDirection', 'column');
                setStyle(chClassWrap, 'gap', '8px');

                var chClassLabel = document.createElement('label');
                chClassLabel.textContent = 'Change Class';
                var chClassSelect = document.createElement('select');
                // The administration editor publishes the classes it will
                // accept. A class it refuses is never offered.
                var cList = ext.class_change_classes || ext.classes || CLASS_NAMES;
                var classOptionIds = Object.keys(cList);
                classOptionIds.forEach(function (cid) {
                    var cOpt = document.createElement('option');
                    cOpt.value = cid;
                    cOpt.textContent = cid + ': ' + cList[cid];
                    if (parseInt(cid, 10) === (ext.class || 0)) cOpt.selected = true;
                    chClassSelect.appendChild(cOpt);
                });
                chClassLabel.appendChild(chClassSelect);
                chClassWrap.appendChild(chClassLabel);

                var applyClassBtn = document.createElement('button');
                applyClassBtn.type = 'button';
                applyClassBtn.className = 'omnidragon-btn-action';
                applyClassBtn.innerHTML = '<i class="fas fa-exchange-alt"></i> Apply Class Change';
                if (classOptionIds.length === 0) {
                    // The administration editor refuses every class on this
                    // deployment, so the picker says why instead of failing
                    // after the operator chooses.
                    chClassSelect.disabled = true;
                    applyClassBtn.disabled = true;
                    var chNoClass = document.createElement('small');
                    chNoClass.textContent = 'This deployment cannot change a race: no class is supported by its verified layout.';
                    chClassWrap.appendChild(chNoClass);
                }
                applyClassBtn.onclick = async function () {
                    if (!confirm('Change class to ' + chClassSelect.options[chClassSelect.selectedIndex].text + '? The character must be offline with an empty inventory, and the class skills, quests and master progression are cleared.')) return;
                    status.textContent = 'Changing class…';
                    try {
                        var res = await api.post('character/action', {
                            account: acc,
                            character: charName,
                            action: 'class_change',
                            // The administration editor owns the race. It refuses
                            // a change of race that does not confirm the reset of
                            // the class progression.
                            params: {class: parseInt(chClassSelect.value, 10), reset_class_progress: '1'}
                        }, csrf);
                        status.textContent = res.message;
                        renderCharacterEditor(acc, charName);
                    } catch (e) { status.textContent = e.message; }
                };
                chClassWrap.appendChild(applyClassBtn);
                identityGrid.appendChild(chClassWrap);

                var renameWrap = document.createElement('div');
                setStyle(renameWrap, 'display', 'flex');
                setStyle(renameWrap, 'flexDirection', 'column');
                setStyle(renameWrap, 'gap', '8px');

                var renameLabel = document.createElement('label');
                renameLabel.textContent = 'Rename Character';
                var renameInput = document.createElement('input');
                renameInput.type = 'text';
                renameInput.maxLength = 10;
                renameInput.placeholder = 'New name';
                renameLabel.appendChild(renameInput);
                renameWrap.appendChild(renameLabel);

                var applyRenameBtn = document.createElement('button');
                applyRenameBtn.type = 'button';
                applyRenameBtn.className = 'omnidragon-btn-action';
                applyRenameBtn.innerHTML = '<i class="fas fa-edit"></i> Apply Rename';
                applyRenameBtn.onclick = async function () {
                    var newN = renameInput.value.trim();
                    if (!newN) return alert('Enter a new character name.');
                    if (!confirm('Rename ' + charName + ' to ' + newN + '? All guild, friends, and rankings references will be updated.')) return;
                    status.textContent = 'Renaming character…';
                    try {
                        var res = await api.post('character/action', {
                            account: acc,
                            character: charName,
                            action: 'rename',
                            // The administration editor owns the name. It reads
                            // the race back, so a rename never rewrites it.
                            params: {new_name: newN}
                        }, csrf);
                        status.textContent = res.message;
                        openAccount(acc, res.new_name || newN);
                    } catch (e) { status.textContent = e.message; }
                };
                renameWrap.appendChild(applyRenameBtn);
                identityGrid.appendChild(renameWrap);

                classBox.appendChild(identityGrid);
                tabPanels.identity.appendChild(classBox);

                // Append all tab panels into form
                tabDefs.forEach(function (td) {
                    form.appendChild(tabPanels[td.id]);
                });

                // ==================== SHARED BOTTOM SAVE ACTION BAR ====================
                var saveAllBox = document.createElement('div');
                saveAllBox.className = 'omnidragon-editor-save-bar';

                var saveHint = document.createElement('span');
                saveHint.className = 'omnidragon-code-sm';
                saveHint.textContent = 'Updates Level, Resets, Stats, Zen, Location, PK & Master Tree across all tabs.';
                saveAllBox.appendChild(saveHint);

                var saveAllBtn = document.createElement('button');
                saveAllBtn.type = 'button';
                saveAllBtn.className = 'omnidragon-btn-cta';
                saveAllBtn.innerHTML = '💾 Save All Character Attributes';
                saveAllBtn.onclick = async function () {
                    var toInt = function (val, fallback) {
                        var n = parseInt(val, 10);
                        return isNaN(n) ? fallback : n;
                    };
                    status.textContent = 'Saving character attributes for ' + charName + '…';
                    saveHint.textContent = '⏳ Saving character attributes for ' + charName + '…';
                    saveAllBtn.disabled = true;
                    saveAllBtn.innerHTML = '⏳ Saving…';
                    try {
                        var params = {
                            level: toInt(inputs.level ? inputs.level.value : ext.level, 1),
                            resets: toInt(inputs.resets ? inputs.resets.value : 0, 0),
                            grand_resets: toInt(inputs.master_resets ? inputs.master_resets.value : 0, 0),
                            points: toInt(inputs.level_up_points ? inputs.level_up_points.value : ext.points, 0),
                            strength: toInt(inputs.strength ? inputs.strength.value : 0, 0),
                            agility: toInt(inputs.dexterity ? inputs.dexterity.value : 0, 0),
                            vitality: toInt(inputs.vitality ? inputs.vitality.value : 0, 0),
                            energy: toInt(inputs.energy ? inputs.energy.value : 0, 0),
                            command: toInt(inputs.leadership ? inputs.leadership.value : 0, 0),
                            zen: toInt(zenInput.value, 0),
                            map: toInt(mapSelect.value, 0),
                            x: toInt(xInput.value, 125),
                            y: toInt(yInput.value, 125),
                            pk_level: toInt(pkLvlSelect.value, 3),
                            pk_count: toInt(pkKillsInput.value, 0),
                            control_code: toInt(ctlSelect.value, 0),
                            master_level: toInt(mlLvlInput.value, 0),
                            master_points: toInt(mlPtsInput.value, 0)
                        };
                        var res = await api.post('character/action', {
                            account: acc,
                            character: charName,
                            action: 'save_attributes',
                            params: params
                        }, csrf);
                        status.textContent = res.message || ('Character attributes saved for ' + charName + '.');
                        saveHint.textContent = '✅ ' + (res.message || 'Character attributes saved.');
                        saveAllBtn.innerHTML = '✅ Saved!';
                        read('character', {account: acc, name: charName}, function (response) {
                            showCharacter(response.character);
                        });
                        renderCharacterEditor(acc, charName);
                    } catch (e) {
                        status.textContent = 'Save error: ' + e.message;
                        saveHint.textContent = '❌ Save error: ' + e.message;
                        saveAllBtn.innerHTML = '💾 Save All Character Attributes';
                        saveAllBtn.disabled = false;
                    }
                };
                saveAllBox.appendChild(saveAllBtn);
                form.appendChild(saveAllBox);

                editorPane.appendChild(form);

                if (saveBtn) {
                    saveBtn.disabled = false;
                    saveBtn.textContent = 'Save changes';
                    saveBtn.onclick = async function () {
                        if (saveBtn.disabled) return;
                        status.textContent = 'Saving character ' + charName + '…';
                        saveBtn.disabled = true;
                        saveBtn.textContent = 'Saving…';
                        try {
                            var fields = {};
                            statConfigs.forEach(function (cfg) {
                                if (inputs[cfg.field]) {
                                    fields[cfg.field] = String(inputs[cfg.field].value).trim();
                                }
                            });
                            var draft = {
                                account: acc,
                                idempotency_key: 'ze-' + Date.now() + '-' + Math.random().toString(36).substring(2, 10),
                                operations: [
                                    {
                                        type: 'character-fields',
                                        character: charName,
                                        expected_version: snap.expected_version,
                                        fields: fields
                                    }
                                ]
                            };
                            var result = await api.post('save', draft, csrf);
                            status.textContent = 'Character ' + charName + ' saved successfully (' + result.operations + ' ops).';
                            saveBtn.textContent = 'Saved';
                            saveBtn.disabled = true;
                            read('character', {account: acc, name: charName}, function (response) {
                                showCharacter(response.character);
                            });
                            renderCharacterEditor(acc, charName);
                        } catch (err) {
                            status.textContent = 'Save failed: ' + err.message;
                            saveBtn.disabled = false;
                            saveBtn.textContent = 'Retry save';
                        }
                    };
                }
                status.textContent = 'Character editor ready for ' + charName + '.';
            } catch (err) {
                if (editorPane) {
                    editorPane.replaceChildren();
                    var errP = document.createElement('p');
                    errP.textContent = 'Character editing unavailable: ' + err.message;
                    editorPane.appendChild(errP);
                }
                status.textContent = err.message;
                if (saveBtn) { saveBtn.disabled = true; saveBtn.textContent = 'Save unavailable'; }
            }
        }

        async function renderAccountEditor(acc) {
            if (!editorPane) return;
            editorPane.replaceChildren();
            editorPane.hidden = false;
            var loading = document.createElement('p');
            loading.textContent = 'Loading account snapshot for ' + acc + '…';
            editorPane.appendChild(loading);
            try {
                var snap = await api.read('snapshot', {account: acc, type: 'account-fields'});
                if (!snap || acc.trim().toLowerCase() !== account.trim().toLowerCase()) return;
                editorPane.replaceChildren();

                var header = document.createElement('div');
                header.className = 'omnidragon-pane-header';
                var heading = document.createElement('h4');
                heading.textContent = 'Account Settings · ' + acc;
                header.appendChild(heading);

                if (selectedCharacter) {
                    var charBtn = button(header, 'Back to Character (' + selectedCharacter + ')', function () {
                        renderCharacterEditor(acc, selectedCharacter);
                    });
                    charBtn.className = 'omnidragon-btn-secondary';
                }
                editorPane.appendChild(header);

                var ext = snap.extended || {};
                var form = document.createElement('form');
                form.className = 'omnidragon-editor-form';
                form.onsubmit = function (e) { e.preventDefault(); };

                var idBox = document.createElement('div');
                idBox.className = 'omnidragon-section-box';
                idBox.innerHTML = '<h5><i class="fas fa-id-card"></i> Account Identity & Status</h5>';

                var grid = document.createElement('div');
                grid.className = 'omnidragon-stats-grid';

                var emailLabel = document.createElement('label');
                emailLabel.textContent = 'Email address';
                var emailInput = document.createElement('input');
                emailInput.type = 'email';
                emailInput.name = 'email';
                emailInput.maxLength = 80;
                emailInput.value = snap.state && snap.state.email ? snap.state.email : (ext.email || '');
                emailLabel.appendChild(emailInput);
                grid.appendChild(emailLabel);

                var dispLabel = document.createElement('label');
                dispLabel.textContent = 'Display Name';
                var dispInput = document.createElement('input');
                dispInput.type = 'text';
                dispInput.name = 'display_name';
                dispInput.value = ext.display_name || '';
                dispLabel.appendChild(dispInput);
                grid.appendChild(dispLabel);

                var snoLabel = document.createElement('label');
                snoLabel.textContent = 'Serial / SNO';
                var snoInput = document.createElement('input');
                snoInput.type = 'text';
                snoInput.name = 'serial';
                snoInput.value = ext.serial || '';
                snoLabel.appendChild(snoInput);
                grid.appendChild(snoLabel);

                var blockLabel = document.createElement('label');
                blockLabel.textContent = 'Account Status';
                var blockSelect = document.createElement('select');
                blockSelect.name = 'block_code';
                var optActive = document.createElement('option');
                optActive.value = '0';
                optActive.textContent = 'Active (0)';
                var optBlocked = document.createElement('option');
                optBlocked.value = '1';
                optBlocked.textContent = 'Blocked (1)';
                blockSelect.appendChild(optActive);
                blockSelect.appendChild(optBlocked);
                blockSelect.value = snap.state && String(snap.state.block_code) === '1' ? '1' : (ext.blocked ? '1' : '0');
                blockLabel.appendChild(blockSelect);
                grid.appendChild(blockLabel);

                var ctlLabel = document.createElement('label');
                ctlLabel.textContent = 'Control Code';
                var ctlInput = document.createElement('input');
                ctlInput.type = 'number';
                ctlInput.min = '0';
                ctlInput.max = '255';
                ctlInput.value = String(ext.control_code || 0);
                ctlLabel.appendChild(ctlInput);
                grid.appendChild(ctlLabel);

                idBox.appendChild(grid);

                var saveFieldsBtn = document.createElement('button');
                saveFieldsBtn.type = 'button';
                saveFieldsBtn.className = 'omnidragon-btn-action';
                saveFieldsBtn.textContent = 'Save Account Identity Fields';
                saveFieldsBtn.onclick = async function () {
                    status.textContent = 'Saving account fields…';
                    saveFieldsBtn.disabled = true;
                    try {
                        var res = await api.post('account/action', {
                            account: acc,
                            action: 'save_fields',
                            params: {
                                email: emailInput.value.trim(),
                                display_name: dispInput.value.trim(),
                                serial: snoInput.value.trim(),
                                blocked: parseInt(blockSelect.value, 10),
                                control_code: parseInt(ctlInput.value, 10)
                            }
                        }, csrf);
                        status.textContent = res.message;
                        renderAccountEditor(acc);
                    } catch (e) {
                        status.textContent = 'Error: ' + e.message;
                        saveFieldsBtn.disabled = false;
                    }
                };
                var idActionRow = document.createElement('div');
                idActionRow.className = 'omnidragon-flex-right';
                idActionRow.appendChild(saveFieldsBtn);
                idBox.appendChild(idActionRow);
                form.appendChild(idBox);

                // Password Management Box
                var pwBox = document.createElement('div');
                pwBox.className = 'omnidragon-section-box';
                pwBox.innerHTML = '<h5><i class="fas fa-key"></i> Password Management</h5>';
                var pwRow = document.createElement('div');
                pwRow.className = 'omnidragon-flex-row';

                var newPwLabel = document.createElement('label');
                newPwLabel.textContent = 'New Password';
                var newPwInput = document.createElement('input');
                newPwInput.type = 'password';
                newPwLabel.appendChild(newPwInput);
                pwRow.appendChild(newPwLabel);

                var confPwLabel = document.createElement('label');
                confPwLabel.textContent = 'Confirm Password';
                var confPwInput = document.createElement('input');
                confPwInput.type = 'password';
                confPwLabel.appendChild(confPwInput);
                pwRow.appendChild(confPwLabel);

                var genPwBtn = document.createElement('button');
                genPwBtn.type = 'button';
                genPwBtn.className = 'omnidragon-btn-secondary';
                genPwBtn.textContent = '🎲 Generate';
                genPwBtn.onclick = function () {
                    var rnd = Math.random().toString(36).substring(2, 10);
                    newPwInput.type = 'text';
                    confPwInput.type = 'text';
                    newPwInput.value = rnd;
                    confPwInput.value = rnd;
                };
                pwRow.appendChild(genPwBtn);

                var applyPwBtn = document.createElement('button');
                applyPwBtn.type = 'button';
                applyPwBtn.className = 'omnidragon-btn-action';
                applyPwBtn.textContent = 'Update Password';
                applyPwBtn.onclick = async function () {
                    var p1 = newPwInput.value.trim();
                    var p2 = confPwInput.value.trim();
                    if (!p1) return alert('Enter a new password.');
                    if (p1 !== p2) return alert('Passwords do not match.');
                    if (!confirm('Update password for account ' + acc + '?')) return;
                    status.textContent = 'Updating password…';
                    try {
                        var res = await api.post('account/action', {
                            account: acc,
                            action: 'password',
                            params: {password: p1, confirm: p2}
                        }, csrf);
                        status.textContent = res.message;
                        newPwInput.value = '';
                        confPwInput.value = '';
                    } catch (e) { status.textContent = e.message; }
                };
                pwRow.appendChild(applyPwBtn);
                pwBox.appendChild(pwRow);
                form.appendChild(pwBox);

                // VIP Management Box
                var vipBox = document.createElement('div');
                vipBox.className = 'omnidragon-section-box';
                vipBox.innerHTML = '<h5><i class="fas fa-crown"></i> VIP Subscription</h5>';
                var vipRow = document.createElement('div');
                vipRow.className = 'omnidragon-flex-row';

                var vipLvlLabel = document.createElement('label');
                vipLvlLabel.textContent = 'VIP Tier';
                var vipLvlSelect = document.createElement('select');
                var vRanks = ext.vip_ranks || {0: 'Normal account', 1: 'Bronze VIP', 2: 'Silver VIP', 3: 'Gold VIP'};
                Object.keys(vRanks).forEach(function (vId) {
                    var vOpt = document.createElement('option');
                    vOpt.value = vId;
                    vOpt.textContent = vId + ': ' + vRanks[vId];
                    if (parseInt(vId, 10) === (ext.vip_level || 0)) vOpt.selected = true;
                    vipLvlSelect.appendChild(vOpt);
                });
                vipLvlLabel.appendChild(vipLvlSelect);
                vipRow.appendChild(vipLvlLabel);

                var vipExpLabel = document.createElement('label');
                vipExpLabel.textContent = 'Expiration Date';
                var vipExpInput = document.createElement('input');
                vipExpInput.type = 'text';
                vipExpInput.value = ext.vip_expiry || '';
                vipExpInput.placeholder = 'YYYY-MM-DD HH:MM:SS';
                vipExpLabel.appendChild(vipExpInput);
                vipRow.appendChild(vipExpLabel);

                var applyVipBtn = document.createElement('button');
                applyVipBtn.type = 'button';
                applyVipBtn.className = 'omnidragon-btn-action';
                applyVipBtn.textContent = 'Update VIP';
                applyVipBtn.onclick = async function () {
                    status.textContent = 'Updating VIP…';
                    try {
                        var res = await api.post('account/action', {
                            account: acc,
                            action: 'vip',
                            params: {vip_level: parseInt(vipLvlSelect.value, 10), vip_expiry: vipExpInput.value.trim()}
                        }, csrf);
                        status.textContent = res.message;
                        renderAccountEditor(acc);
                    } catch (e) { status.textContent = e.message; }
                };
                vipRow.appendChild(applyVipBtn);
                vipBox.appendChild(vipRow);
                form.appendChild(vipBox);

                // Moderation & Bans Box
                var banBox = document.createElement('div');
                banBox.className = 'omnidragon-section-box';
                var isBlocked = ext.blocked || (snap.state && String(snap.state.block_code) === '1');
                banBox.innerHTML = '<h5><i class="fas fa-shield-alt"></i> Account Moderation · Status: '
                    + (isBlocked ? '<span class="omnidragon-status-pill omnidragon-status-banned">BANNED</span>' : '<span class="omnidragon-status-pill omnidragon-status-online">ACTIVE</span>') + '</h5>';

                var banRow = document.createElement('div');
                banRow.className = 'omnidragon-flex-row';

                if (isBlocked) {
                    var unbanBtn = document.createElement('button');
                    unbanBtn.type = 'button';
                    unbanBtn.className = 'omnidragon-btn-action omnidragon-btn-unstick';
                    unbanBtn.textContent = '🟢 Lift Ban / Unban Account';
                    unbanBtn.onclick = async function () {
                        if (!confirm('Lift ban and restore access for account ' + acc + '?')) return;
                        status.textContent = 'Unbanning account…';
                        try {
                            var res = await api.post('account/action', {account: acc, action: 'unban'}, csrf);
                            status.textContent = res.message;
                            renderAccountEditor(acc);
                        } catch (e) { status.textContent = e.message; }
                    };
                    banRow.appendChild(unbanBtn);
                } else {
                    var reasonLabel = document.createElement('label');
                    reasonLabel.textContent = 'Ban Reason';
                    var reasonInput = document.createElement('input');
                    reasonInput.type = 'text';
                    reasonInput.value = 'Rules violation';
                    reasonLabel.appendChild(reasonInput);
                    banRow.appendChild(reasonLabel);

                    var daysLabel = document.createElement('label');
                    daysLabel.textContent = 'Duration (0 = Permanent)';
                    var daysInput = document.createElement('input');
                    daysInput.type = 'number';
                    daysInput.min = '0';
                    daysInput.value = '0';
                    daysLabel.appendChild(daysInput);
                    banRow.appendChild(daysLabel);

                    var banBtn = document.createElement('button');
                    banBtn.type = 'button';
                    banBtn.className = 'omnidragon-btn-action omnidragon-btn-danger';
                    banBtn.textContent = '🔴 Ban Account';
                    banBtn.onclick = async function () {
                        if (!confirm('Ban account ' + acc + ' for ' + daysInput.value + ' days?')) return;
                        status.textContent = 'Banning account…';
                        try {
                            var res = await api.post('account/action', {
                                account: acc,
                                action: 'ban',
                                params: {days: parseInt(daysInput.value, 10), reason: reasonInput.value.trim()}
                            }, csrf);
                            status.textContent = res.message;
                            renderAccountEditor(acc);
                        } catch (e) { status.textContent = e.message; }
                    };
                    banRow.appendChild(banBtn);
                }
                banBox.appendChild(banRow);
                form.appendChild(banBox);

                // Quick Balance Adjustment Tool
                var adjBox = document.createElement('div');
                adjBox.className = 'omnidragon-section-box';
                adjBox.innerHTML = '<h5><i class="fas fa-coins"></i> Quick Balance Adjuster</h5>';
                var adjRow = document.createElement('div');
                adjRow.className = 'omnidragon-flex-row';

                var adjCurrLabel = document.createElement('label');
                adjCurrLabel.textContent = 'Currency';
                var adjCurrSelect = document.createElement('select');
                ['wcoinc', 'wcoinp', 'goblinpoint', 'ruud'].forEach(function (c) {
                    var o = document.createElement('option');
                    o.value = c;
                    o.textContent = c.toUpperCase();
                    adjCurrSelect.appendChild(o);
                });
                adjCurrLabel.appendChild(adjCurrSelect);
                adjRow.appendChild(adjCurrLabel);

                var adjModeLabel = document.createElement('label');
                adjModeLabel.textContent = 'Action';
                var adjModeSelect = document.createElement('select');
                [
                    {val: 'add', text: '+ Add Credits'},
                    {val: 'subtract', text: '- Subtract Credits'},
                    {val: 'set', text: '= Set Amount'}
                ].forEach(function (m) {
                    var o = document.createElement('option');
                    o.value = m.val;
                    o.textContent = m.text;
                    adjModeSelect.appendChild(o);
                });
                adjModeLabel.appendChild(adjModeSelect);
                adjRow.appendChild(adjModeLabel);

                var adjAmtLabel = document.createElement('label');
                adjAmtLabel.textContent = 'Amount';
                var adjAmtInput = document.createElement('input');
                adjAmtInput.type = 'number';
                adjAmtInput.min = '0';
                adjAmtInput.value = '1000';
                adjAmtLabel.appendChild(adjAmtInput);
                adjRow.appendChild(adjAmtLabel);

                var applyAdjBtn = document.createElement('button');
                applyAdjBtn.type = 'button';
                applyAdjBtn.className = 'omnidragon-btn-action omnidragon-btn-maker';
                applyAdjBtn.textContent = 'Apply Balance Change';
                applyAdjBtn.onclick = async function () {
                    var amt = parseInt(adjAmtInput.value, 10);
                    if (isNaN(amt) || amt < 0) return alert('Enter a valid non-negative amount.');
                    status.textContent = 'Adjusting balance…';
                    try {
                        var res = await api.post('account/action', {
                            account: acc,
                            action: 'balance_adjust',
                            params: {currency: adjCurrSelect.value, mode: adjModeSelect.value, amount: amt}
                        }, csrf);
                        status.textContent = res.message;
                        renderAccountEditor(acc);
                    } catch (e) { status.textContent = e.message; }
                };
                adjRow.appendChild(applyAdjBtn);
                adjBox.appendChild(adjRow);
                form.appendChild(adjBox);

                var balanceSnaps = {};
                var balInputs = {};
                if (configuredCurrencies && configuredCurrencies.length) {
                    var balBox = document.createElement('div');
                    balBox.className = 'omnidragon-section-box';
                    balBox.innerHTML = '<h5><i class="fas fa-coins"></i> Currencies & Balances</h5>';

                    var balGrid = document.createElement('div');
                    balGrid.className = 'omnidragon-stats-grid';

                    for (var i = 0; i < configuredCurrencies.length; i++) {
                        var curr = configuredCurrencies[i];
                        try {
                            var bSnap = await api.read('snapshot', {account: acc, type: 'balance', currency: curr});
                            if (bSnap && bSnap.state) {
                                balanceSnaps[curr] = bSnap;
                                var bLabel = document.createElement('label');
                                bLabel.textContent = curr.toUpperCase();
                                var bInput = document.createElement('input');
                                bInput.type = 'number';
                                bInput.name = 'balance_' + curr;
                                bInput.min = '0';
                                bInput.value = bSnap.state.value || '0';
                                bInput.dataset.original = bInput.value;
                                bInput.addEventListener('input', function () {
                                    if (saveBtn) { saveBtn.disabled = false; saveBtn.textContent = 'Save account'; }
                                });
                                bLabel.appendChild(bInput);
                                balGrid.appendChild(bLabel);
                                balInputs[curr] = bInput;
                            }
                        } catch (e) {}
                    }
                    balBox.appendChild(balGrid);
                    form.appendChild(balBox);
                }

                editorPane.appendChild(form);

                [emailInput, blockSelect].forEach(function (el) {
                    el.addEventListener('input', function () {
                        if (saveBtn) {
                            saveBtn.disabled = false;
                            saveBtn.textContent = 'Save account';
                        }
                    });
                });

                if (saveBtn) {
                    saveBtn.disabled = false;
                    saveBtn.textContent = 'Save account';
                    saveBtn.onclick = async function () {
                        if (saveBtn.disabled) return;
                        status.textContent = 'Saving account ' + acc + '…';
                        saveBtn.disabled = true;
                        saveBtn.textContent = 'Saving…';
                        try {
                            var operations = [
                                {
                                    type: 'account-fields',
                                    expected_version: snap.expected_version,
                                    fields: {
                                        email: emailInput.value.trim(),
                                        block_code: blockSelect.value
                                    }
                                }
                            ];
                            Object.keys(balInputs).forEach(function (curr) {
                                var bInput = balInputs[curr];
                                if (bInput && bInput.value.trim() !== bInput.dataset.original) {
                                    operations.push({
                                        type: 'balance',
                                        currency: curr,
                                        character: null,
                                        expected_version: balanceSnaps[curr].expected_version,
                                        value: bInput.value.trim()
                                    });
                                }
                            });
                            var draft = {
                                account: acc,
                                idempotency_key: 'ze-' + Date.now() + '-' + Math.random().toString(36).substring(2, 10),
                                operations: operations
                            };
                            var result = await api.post('save', draft, csrf);
                            status.textContent = 'Account ' + acc + ' saved successfully (' + result.operations + ' ops).';
                            saveBtn.textContent = 'Saved';
                            saveBtn.disabled = true;
                            openAccount(acc, selectedCharacter, false);
                        } catch (err) {
                            status.textContent = 'Save failed: ' + err.message;
                            saveBtn.disabled = false;
                            saveBtn.textContent = 'Retry save';
                        }
                    };
                }
                status.textContent = 'Account settings ready for ' + acc + '.';
            } catch (err) {
                if (editorPane) {
                    editorPane.replaceChildren();
                    var errP = document.createElement('p');
                    errP.textContent = 'Account editing unavailable: ' + err.message;
                    editorPane.appendChild(errP);
                }
                status.textContent = err.message;
                if (saveBtn) { saveBtn.disabled = true; saveBtn.textContent = 'Save unavailable'; }
            }
        }

        async function openItemMakerModal(acc, targetType, charName, initialSlot, initialProps, onDone, vaultNumber) {
            if (!itemWritesEnabled) {
                status.textContent = "Item Maker writes unavailable: atomic SDK edit and snapshot contracts are not verified.";
                return;
            }
            var overlay = document.createElement('div');
            overlay.className = 'omnidragon-modal-overlay';

            var modal = document.createElement('div');
            modal.className = 'omnidragon-modal';

            var mHeader = document.createElement('div');
            mHeader.className = 'omnidragon-modal-header';
            var mTitle = document.createElement('h4');
            mTitle.innerHTML = 'MU Online Item Maker · ' + (targetType === 'warehouse' ? 'Warehouse Vault' : (targetType === 'ext_warehouse' ? ('Additional Vault (Page ' + (vaultNumber || 1) + ')') : ('Inventory (' + (charName || '') + ')')));
            mHeader.appendChild(mTitle);

            var closeBtn = document.createElement('button');
            closeBtn.type = 'button';
            closeBtn.className = 'omnidragon-modal-close';
            closeBtn.innerHTML = '&times;';
            closeBtn.onclick = function () { overlay.remove(); };
            mHeader.appendChild(closeBtn);
            modal.appendChild(mHeader);

            var mBody = document.createElement('div');
            mBody.className = 'omnidragon-modal-body';

            var layout = document.createElement('div');
            layout.className = 'omnidragon-maker-layout';

            var formDiv = document.createElement('div');
            formDiv.className = 'omnidragon-maker-form';

            var previewCol = document.createElement('div');
            previewCol.className = 'omnidragon-maker-preview-box';

            var prevTitle = document.createElement('h5');
            prevTitle.textContent = 'Live Tooltip Preview';
            prevTitle.className = 'omnidragon-maker-prev-title';
            previewCol.appendChild(prevTitle);

            var prevTt = document.createElement('div');
            prevTt.className = 'omnidragon-maker-preview-tt';
            prevTt.innerHTML = '<span>Configuring item…</span>';
            previewCol.appendChild(prevTt);

            var prevHex = document.createElement('div');
            prevHex.className = 'omnidragon-maker-hex';
            prevHex.textContent = 'HEX: —';
            previewCol.appendChild(prevHex);

            layout.appendChild(formDiv);
            layout.appendChild(previewCol);
            mBody.appendChild(layout);
            modal.appendChild(mBody);

            var mFooter = document.createElement('div');
            mFooter.className = 'omnidragon-modal-footer';

            var cancelBtn = document.createElement('button');
            cancelBtn.type = 'button';
            cancelBtn.className = 'omnidragon-btn-secondary';
            cancelBtn.textContent = 'Cancel';
            cancelBtn.onclick = function () { overlay.remove(); };
            mFooter.appendChild(cancelBtn);

            var isEditMode = Boolean(initialProps && initialSlot >= 0);
            var injectBtn = document.createElement('button');
            injectBtn.type = 'button';
            injectBtn.className = 'omnidragon-btn-cta';
            injectBtn.textContent = isEditMode ? ('💾 Save Changes to Slot ' + initialSlot) : '⚡ Inject Item into Slot';
            mFooter.appendChild(injectBtn);

            var errorBanner = document.createElement('div');
            errorBanner.className = 'omnidragon-alert-danger';
            errorBanner.style.display = 'none';
            errorBanner.style.marginBottom = '12px';
            mBody.insertBefore(errorBanner, mBody.firstChild);

            modal.appendChild(mFooter);
            overlay.appendChild(modal);
            document.body.appendChild(overlay);

            var defaultGroupForSlot = 0;
            if (targetType === 'inventory' && initialSlot >= 0 && initialSlot < 12) {
                var equipCategoryMap = {
                    0: 0,  // Weapon 1 -> Swords
                    1: 6,  // Shield / W2 -> Shields
                    2: 7,  // Helm -> Helms
                    3: 8,  // Armor -> Armors
                    4: 9,  // Pants -> Pants
                    5: 10, // Gloves -> Gloves
                    6: 11, // Boots -> Boots
                    7: 12, // Wings -> Wings
                    8: 13, // Pet -> Misc
                    9: 13, // Pendant -> Misc
                    10: 13, // Ring 1 -> Misc
                    11: 13  // Ring 2 -> Misc
                };
                if (equipCategoryMap[initialSlot] !== undefined) {
                    defaultGroupForSlot = equipCategoryMap[initialSlot];
                }
            }
            var currentGroup = initialProps ? (initialProps.group || 0) : defaultGroupForSlot;
            var catalogData = await api.read('catalog', {group: currentGroup});
            var categories = (catalogData && catalogData.categories) ? catalogData.categories : {};
            var itemsList = (catalogData && catalogData.items) ? catalogData.items : [];

            var state = {
                group: currentGroup,
                index: initialProps ? (initialProps.index || 0) : (itemsList[0] ? itemsList[0].index : 0),
                level: initialProps ? (initialProps.level || 0) : 13,
                durability: initialProps ? (initialProps.durability || 255) : (itemsList[0] ? itemsList[0].max_durability : 255),
                skill: initialProps ? !!initialProps.skill : true,
                luck: initialProps ? !!initialProps.luck : true,
                additional: initialProps ? (initialProps.additional || 0) : 7,
                excellent: initialProps ? (initialProps.excellent || 0) : 63,
                ancient: initialProps ? (initialProps.ancient || 0) : 0,
                harmony: initialProps ? (initialProps.harmony || 0) : 0,
                option380: initialProps ? !!initialProps.option380 : false,
                sockets: initialProps && initialProps.sockets ? initialProps.sockets : [255, 255, 255, 255, 255],
                serial: initialProps ? (initialProps.serial || '') : String(Math.floor(10000000 + Math.random() * 89999999)),
                slot: initialSlot !== undefined ? initialSlot : -1
            };

            var row1 = document.createElement('div');
            row1.className = 'omnidragon-maker-row';

            var catLabel = document.createElement('label');
            catLabel.textContent = 'Category';
            var catSelect = document.createElement('select');
            Object.keys(categories).forEach(function (gId) {
                var opt = document.createElement('option');
                opt.value = gId;
                opt.textContent = gId + ': ' + categories[gId];
                if (parseInt(gId, 10) === state.group) opt.selected = true;
                catSelect.appendChild(opt);
            });
            catLabel.appendChild(catSelect);
            row1.appendChild(catLabel);

            var itemLabel = document.createElement('label');
            itemLabel.textContent = 'Item';
            var itemSelect = document.createElement('select');
            function populateItems(items) {
                itemSelect.replaceChildren();
                items.forEach(function (it) {
                    var opt = document.createElement('option');
                    opt.value = it.index;
                    opt.textContent = '(' + it.index + ') ' + it.name + ' [' + it.width + 'x' + it.height + ']';
                    if (it.index === state.index) opt.selected = true;
                    itemSelect.appendChild(opt);
                });
            }
            populateItems(itemsList);
            itemLabel.appendChild(itemSelect);
            row1.appendChild(itemLabel);
            formDiv.appendChild(row1);

            catSelect.onchange = async function () {
                state.group = parseInt(catSelect.value, 10);
                var newData = await api.read('catalog', {group: state.group});
                itemsList = (newData && newData.items) ? newData.items : [];
                state.index = itemsList[0] ? itemsList[0].index : 0;
                populateItems(itemsList);
                if (itemsList[0] && itemsList[0].max_durability) {
                    state.durability = itemsList[0].max_durability;
                    durInput.value = state.durability;
                }
                triggerPreview();
            };

            itemSelect.onchange = function () {
                state.index = parseInt(itemSelect.value, 10);
                var found = itemsList.find(function (it) { return it.index === state.index; });
                if (found && found.max_durability) {
                    state.durability = found.max_durability;
                    durInput.value = state.durability;
                }
                triggerPreview();
            };

            var row2 = document.createElement('div');
            row2.className = 'omnidragon-maker-row';

            var lvlLabel = document.createElement('label');
            lvlLabel.textContent = 'Level (+0 to +15)';
            var lvlInput = document.createElement('input');
            lvlInput.type = 'number';
            lvlInput.min = '0';
            lvlInput.max = '15';
            lvlInput.value = String(state.level);
            lvlInput.oninput = function () { state.level = parseInt(lvlInput.value, 10) || 0; triggerPreview(); };
            lvlLabel.appendChild(lvlInput);
            row2.appendChild(lvlLabel);

            var durLabel = document.createElement('label');
            durLabel.textContent = 'Durability';
            var durInput = document.createElement('input');
            durInput.type = 'number';
            durInput.min = '0';
            durInput.max = '255';
            durInput.value = String(state.durability);
            durInput.oninput = function () { state.durability = parseInt(durInput.value, 10) || 255; triggerPreview(); };
            durLabel.appendChild(durInput);
            row2.appendChild(durLabel);

            var optLabel = document.createElement('label');
            optLabel.textContent = 'Additional Option';
            var optSelect = document.createElement('select');
            [0, 1, 2, 3, 4, 5, 6, 7].forEach(function (optVal) {
                var o = document.createElement('option');
                o.value = optVal;
                o.textContent = '+' + (optVal * 4);
                if (optVal === state.additional) o.selected = true;
                optSelect.appendChild(o);
            });
            optSelect.onchange = function () { state.additional = parseInt(optSelect.value, 10); triggerPreview(); };
            optLabel.appendChild(optSelect);
            row2.appendChild(optLabel);
            formDiv.appendChild(row2);

            var row3 = document.createElement('div');
            row3.className = 'omnidragon-flex-row';

            var skillCheck = document.createElement('input');
            skillCheck.type = 'checkbox';
            skillCheck.checked = state.skill;
            skillCheck.onchange = function () { state.skill = skillCheck.checked; triggerPreview(); };
            var skillLbl = document.createElement('label');
            skillLbl.className = 'omnidragon-exc-label';
            skillLbl.appendChild(skillCheck);
            skillLbl.appendChild(document.createTextNode(' Weapon Skill'));
            row3.appendChild(skillLbl);

            var luckCheck = document.createElement('input');
            luckCheck.type = 'checkbox';
            luckCheck.checked = state.luck;
            luckCheck.onchange = function () { state.luck = luckCheck.checked; triggerPreview(); };
            var luckLbl = document.createElement('label');
            luckLbl.className = 'omnidragon-exc-label';
            luckLbl.appendChild(luckCheck);
            luckLbl.appendChild(document.createTextNode(' +Luck (Crit +5%)'));
            row3.appendChild(luckLbl);

            var opt380Check = document.createElement('input');
            opt380Check.type = 'checkbox';
            opt380Check.checked = state.option380;
            opt380Check.onchange = function () { state.option380 = opt380Check.checked; triggerPreview(); };
            var opt380Lbl = document.createElement('label');
            opt380Lbl.className = 'omnidragon-exc-label';
            opt380Lbl.appendChild(opt380Check);
            opt380Lbl.appendChild(document.createTextNode(' 380 Pink Option'));
            row3.appendChild(opt380Lbl);
            formDiv.appendChild(row3);

            var excHeader = document.createElement('div');
            excHeader.className = 'omnidragon-flex-between';
            var excTitle = document.createElement('span');
            excTitle.textContent = 'EXCELLENT OPTIONS';
            excTitle.className = 'omnidragon-exc-title';
            excHeader.appendChild(excTitle);

            var excBtnBox = document.createElement('div');
            excBtnBox.className = 'omnidragon-flex-row';

            var excChecks = [];
            var excLabels = [
                'Option 1 (Mana/Zen)',
                'Option 2 (Life/Def Rate)',
                'Option 3 (Speed/Reflect)',
                'Option 4 (Damage +2% / Dec 4%)',
                'Option 5 (Damage/20 / Mana +4%)',
                'Option 6 (Exc Rate +10% / HP +4%)'
            ];

            var btnAll = document.createElement('button');
            btnAll.type = 'button';
            btnAll.className = 'omnidragon-btn-secondary omnidragon-btn-mini';
            btnAll.textContent = 'All 6';
            btnAll.onclick = function () {
                state.excellent = 63;
                excChecks.forEach(function (c) { c.checked = true; });
                triggerPreview();
            };
            excBtnBox.appendChild(btnAll);

            var btnNone = document.createElement('button');
            btnNone.type = 'button';
            btnNone.className = 'omnidragon-btn-secondary omnidragon-btn-mini';
            btnNone.textContent = 'None';
            btnNone.onclick = function () {
                state.excellent = 0;
                excChecks.forEach(function (c) { c.checked = false; });
                triggerPreview();
            };
            excBtnBox.appendChild(btnNone);
            excHeader.appendChild(excBtnBox);
            formDiv.appendChild(excHeader);

            var excGrid = document.createElement('div');
            excGrid.className = 'omnidragon-exc-grid';
            for (var bi = 0; bi < 6; bi++) {
                (function (bitIndex) {
                    var bitVal = 1 << bitIndex;
                    var chk = document.createElement('input');
                    chk.type = 'checkbox';
                    chk.checked = (state.excellent & bitVal) !== 0;
                    chk.onchange = function () {
                        if (chk.checked) state.excellent |= bitVal;
                        else state.excellent &= ~bitVal;
                        triggerPreview();
                    };
                    excChecks.push(chk);
                    var l = document.createElement('label');
                    l.className = 'omnidragon-exc-label';
                    l.appendChild(chk);
                    l.appendChild(document.createTextNode(' ' + excLabels[bitIndex]));
                    excGrid.appendChild(l);
                })(bi);
            }
            formDiv.appendChild(excGrid);

            var row5 = document.createElement('div');
            row5.className = 'omnidragon-maker-row';

            var ancLabel = document.createElement('label');
            ancLabel.textContent = 'Ancient Tier';
            var ancSelect = document.createElement('select');
            [
                {val: 0, text: 'None (Normal)'},
                {val: 5, text: 'Tier 1 (+5 Stamina)'},
                {val: 10, text: 'Tier 2 (+10 Stamina)'}
            ].forEach(function (anc) {
                var o = document.createElement('option');
                o.value = anc.val;
                o.textContent = anc.text;
                if (anc.val === state.ancient) o.selected = true;
                ancSelect.appendChild(o);
            });
            ancSelect.onchange = function () { state.ancient = parseInt(ancSelect.value, 10); triggerPreview(); };
            ancLabel.appendChild(ancSelect);
            row5.appendChild(ancLabel);

            var serLabel = document.createElement('label');
            serLabel.textContent = 'Serial Number';
            var serBox = document.createElement('div');
            serBox.className = 'omnidragon-flex-row';
            var serInput = document.createElement('input');
            serInput.type = 'text';
            serInput.value = state.serial;
            serInput.className = 'omnidragon-flex-grow';
            serInput.oninput = function () { state.serial = serInput.value.trim(); triggerPreview(); };
            var rndBtn = document.createElement('button');
            rndBtn.type = 'button';
            rndBtn.className = 'omnidragon-btn-secondary';
            rndBtn.textContent = '🎲';
            rndBtn.title = 'Generate new random serial';
            rndBtn.onclick = function () {
                state.serial = String(Math.floor(10000000 + Math.random() * 89999999));
                serInput.value = state.serial;
                triggerPreview();
            };
            serBox.appendChild(serInput);
            serBox.appendChild(rndBtn);
            serLabel.appendChild(serBox);
            row5.appendChild(serLabel);

            var slotLabel = document.createElement('label');
            slotLabel.textContent = 'Slot (-1 = Auto-place)';
            var slotInput = document.createElement('input');
            slotInput.type = 'number';
            slotInput.min = '-1';
            slotInput.max = '239';
            slotInput.value = String(state.slot);
            slotInput.oninput = function () { state.slot = parseInt(slotInput.value, 10); };
            slotLabel.appendChild(slotInput);
            row5.appendChild(slotLabel);

            formDiv.appendChild(row5);

            var previewTimer = null;
            async function triggerPreview() {
                if (previewTimer) clearTimeout(previewTimer);
                previewTimer = setTimeout(async function () {
                    try {
                        var res = await api.post('item/preview', {
                            group: state.group,
                            index: state.index,
                            level: state.level,
                            durability: state.durability,
                            skill: state.skill,
                            luck: state.luck,
                            additional: state.additional,
                            excellent: state.excellent,
                            ancient: state.ancient,
                            harmony: state.harmony,
                            option380: state.option380,
                            sockets: state.sockets,
                            serial: state.serial
                        }, csrf);
                        if (res && res.item) {
                            if (res.item.tooltip_html) {
                                prevTt.innerHTML = res.item.tooltip_html;
                            }
                            if (res.hex) {
                                prevHex.textContent = 'Size: ' + (res.item.width || 1) + '×' + (res.item.height || 1) + ' · HEX: ' + res.hex;
                            }
                        }
                    } catch (e) {
                        prevTt.innerHTML = '<span style="color:#f87171">Preview error: ' + e.message + '</span>';
                    }
                }, 80);
            }

            triggerPreview();

            injectBtn.onclick = async function () {
                errorBanner.style.display = 'none';
                injectBtn.disabled = true;
                injectBtn.textContent = isEditMode ? 'Saving…' : 'Injecting…';
                var mutationAction = isEditMode ? 'update' : 'insert';
                try {
                    var mutatePayload = {
                        account: acc,
                        target: targetType,
                        character: charName,
                        slot: parseInt(state.slot, 10),
                        action: mutationAction,
                        item: {
                            group: state.group,
                            index: state.index,
                            level: state.level,
                            durability: state.durability,
                            skill: state.skill,
                            luck: state.luck,
                            additional: state.additional,
                            excellent: state.excellent,
                            ancient: state.ancient,
                            harmony: state.harmony,
                            option380: state.option380,
                            sockets: state.sockets,
                            serial: state.serial
                        }
                    };
                    if (targetType === 'ext_warehouse') {
                        mutatePayload.vault = vaultNumber ? parseInt(vaultNumber, 10) : 1;
                    }
                    var mutateRes = await api.post('item/mutate', mutatePayload, csrf);
                    status.textContent = mutateRes.message;
                    overlay.remove();
                    if (typeof onDone === 'function') onDone();
                } catch (err) {
                    var failMsg = (isEditMode ? 'Item update failed: ' : 'Item injection failed: ') + err.message;
                    status.textContent = failMsg;
                    errorBanner.textContent = failMsg;
                    errorBanner.style.display = 'block';
                    injectBtn.disabled = false;
                    injectBtn.textContent = isEditMode ? 'Retry Save' : 'Retry Injection';
                }
            };
        }

        function renderItemDetailCard(parent, item, slotLabel, targetType, charName, slotIdx, onRefresh, vaultNumber) {
            if (!parent || !item) return;
            parent.replaceChildren();
            var card = document.createElement('div');
            card.className = 'omnidragon-item-card-inner';

            var header = document.createElement('div');
            header.className = 'omnidragon-item-card-header';
            if (item.image) {
                var img = document.createElement('img');
                img.src = item.image;
                img.alt = item.name || 'Item';
                img.className = 'omnidragon-item-card-img';
                header.appendChild(img);
            }
            var titleBox = document.createElement('div');
            var title = document.createElement('h5');
            title.textContent = item.title || item.name || 'Unknown Item';
            if (item.color_hex) setStyle(title, 'color', item.color_hex);
            var meta = document.createElement('span');
            meta.className = 'omnidragon-code-sm';
            meta.textContent = 'Group ' + item.group + ', Index ' + item.index + ' · Size: ' + (item.width || 1) + '×' + (item.height || 1) + ' · Slot: ' + slotLabel;
            titleBox.appendChild(title);
            titleBox.appendChild(meta);
            header.appendChild(titleBox);
            card.appendChild(header);

            if (item.tooltip_html) {
                var ttBox = document.createElement('div');
                ttBox.className = 'omnidragon-item-card-tooltip';
                ttBox.innerHTML = item.tooltip_html;
                card.appendChild(ttBox);
            }

            var footer = document.createElement('div');
            footer.className = 'omnidragon-item-card-footer';
            footer.innerHTML = '<span class="omnidragon-code-sm">Serial: ' + (item.serial || '0') + ' · Hex: ' + (item.raw_hex || '').substring(0, 16) + '…</span>';
            card.appendChild(footer);

            if (targetType && slotIdx !== undefined) {
                var actionsDiv = document.createElement('div');
                actionsDiv.className = 'omnidragon-flex-row';

                var editBtn = document.createElement('button');
                editBtn.type = 'button';
                editBtn.className = 'omnidragon-btn-action omnidragon-btn-maker';
                editBtn.textContent = '🛠️ Edit in Item Maker';
                editBtn.onclick = function () {
                    openItemMakerModal(account, targetType, charName, slotIdx, item, onRefresh, vaultNumber);
                };
                editBtn.disabled = !itemWritesEnabled; actionsDiv.appendChild(editBtn);

                var delBtn = document.createElement('button');
                delBtn.type = 'button';
                delBtn.className = 'omnidragon-btn-action omnidragon-btn-danger';
                delBtn.textContent = '🗑️ Delete';
                delBtn.onclick = async function () {
                    if (!confirm('Delete ' + (item.title || item.name) + ' from slot ' + slotIdx + '?')) return;
                    status.textContent = 'Deleting item…';
                    try {
                        var delPayload = {
                            account: account,
                            target: targetType,
                            character: charName,
                            slot: slotIdx,
                            action: 'delete'
                        };
                        if (targetType === 'ext_warehouse') {
                            delPayload.vault = vaultNumber ? parseInt(vaultNumber, 10) : 1;
                        }
                        var res = await api.post('item/mutate', delPayload, csrf);
                        status.textContent = res.message;
                        if (typeof onRefresh === 'function') onRefresh();
                    } catch (e) {
                        status.textContent = e.message;
                    }
                };
                delBtn.disabled = !itemWritesEnabled; actionsDiv.appendChild(delBtn);
                card.appendChild(actionsDiv);
            }

            parent.appendChild(card);
        }

        function buildOccupancyGrid(items, totalCols, totalRows, slotOffset) {
            var occupancy = [];
            for (var r = 0; r < totalRows; r++) {
                var row = [];
                for (var c = 0; c < totalCols; c++) {
                    row.push(null);
                }
                occupancy.push(row);
            }

            var keys = Object.keys(items || {});
            keys.forEach(function (k) {
                var rawSlot = parseInt(k, 10);
                var relSlot = rawSlot - (slotOffset || 0);
                if (relSlot < 0 || relSlot >= totalCols * totalRows) return;
                var item = items[rawSlot];
                if (!item) return;

                var w = Math.max(1, Math.min(totalCols, item.width || 1));
                var h = Math.max(1, Math.min(totalRows, item.height || 1));
                var x0 = relSlot % totalCols;
                var y0 = Math.floor(relSlot / totalCols);

                w = Math.min(w, totalCols - x0);
                h = Math.min(h, totalRows - y0);

                for (var dy = 0; dy < h; dy++) {
                    for (var dx = 0; dx < w; dx++) {
                        var cy = y0 + dy;
                        var cx = x0 + dx;
                        if (!occupancy[cy][cx]) {
                            occupancy[cy][cx] = {
                                rootSlot: rawSlot,
                                relSlot: relSlot,
                                item: item,
                                isRoot: (dx === 0 && dy === 0),
                                w: w,
                                h: h
                            };
                        }
                    }
                }
            });

            return occupancy;
        }

        async function renderCharacterInventory(acc, charName) {
            if (!editorPane) return;
            editorPane.replaceChildren();
            editorPane.hidden = false;
            var loading = document.createElement('p');
            loading.textContent = 'Loading equipment and bag for ' + charName + '…';
            editorPane.appendChild(loading);
            try {
                var snap = await api.read('snapshot', {account: acc, type: 'inventory', character: charName});
                if (!snap || acc.trim().toLowerCase() !== account.trim().toLowerCase() || (selectedCharacter && charName.trim().toLowerCase() !== selectedCharacter.trim().toLowerCase())) return;
                editorPane.replaceChildren();

                var header = document.createElement('div');
                header.className = 'omnidragon-pane-header';
                var heading = document.createElement('h4');
                heading.textContent = 'Equipment & Inventory · ' + charName;
                header.appendChild(heading);

                var backBtn = button(header, 'Back to Account', function () { openAccount(acc);
                });
                backBtn.className = 'omnidragon-btn-secondary';

                var editCharBtn = button(header, '⚙️ Edit Character Attributes', function () {
                    renderCharacterEditor(acc, charName);
                });
                editCharBtn.className = 'omnidragon-btn-action';

                var makerBtn = button(header, '🛠️ Open Item Maker', function () {
                    openItemMakerModal(acc, 'inventory', charName, -1, null, function () {
                        renderCharacterInventory(acc, charName);
                    });
                });
                makerBtn.className = 'omnidragon-btn-action omnidragon-btn-maker'; makerBtn.disabled = !itemWritesEnabled;
                editorPane.appendChild(header);

                var geometry = snap.geometry;
                if (!geometry || !geometry.width || !geometry.height || !Number.isInteger(geometry.offset)) throw new Error('Verified inventory geometry unavailable.');
                var equipment = (snap.state && snap.state.equipment) ? snap.state.equipment : {};
                var bag = (snap.state && snap.state.bag) ? snap.state.bag : {};

                var equipHeading = document.createElement('h5');
                equipHeading.className = 'omnidragon-section-heading';
                equipHeading.textContent = 'Equipped Items (Paperdoll)';
                editorPane.appendChild(equipHeading);

                var layoutRow = document.createElement('div');
                layoutRow.className = 'omnidragon-warehouse-layout';

                var paperdoll = document.createElement('div');
                paperdoll.className = 'omnidragon-paperdoll-grid';

                var detailContainer = document.createElement('div');
                detailContainer.className = 'omnidragon-item-detail-panel';
                detailContainer.innerHTML = '<div class="omnidragon-item-detail-empty"><i class="fas fa-tshirt"></i><p>Hover over or click equipped items or carried items to inspect full MU Online attributes.</p></div>';

                EQUIP_SLOTS.filter(function (slotDef) { return slotDef.slot < geometry.offset; }).forEach(function (slotDef) {
                    var slotIdx = slotDef.slot;
                    var item = equipment[slotIdx] || null;
                    var slotCell = document.createElement('div');
                    slotCell.className = 'omnidragon-equip-slot ' + (item ? 'has-item ' + (item.excellent ? 'omnidragon-item-excellent ' : '') + (item.ancient ? 'omnidragon-item-ancient' : '') : 'is-empty');
                    slotCell.dataset.slot = String(slotIdx);

                    if (item) {
                        slotCell.title = slotDef.label + ': ' + item.title;
                        if (item.image) {
                            var img = document.createElement('img');
                            img.className = 'omnidragon-slot-img';
                            img.src = item.image;
                            img.alt = item.name;
                            slotCell.appendChild(img);
                        }
                        if (item.level > 0) {
                            var lvl = document.createElement('span');
                            lvl.className = 'omnidragon-slot-level';
                            lvl.textContent = '+' + item.level;
                            slotCell.appendChild(lvl);
                        }
                        if (item.tooltip_html) {
                            attachTooltip(slotCell, item.tooltip_html);
                        }
                        slotCell.onclick = function () {
                            paperdoll.querySelectorAll('.omnidragon-equip-slot').forEach(function (n) { removeClass(n, 'is-selected'); });
                            addClass(slotCell, 'is-selected');
                            renderItemDetailCard(detailContainer, item, slotDef.label, 'inventory', charName, slotIdx, function () {
                                renderCharacterInventory(acc, charName);
                            });
                        };
                    } else {
                        slotCell.title = slotDef.label + ' (Empty - Click to craft in Item Maker)';
                        slotCell.innerHTML = '<span class="omnidragon-equip-label">' + slotDef.short + '</span>';
                        addClass(slotCell, 'omnidragon-cursor-pointer');
                        slotCell.onclick = function () {
                            openItemMakerModal(acc, 'inventory', charName, slotIdx, null, function () {
                                renderCharacterInventory(acc, charName);
                            });
                        };
                    }
                    paperdoll.appendChild(slotCell);
                });

                layoutRow.appendChild(paperdoll);
                layoutRow.appendChild(detailContainer);
                editorPane.appendChild(layoutRow);

                var bagHeading = document.createElement('h5');
                bagHeading.className = 'omnidragon-section-heading';
                bagHeading.textContent = 'Carried Inventory (' + geometry.width + ' x ' + geometry.height + ' Bag)';
                editorPane.appendChild(bagHeading);

                var bagGrid = document.createElement('div');
                bagGrid.className = 'omnidragon-bag-grid';
                bagGrid.style.gridTemplateColumns = 'repeat(' + geometry.width + ', 40px)';
                bagGrid.style.gridTemplateRows = 'repeat(' + geometry.height + ', 40px)';
                var bagOccupancy = buildOccupancyGrid(bag, geometry.width, geometry.height, 0);

                for (var by = 0; by < geometry.height; by++) {
                    for (var bx = 0; bx < geometry.width; bx++) {
                        var cellData = bagOccupancy[by][bx];
                        var curBSlot = by * geometry.width + bx;
                        var fullSlot = geometry.offset + curBSlot;

                        if (!cellData) {
                            var emptyCell = document.createElement('div');
                            emptyCell.className = 'omnidragon-slot omnidragon-slot-empty omnidragon-cursor-pointer';
                            emptyCell.style.gridColumn = (bx + 1) + ' / span 1';
                            emptyCell.style.gridRow = (by + 1) + ' / span 1';
                            emptyCell.title = 'Bag Slot ' + curBSlot + ' (Empty - Click to craft in Item Maker)';
                            emptyCell.textContent = '·';
                            (function (bSlotTarget) {
                                emptyCell.onclick = function () {
                                    openItemMakerModal(acc, 'inventory', charName, geometry.offset + bSlotTarget, null, function () {
                                        renderCharacterInventory(acc, charName);
                                    });
                                };
                            })(curBSlot);
                            bagGrid.appendChild(emptyCell);
                        } else if (cellData.isRoot) {
                            var bItem = cellData.item;
                            var itemCell = document.createElement('div');
                            itemCell.className = 'omnidragon-slot omnidragon-slot-occupied ' + (bItem.excellent ? 'omnidragon-item-excellent ' : '') + (bItem.ancient ? 'omnidragon-item-ancient' : '');
                            itemCell.style.gridColumn = (bx + 1) + ' / span ' + cellData.w;
                            itemCell.style.gridRow = (by + 1) + ' / span ' + cellData.h;
                            itemCell.title = 'Bag Slot ' + curBSlot + ' [' + cellData.w + '×' + cellData.h + ']: ' + bItem.title;
                            itemCell.dataset.slot = String(fullSlot);

                            if (cellData.w > 1 || cellData.h > 1) {
                                var dimBadge = document.createElement('span');
                                dimBadge.className = 'omnidragon-slot-dim';
                                dimBadge.textContent = cellData.w + '×' + cellData.h;
                                itemCell.appendChild(dimBadge);
                            }

                            if (bItem.image) {
                                var bImg = document.createElement('img');
                                bImg.className = 'omnidragon-slot-img';
                                bImg.src = bItem.image;
                                bImg.alt = bItem.name;
                                itemCell.appendChild(bImg);
                            }
                            if (bItem.level > 0) {
                                var bLvl = document.createElement('span');
                                bLvl.className = 'omnidragon-slot-level';
                                bLvl.textContent = '+' + bItem.level;
                                itemCell.appendChild(bLvl);
                            }
                            if (bItem.tooltip_html) {
                                attachTooltip(itemCell, bItem.tooltip_html);
                            }
                            (function (curBItem, curBSlotIdx, fullSlotIdx) {
                                itemCell.onclick = function () {
                                    bagGrid.querySelectorAll('.omnidragon-slot').forEach(function (n) { removeClass(n, 'is-selected'); });
                                    addClass(itemCell, 'is-selected');
                                    renderItemDetailCard(detailContainer, curBItem, 'Bag ' + curBSlotIdx, 'inventory', charName, fullSlotIdx, function () {
                                        renderCharacterInventory(acc, charName);
                                    });
                                };
                            })(bItem, curBSlot, fullSlot);
                            bagGrid.appendChild(itemCell);
                        }
                    }
                }
                editorPane.appendChild(bagGrid);
                status.textContent = 'Equipment & inventory loaded for ' + charName + '.';
            } catch (err) { status.textContent = err.message; if (editorPane) { editorPane.replaceChildren(); var errBox = document.createElement('div'); errBox.className = 'omnidragon-error-banner'; errBox.setAttribute('role', 'alert'); errBox.textContent = 'Failed to load inventory: ' + err.message; editorPane.appendChild(errBox); } }
        }

        form.addEventListener('submit', function (event) { event.preventDefault(); page = 1; search = {kind: form.elements.kind.value, q: form.elements.q.value}; searchPage(); });
        more.addEventListener('click', function () { page++; searchPage(); });
        previous.addEventListener('click', function () { page = Math.max(1, page - 1); searchPage(); });
        refresh.addEventListener('click', function (event) {
            // The button is a link for the reader without scripts; with scripts
            // the editor answers the click itself, so the page stays put and
            // nothing asks to be reloaded.
            event.preventDefault();
            if (account && !refresh.disabled) openAccount(account, selectedCharacter, false);
        });
        retry.addEventListener('click', function () { if (retryRead && !retry.disabled && !retry.hidden) retryRead(); });
        capabilityRetry.addEventListener('click', function () { if (!capabilityRetry.disabled && !capabilityRetry.hidden) capabilities(); });

        if (backupBtn) {
            backupBtn.addEventListener('click', async function () {
                if (!account || backupBtn.disabled) return;
                status.textContent = 'Loading backup history…';
                try {
                    var data = await api.read('backup/history', {account: account, limit: 10});
                    if (!editorPane) return;
                    editorPane.replaceChildren(); editorPane.hidden = false;
                    
                    var header = document.createElement('div');
                    header.className = 'omnidragon-pane-header';
                    var heading = document.createElement('h4');
                    heading.textContent = 'Backup History · ' + account + ' (' + (data.entries ? data.entries.length : 0) + ')';
                    header.appendChild(heading);

                    if (selectedCharacter) {
                        var backBtn = button(header, 'Back to Character', function () {
                            renderCharacterInventory(account, selectedCharacter);
                        });
                        backBtn.className = 'omnidragon-btn-secondary';
                    }
                    editorPane.appendChild(header);

                    if (!data.entries || !data.entries.length) {
                        var p = document.createElement('p');
                        p.textContent = 'No backups recorded for this account.';
                        editorPane.appendChild(p);
                    } else {
                        var table = document.createElement('table');
                        table.className = 'omnidragon-backup-table';
                        var thead = document.createElement('thead');
                        var trh = document.createElement('tr');
                        ['Request Key', 'Ops', 'Fingerprint', 'Actions'].forEach(function (title) {
                            var th = document.createElement('th');
                            th.textContent = title;
                            trh.appendChild(th);
                        });
                        thead.appendChild(trh);
                        table.appendChild(thead);
                        var tbody = document.createElement('tbody');

                        data.entries.forEach(function (entry) {
                            var tr = document.createElement('tr');
                            var tdKey = document.createElement('td'); tdKey.textContent = entry.request_key; tr.appendChild(tdKey);
                            var tdOps = document.createElement('td'); tdOps.textContent = String(entry.operations); tr.appendChild(tdOps);
                            var tdFp = document.createElement('td'); tdFp.className = 'omnidragon-code-sm'; tdFp.textContent = entry.fingerprint ? entry.fingerprint.substring(0, 12) + '…' : '—'; tr.appendChild(tdFp);

                            var tdActions = document.createElement('td');
                            button(tdActions, 'Export JSON', async function () {
                                status.textContent = 'Exporting backup ' + entry.request_key + '…';
                                try {
                                    var exp = await api.read('backup/export', {account: account, key: entry.request_key});
                                    if (exp && exp.content) {
                                        var blob = new Blob([exp.content], {type: 'application/json'});
                                        var a = document.createElement('a');
                                        a.href = URL.createObjectURL(blob);
                                        a.download = exp.filename || (entry.request_key + '.json');
                                        a.click();
                                        status.textContent = 'Export complete: ' + exp.filename;
                                    }
                                } catch (err) { status.textContent = err.message; }
                            });

                            button(tdActions, 'Plan Restore', async function () {
                                status.textContent = 'Planning restore for ' + entry.request_key + '…';
                                try {
                                    var newKey = 'restore-' + Date.now() + '-' + Math.random().toString(36).substring(2, 8);
                                    var plan = await api.post('restore/plan', {
                                        account: account,
                                        key: entry.request_key,
                                        new_key: newKey
                                    }, csrf);

                                    var diffBox = document.createElement('div');
                                    diffBox.className = 'omnidragon-restore-diff';
                                    diffBox.textContent = 'Restore Plan (' + (plan.operations ? plan.operations.length : 0) + ' operations):\n' + JSON.stringify(plan.operations, null, 2);
                                    editorPane.appendChild(diffBox);

                                    status.textContent = 'Restore plan computed. Review diff and confirm below.';
                                    if (saveBtn) {
                                        saveBtn.disabled = false;
                                        saveBtn.textContent = 'Confirm Restore (' + (plan.operations ? plan.operations.length : 0) + ' ops)';
                                        saveBtn.onclick = async function () {
                                            if (!confirm('Execute restore for ' + account + '? This will overwrite current state with backup snapshot.')) return;
                                            status.textContent = 'Applying restore…';
                                            saveBtn.disabled = true;
                                            try {
                                                var res = await api.post('save', plan, csrf);
                                                status.textContent = 'Restore applied successfully (' + res.operations + ' operations).';
                                                saveBtn.disabled = true;
                                                saveBtn.textContent = 'Restore Complete';
                                                openAccount(account, selectedCharacter, false);
                                            } catch (err) {
                                                status.textContent = 'Restore failed: ' + err.message;
                                                saveBtn.disabled = false;
                                                saveBtn.textContent = 'Retry Restore';
                                            }
                                        };
                                    }
                                } catch (err) { status.textContent = err.message; }
                            });
                            tr.appendChild(tdActions);
                            tbody.appendChild(tr);
                        });
                        table.appendChild(tbody);
                        editorPane.appendChild(table);
                    }
                    status.textContent = 'Backup history loaded.';
                } catch (err) { status.textContent = err.message; }
            });
        }

        // The additional vault is a page of a separate blob. Whether the
        // deployment publishes one is the SDK's answer, so the page is only
        // bounded here.
        function renderVaultPage(data, page) {
            var header = document.createElement('div');
            header.className = 'omnidragon-pane-header';
            var heading = document.createElement('h4');
            heading.textContent = 'Additional Vault - Page ' + page + ' - ' + data.account;
            header.appendChild(heading);
            var backBtn = button(header, 'Back to Account', function () { openAccount(account, selectedCharacter); });
            backBtn.className = 'omnidragon-btn-secondary';

            var makerBtn = button(header, '🛠️ Open Item Maker', function () {
                openItemMakerModal(account, 'ext_warehouse', null, -1, null, function () {
                    api.read('snapshot', {account: account, type: 'ext_warehouse', vault: page}).then(function (newData) {
                        renderVaultPage(newData, page);
                    });
                }, page);
            });
            makerBtn.className = 'omnidragon-btn-action omnidragon-btn-maker';
            makerBtn.disabled = !itemWritesEnabled;

            editorPane.appendChild(header);

            var geometry = data.geometry || {};
            var meta = document.createElement('div');
            meta.className = 'omnidragon-warehouse-meta';
            meta.textContent = 'Vault page ' + ((data.resource && data.resource.vault) || page) + ' - Grid: ' + (geometry.width || 0) + 'x' + (geometry.height || 0) + ' - Item width: ' + (geometry.item_bytes || 0) + ' bytes - Status: ' + ((data.state && data.state.locked) ? 'Locked' : 'Unlocked');
            editorPane.appendChild(meta);

            var items = (data.state && data.state.items) ? data.state.items : {};
            var slots = Object.keys(items).sort(function (a, b) { return Number(a) - Number(b); });
            var table = document.createElement('table');
            table.className = 'omnidragon-editor-form';
            var thead = document.createElement('thead');
            thead.innerHTML = '<tr><th>Slot</th><th>Item</th><th>Rarity</th><th>Bytes</th><th>Actions</th></tr>';
            var tbody = document.createElement('tbody');
            if (slots.length === 0) {
                var emptyRow = document.createElement('tr');
                var emptyCell = document.createElement('td');
                emptyCell.colSpan = 5;
                emptyCell.textContent = 'This vault page holds no items.';
                emptyRow.appendChild(emptyCell);
                tbody.appendChild(emptyRow);
            }
            slots.forEach(function (slot) {
                var item = items[slot] || {};
                var tr = document.createElement('tr');
                [slot, item.title || item.name || 'Item', item.rarity || '', (item.raw_hex || '').substring(0, 16) + '…'].forEach(function (value) {
                    var td = document.createElement('td');
                    td.textContent = String(value);
                    tr.appendChild(td);
                });
                var actionsTd = document.createElement('td');
                var editRowBtn = document.createElement('button');
                editRowBtn.type = 'button';
                editRowBtn.className = 'omnidragon-btn-secondary omnidragon-btn-mini';
                editRowBtn.textContent = 'Edit';
                editRowBtn.disabled = !itemWritesEnabled;
                editRowBtn.onclick = function () {
                    openItemMakerModal(account, 'ext_warehouse', null, parseInt(slot, 10), item, function () {
                        api.read('snapshot', {account: account, type: 'ext_warehouse', vault: page}).then(function (newData) {
                            renderVaultPage(newData, page);
                        });
                    }, page);
                };
                actionsTd.appendChild(editRowBtn);

                var delRowBtn = document.createElement('button');
                delRowBtn.type = 'button';
                delRowBtn.className = 'omnidragon-btn-danger omnidragon-btn-mini';
                delRowBtn.style.marginLeft = '4px';
                delRowBtn.textContent = 'Delete';
                delRowBtn.disabled = !itemWritesEnabled;
                delRowBtn.onclick = async function () {
                    if (!confirm('Delete item from slot ' + slot + '?')) return;
                    try {
                        var res = await api.post('item/mutate', {
                            account: account,
                            target: 'ext_warehouse',
                            vault: page,
                            slot: parseInt(slot, 10),
                            action: 'delete'
                        }, csrf);
                        status.textContent = res.message;
                        var newData = await api.read('snapshot', {account: account, type: 'ext_warehouse', vault: page});
                        renderVaultPage(newData, page);
                    } catch (e) {
                        status.textContent = e.message;
                    }
                };
                actionsTd.appendChild(delRowBtn);
                tr.appendChild(actionsTd);
                tbody.appendChild(tr);
            });
            table.appendChild(thead);
            table.appendChild(tbody);
            editorPane.appendChild(table);
        }

        if (vaultBtn) {
            vaultBtn.addEventListener('click', async function () {
                if (!account || vaultBtn.disabled) return;
                status.textContent = 'Loading the additional vault…';
                editorPane.replaceChildren(); editorPane.hidden = false;
                var form = document.createElement('form');
                form.className = 'omnidragon-editor-form';
                form.onsubmit = function (e) { e.preventDefault(); };
                var label = document.createElement('label');
                label.textContent = 'Vault page';
                var page = document.createElement('input');
                page.type = 'number'; page.min = '1'; page.max = '4096'; page.value = '1';
                var open = button(label, 'Open vault page', async function () {
                    var number = parseInt(page.value, 10);
                    if (isNaN(number) || number < 1 || number > 4096) { status.textContent = 'Enter a vault page between 1 and 4096.'; return; }
                    status.textContent = 'Loading vault page ' + number + '…';
                    try {
                        var data = await api.read('snapshot', {account: account, type: 'ext_warehouse', vault: number});
                        renderVaultPage(data, number);
                    } catch (err) { status.textContent = err.message; }
                });
                form.appendChild(label); form.appendChild(page); form.appendChild(open);
                editorPane.appendChild(form);
            });
        }

        if (inventoryBtn) {
            inventoryBtn.addEventListener('click', async function (event) {
                // The button is a link for the reader without scripts; with
                // scripts the editor loads the vault itself, so the page stays
                // put and nothing asks to be reloaded.
                event.preventDefault();
                if (!account || inventoryBtn.disabled) return;
                status.textContent = 'Loading warehouse snapshot…';
                try {
                    var warehouseAccount = account;
                    var data = await api.read('snapshot', {account: warehouseAccount, type: 'warehouse'});
                    if (!data || warehouseAccount.trim().toLowerCase() !== account.trim().toLowerCase() || !editorPane) return;
                    editorPane.replaceChildren(); editorPane.hidden = false;
                    
                    var header = document.createElement('div');
                    header.className = 'omnidragon-pane-header';
                    var heading = document.createElement('h4');
                    heading.textContent = 'Warehouse Vault - ' + account;
                    header.appendChild(heading);

                    if (selectedCharacter) {
                        var backBtn = button(header, 'Back to Character', function () {
                            renderCharacterEditor(account, selectedCharacter);
                        });
                        backBtn.className = 'omnidragon-btn-secondary';
                    }

                    var makerBtn = button(header, '🛠️ Open Item Maker', function () {
                        openItemMakerModal(account, 'warehouse', null, -1, null, function () {
                            if (inventoryBtn) inventoryBtn.click();
                        });
                    });
                    makerBtn.className = 'omnidragon-btn-action omnidragon-btn-maker'; makerBtn.disabled = !itemWritesEnabled;
                    editorPane.appendChild(header);

                    if (data.state && data.state.items_hex) {
                        var geometry = data.geometry;
                        if (!geometry || !geometry.width || !geometry.height || !geometry.item_bytes) throw new Error('Verified warehouse geometry unavailable.');
                        var hex = data.state.items_hex;
                        var bytes = hex.length / 2;
                        var isLocked = data.state.locked === true;
                        var items = (data.state && data.state.items) ? data.state.items : {};
                        
                        var meta = document.createElement('div');
                        meta.className = 'omnidragon-warehouse-meta';
                        meta.textContent = 'Total data: ' + bytes + ' bytes - Vault: ' + (geometry.width * geometry.height) + ' slots - Status: ' + (isLocked ? 'Locked' : 'Unlocked');
                        editorPane.appendChild(meta);

                        var layoutRow = document.createElement('div');
                        layoutRow.className = 'omnidragon-warehouse-layout';

                        var gridContainer = document.createElement('div');
                        gridContainer.className = 'omnidragon-warehouse-grid';

                        var detailContainer = document.createElement('div');
                        detailContainer.className = 'omnidragon-item-detail-panel';
                        detailContainer.innerHTML = '<div class="omnidragon-item-detail-empty"><i class="fas fa-box-open"></i><p>Hover over or click any item in the vault to inspect its authentic Item.txt / Item.xml properties, icons, options and serial.</p></div>';

                        var slotBytes = geometry.item_bytes;
                        if (![10, 16, 32].includes(slotBytes)) throw new Error('Unsupported verified item width.');
                        var slotHexLen = slotBytes * 2;

                        gridContainer.style.gridTemplateColumns = 'repeat(' + geometry.width + ', 40px)';
                        gridContainer.style.gridTemplateRows = 'repeat(' + geometry.height + ', 40px)';
                        var whOccupancy = buildOccupancyGrid(items, geometry.width, geometry.height, 0);
                        var occupiedItemsCount = Object.keys(items).length;
                        var occupiedCellsCount = 0;

                        for (var wy = 0; wy < geometry.height; wy++) {
                            for (var wx = 0; wx < geometry.width; wx++) {
                                var wCellData = whOccupancy[wy][wx];
                                var curWSlot = wy * geometry.width + wx;

                                if (!wCellData) {
                                    var slotHex = hex.substring(curWSlot * slotHexLen, (curWSlot + 1) * slotHexLen);
                                    var isEmpty = /^f+$/i.test(slotHex);

                                    var emptyCell = document.createElement('div');
                                    emptyCell.className = 'omnidragon-slot ' + (isEmpty ? 'omnidragon-slot-empty' : 'omnidragon-slot-occupied');
                                    emptyCell.style.gridColumn = (wx + 1) + ' / span 1';
                                    emptyCell.style.gridRow = (wy + 1) + ' / span 1';
                                    emptyCell.title = 'Vault Slot ' + curWSlot + ': ' + (isEmpty ? 'Empty (Click to craft in Item Maker)' : 'Item ' + slotHex.substring(0, 8));
                                    emptyCell.textContent = isEmpty ? '·' : String(curWSlot);
                                    addClass(emptyCell, 'omnidragon-cursor-pointer');
                                    (function (targetSlot) {
                                        emptyCell.onclick = function () {
                                            openItemMakerModal(account, 'warehouse', null, targetSlot, null, function () {
                                                if (inventoryBtn) inventoryBtn.click();
                                            });
                                        };
                                    })(curWSlot);
                                    gridContainer.appendChild(emptyCell);
                                } else {
                                    occupiedCellsCount++;
                                    if (wCellData.isRoot) {
                                        var decodedItem = wCellData.item;
                                        var itemCell = document.createElement('div');
                                        itemCell.className = 'omnidragon-slot omnidragon-slot-occupied ' + (decodedItem.excellent ? 'omnidragon-item-excellent ' : '') + (decodedItem.ancient ? 'omnidragon-item-ancient' : '');
                                        itemCell.style.gridColumn = (wx + 1) + ' / span ' + wCellData.w;
                                        itemCell.style.gridRow = (wy + 1) + ' / span ' + wCellData.h;
                                        itemCell.title = 'Vault Slot ' + curWSlot + ' [' + wCellData.w + '×' + wCellData.h + ']: ' + decodedItem.title;
                                        itemCell.dataset.slot = String(curWSlot);

                                        if (wCellData.w > 1 || wCellData.h > 1) {
                                            var dimBadge = document.createElement('span');
                                            dimBadge.className = 'omnidragon-slot-dim';
                                            dimBadge.textContent = wCellData.w + '×' + wCellData.h;
                                            itemCell.appendChild(dimBadge);
                                        }

                                        if (decodedItem.image) {
                                            var img = document.createElement('img');
                                            img.className = 'omnidragon-slot-img';
                                            img.src = decodedItem.image;
                                            img.alt = decodedItem.name;
                                            itemCell.appendChild(img);
                                        } else {
                                            itemCell.textContent = String(curWSlot);
                                        }
                                        if (decodedItem.level > 0) {
                                            var lvl = document.createElement('span');
                                            lvl.className = 'omnidragon-slot-level';
                                            lvl.textContent = '+' + decodedItem.level;
                                            itemCell.appendChild(lvl);
                                        }
                                        if (decodedItem.tooltip_html) {
                                            attachTooltip(itemCell, decodedItem.tooltip_html);
                                        }
                                        (function (curItem, slotIdx) {
                                            itemCell.onclick = function () {
                                                gridContainer.querySelectorAll('.omnidragon-slot').forEach(function (n) { removeClass(n, 'is-selected'); });
                                                addClass(itemCell, 'is-selected');
                                                renderItemDetailCard(detailContainer, curItem, String(slotIdx), 'warehouse', null, slotIdx, function () {
                                                    if (inventoryBtn) inventoryBtn.click();
                                                });
                                            };
                                        })(decodedItem, curWSlot);
                                        gridContainer.appendChild(itemCell);
                                    }
                                }
                            }
                        }
                        layoutRow.appendChild(gridContainer);
                        layoutRow.appendChild(detailContainer);
                        editorPane.appendChild(layoutRow);
                        
                        var summary = document.createElement('p');
                        summary.className = 'omnidragon-warehouse-summary';
                        summary.textContent = 'Vault: ' + occupiedItemsCount + ' items - Space occupied: ' + occupiedCellsCount + ' / ' + (geometry.width * geometry.height) + ' slots.';
                        editorPane.appendChild(summary);
                    }
                    status.textContent = 'Warehouse loaded.';
                } catch (err) { status.textContent = err.message; if (editorPane) { editorPane.replaceChildren(); var errBox = document.createElement('div'); errBox.className = 'omnidragon-error-banner'; errBox.setAttribute('role', 'alert'); errBox.textContent = 'Failed to load warehouse: ' + err.message; editorPane.appendChild(errBox); } }
            });
        }

        [results, characters].forEach(function (list) { list.addEventListener('keydown', function (event) {
            if (!['ArrowDown', 'ArrowUp', 'Home', 'End'].includes(event.key)) return;
            var nodes = Array.from(list.querySelectorAll('button')), index = nodes.indexOf(document.activeElement);
            if (!nodes.length) return;
            event.preventDefault();
            var next = event.key === 'Home' ? 0 : event.key === 'End' ? nodes.length - 1
                : index < 0 ? (event.key === 'ArrowDown' ? 0 : nodes.length - 1)
                : (index + (event.key === 'ArrowDown' ? 1 : -1) + nodes.length) % nodes.length;
            nodes[next].focus();
        }); });
        function upgradeLiveWorkspace() {
            var badge = get('badge'); if (badge) badge.textContent = 'Omniversal SDK';
            var notice = get('notice'); if (notice) notice.textContent = 'Original visual workspace. Item writes and backup/restore are unavailable pending verified atomic SDK contracts.';
        }
        function renderWelcomeGuide() {
            if (!editorPane) return;
            editorPane.replaceChildren();
            editorPane.hidden = false;
            var welcome = document.createElement('div');
            welcome.className = 'omnidragon-welcome-dashboard';

            var header = document.createElement('div');
            header.className = 'omnidragon-pane-header';
            var h4 = document.createElement('h4');
            h4.textContent = 'OmniDragon Editor · Unified Player Administration';
            header.appendChild(h4);
            welcome.appendChild(header);

            var intro = document.createElement('p');
            intro.textContent = 'Select an account from search or enter an account username / character name on the left to inspect and manage player data.';
            welcome.appendChild(intro);

            var ctaDiv = document.createElement('div');
            ctaDiv.className = 'omnidragon-welcome-cta';
            var browseBtn = document.createElement('button');
            browseBtn.type = 'button';
            browseBtn.className = 'omnidragon-btn-cta';
            browseBtn.textContent = '🔍 Browse All Accounts';
            browseBtn.addEventListener('click', function () {
                form.elements.kind.value = 'account';
                form.elements.q.value = '';
                search = {kind: 'account', q: ''};
                page = 1;
                searchPage();
            });
            ctaDiv.appendChild(browseBtn);
            welcome.appendChild(ctaDiv);

            var grid = document.createElement('div');
            grid.className = 'omnidragon-features-grid';

            var features = [
                {
                    title: 'Character Attributes',
                    desc: 'Live level, resets, and stats with atomic version locking.',
                    icon: '⚔️',
                    action: function () {
                        form.elements.kind.value = 'character';
                        search = {kind: 'character', q: form.elements.q.value};
                        page = 1;
                        searchPage();
                    }
                },
                {
                    title: 'Account & Balances',
                    desc: 'Manage email, active/blocked status, and game currencies.',
                    icon: '💰',
                    action: function () {
                        form.elements.kind.value = 'account';
                        search = {kind: 'account', q: form.elements.q.value};
                        page = 1;
                        searchPage();
                    }
                },
                {
                    title: '2D Warehouse Vault',
                    desc: '120-slot interactive visualizer with item detection.',
                    icon: '📦',
                    action: function () {
                        form.elements.kind.value = 'warehouse';
                        search = {kind: 'warehouse', q: form.elements.q.value};
                        page = 1;
                        searchPage();
                    }
                },
                {
                    title: 'Player Inventory Items',
                    desc: 'Search items across player bags and equipment slots.',
                    icon: '🎒',
                    action: function () {
                        form.elements.kind.value = 'inventory';
                        search = {kind: 'inventory', q: form.elements.q.value};
                        page = 1;
                        searchPage();
                    }
                },
                {
                    title: 'Backups & Rollback',
                    desc: 'Pre-mutation snapshots, signed JSON exports, and dry-run restore.',
                    icon: '🛡️',
                    action: function () {
                        form.elements.kind.value = 'account';
                        search = {kind: 'account', q: form.elements.q.value};
                        page = 1;
                        searchPage();
                    }
                }
            ];

            features.forEach(function (f) {
                var card = document.createElement('div');
                card.className = 'omnidragon-feature-card';
                card.addEventListener('click', f.action);
                var cardTitle = document.createElement('h5');
                cardTitle.textContent = f.icon + ' ' + f.title;
                var cardDesc = document.createElement('p');
                cardDesc.textContent = f.desc;
                card.appendChild(cardTitle);
                card.appendChild(cardDesc);
                grid.appendChild(card);
            });
            welcome.appendChild(grid);
            editorPane.appendChild(welcome);
        }
        async function capabilities() {
            var ticket = ++capabilityGeneration;
            capabilityRetry.disabled = true;
            capabilityRetry.hidden = true;
            get('capabilities').textContent = 'Checking capabilities…';
            try {
                var data = await capabilityApi.read('capabilities');
                if (ticket !== capabilityGeneration) return;
                if (data && (typeof data.mode !== 'string' || !data.character_read || typeof data.character_read.reason !== 'string')) throw new Error('Invalid server response. Please retry.');
                if (data) {
                    if (Array.isArray(data.currencies)) configuredCurrencies = data.currencies;
                    itemWritesEnabled = data.item_write === true;
                    var writable = itemWritesEnabled;
                    get('capabilities').textContent = data.character_read.reason + (writable
                        ? ' - Item writes are served by the Omniversal SDK storage authority; backups are still unavailable.'
                        : ' - Item writes are unavailable on this deployment.');
                    upgradeLiveWorkspace();
                }
            } catch (error) {
                if (ticket === capabilityGeneration) {
                    get('capabilities').textContent = 'Capability check unavailable: ' + error.message;
                    capabilityRetry.hidden = false;
                }
            } finally { if (ticket === capabilityGeneration) capabilityRetry.disabled = false; }
        }
        function restore() {
            var params = new URL(global.location.href).searchParams;
            var validKinds = ['account', 'character', 'warehouse', 'inventory', 'ip', 'online', 'bans'];
            var rawKind = params.get('ze_kind') || params.get('view');
            if (rawKind === 'accounts') rawKind = 'account';
            if (rawKind === 'characters') rawKind = 'character';
            var restoredKind = validKinds.indexOf(rawKind) !== -1 ? rawKind : 'account';
            search = {kind: restoredKind, q: params.get('ze_q') || params.get('q') || ''};
            page = Math.min(10000, Math.max(1, parseInt(params.get('ze_page') || params.get('page'), 10) || 1));
            form.elements.kind.value = search.kind; form.elements.q.value = search.q;
            var selected = params.get('ze_account'), name = params.get('ze_name');
            // Existing legacy deep links are accepted without rewriting them.
            if (!params.has('ze_kind') && !params.has('ze_page')) {
                selected = selected || params.get('account'); name = name || params.get('name') || params.get('character');
            }
            if (selected) { results.replaceChildren(); more.hidden = true; previous.hidden = true; get('page').textContent = ''; openAccount(selected, name, false); }
            else if (params.has('ze_q') || params.has('ze_page') || params.has('q')) searchPage(false);
            else { navigation++; api.cancel(); retryRead = null; clearTarget(); results.replaceChildren(); more.hidden = true; previous.hidden = true; get('page').textContent = ''; retry.hidden = true; retry.disabled = true; root.setAttribute('aria-busy', 'false'); status.textContent = 'Search to select an account.'; renderWelcomeGuide(); }
        }
        upgradeLiveWorkspace();
        capabilities(); restore();
        global.addEventListener('popstate', restore);
        global.addEventListener('pagehide', function () { navigation++; capabilityGeneration++; retryRead = null; retry.hidden = true; retry.disabled = true; capabilityRetry.disabled = true; api.cancel(); capabilityApi.cancel(); });
        global.addEventListener('pageshow', function (event) { if (event.persisted) { capabilities(); restore(); } });
    });
}(typeof window !== 'undefined' ? window : globalThis));
