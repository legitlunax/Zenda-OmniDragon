/**
 * OmniDragon CMS - BattlePass Module (Altar of Ascension)
 * Omniversal SDK Frontend Coordinator + Interactive Simulator
 * Supports live MU Online item previews, authentic .mu-item-tooltip portals,
 * configurable Elite Pass unlock rules (Coins / VIP / Both / Discount),
 * offline-verified character sacrifices, and 2D Warehouse reward delivery.
 */
(function (global) {
    'use strict';

    // The page loads this interface once. A second copy would register every
    // listener twice, and one click would claim a reward twice.
    var root = document.getElementById('battlepassApp');
    if (!root) return;
    if (global.__battlePassAppLoaded) return;
    global.__battlePassAppLoaded = true;

    var crestUrl = root.dataset.crest || 'templates/default/img/battlepass/battlepass.webp';

    // Parse server-hydrated bootstrap payload
    var bootstrap = {};
    var bootstrapEl = document.getElementById('battlepassBootstrapData');
    if (bootstrapEl && bootstrapEl.textContent) {
        try {
            bootstrap = JSON.parse(bootstrapEl.textContent) || {};
        } catch (e) {
            bootstrap = {};
        }
    }

    var isLiveBackend = !!bootstrap.liveBackend;
    var ajaxEndpoint = bootstrap.ajaxEndpoint || '?page=battlepass&ajax=1';
    var serverConfig = bootstrap.config || null;
    var serverPlayer = bootstrap.player || null;

    // The page's phrases. The server publishes the catalog group the reader's
    // language selected, so the interface speaks that language too. The
    // fallback keeps the sentence readable when a phrase is not translated.
    var phrases = bootstrap.phrases || {};
    function t(key, fallback, replace) {
        var text = (typeof phrases[key] === 'string' && phrases[key] !== '') ? phrases[key]
            : (fallback !== undefined ? fallback : key);
        if (replace) {
            Object.keys(replace).forEach(function (name) {
                text = text.split(name).join(String(replace[name]));
            });
        }
        return text;
    }

    var today = new Date();
    var iso = function (delta) {
        var d = new Date(today);
        d.setDate(d.getDate() + delta);
        return d.toISOString().slice(0, 10);
    };

    function rewardId(tierNum, slotKey) {
        return 's1-' + tierNum + '-' + slotKey;
    }

    function mapRewardEntry(tierNum, slotKey, raw) {
        if (!raw || typeof raw !== 'object') {
            return {
                id: rewardId(tierNum, slotKey),
                tier: tierNum,
                track: slotKey === 'premium' ? 'elite' : 'free',
                name: slotKey === 'premium' ? t('rewardEliteChest', 'Cofre Élite Nv. ') + tierNum : t('rewardSupplies', 'Suministros Nv. ') + tierNum,
                subtitle: t('rewardSeason', 'Recompensa de temporada'),
                type: 'chest',
                rewardType: 'item',
                rarity: slotKey === 'premium' ? 'excellent' : 'normal',
                imageUrl: '',
                tooltipHtml: '',
                amount: 1,
                width: 1,
                height: 1
            };
        }
        var rType = String(raw.type || 'item').toLowerCase();
        var svgType = rType === 'coins' ? 'coin' : (rType === 'zen' ? 'chest' : 'sword');
        return {
            id: rewardId(tierNum, slotKey),
            tier: tierNum,
            track: slotKey === 'premium' ? 'elite' : 'free',
            name: String(raw.title || t('rewardTier', 'Recompensa Nivel {tier}', { '{tier}': tierNum })),
            subtitle: String(raw.subtitle || (rType === 'item' ? t('rewardDirect', 'Entrega directa al Baúl') : t('rewardImmediate', 'Acreditación inmediata'))),
            type: svgType,
            rewardType: rType,
            rarity: String(raw.rarity || 'normal'),
            imageUrl: String(raw.image_url || ''),
            tooltipHtml: String(raw.tooltip_html || ''),
            amount: Number(raw.amount || 1),
            currencyCode: String(raw.currency_code || ''),
            // The name of the balance, so the rail never shows a reference
            // where a currency name belongs.
            currencyTitle: String(raw.currency_title || raw.currency_code || ''),
            width: Number(raw.width || 1),
            height: Number(raw.height || 1)
        };
    }

    function buildRewardsFromConfig() {
        if (serverConfig && Array.isArray(serverConfig.tiers) && serverConfig.tiers.length > 0) {
            return serverConfig.tiers.map(function (t) {
                var tierNum = Number(t.tier || 1);
                // A tier the season leaves without a reward says so. The
                // player must not be offered a claim that can never succeed.
                var free = mapRewardEntry(tierNum, 'free', t.free_reward);
                var premium = mapRewardEntry(tierNum, 'premium', t.elite_reward);
                free.empty = !t.free_reward;
                premium.empty = !t.elite_reward;
                return {
                    tier: tierNum,
                    milestone: !!t.milestone,
                    free: free,
                    premium: premium
                };
            });
        }
        var fallback = [];
        for (var i = 1; i <= 40; i++) {
            fallback.push({
                tier: i,
                milestone: (i === 1 || i % 5 === 0),
                free: mapRewardEntry(i, 'free', null),
                premium: mapRewardEntry(i, 'premium', null)
            });
        }
        return fallback;
    }

    function buildSacrificesFromConfig() {
        var sCfg = (serverConfig && serverConfig.sacrifices) ? serverConfig.sacrifices : {};
        var expCfg = sCfg.exp || {};
        var resCfg = sCfg.resets || {};
        var grCfg = sCfg.grand_resets || {};

        return [
            {
                key: 'exp',
                backendKey: 'exp',
                name: String(expCfg.label || 'Experiencia (EXP)'),
                short: 'EXP',
                balanceKey: 'exp',
                unit: Math.max(1, Number(expCfg.cost_per_unit || 1000000)),
                xp: Math.max(1, Number(expCfg.bpxp_awarded || 100)),
                maxPerTx: Math.max(1, Number(expCfg.max_units_per_tx || 50)),
                minBalance: 0,
                minLevel: Math.max(1, Number(expCfg.min_character_level || 200)),
                enabled: expCfg.enabled !== undefined ? !!expCfg.enabled : true,
                icon: 'fa-award',
                detail: Number(expCfg.cost_per_unit || 1000000).toLocaleString('es-AR') + ' EXP',
                warning: t('expWarning', 'Deduce EXP acumulada del personaje (requiere Nivel mínimo {level} y cuenta desconectada).', { '{level}': Math.max(1, Number(expCfg.min_character_level || 200)) })
            },
            {
                key: 'reset',
                backendKey: 'resets',
                name: String(resCfg.label || 'Resets'),
                short: 'RESETS',
                balanceKey: 'resets',
                unit: Math.max(1, Number(resCfg.cost_per_unit || 1)),
                xp: Math.max(1, Number(resCfg.bpxp_awarded || 250)),
                maxPerTx: Math.max(1, Number(resCfg.max_units_per_tx || 20)),
                minBalance: Math.max(0, Number(resCfg.min_remaining_resets || 0)),
                minLevel: 1,
                enabled: resCfg.enabled !== undefined ? !!resCfg.enabled : true,
                icon: 'fa-arrows-rotate',
                detail: Math.max(1, Number(resCfg.cost_per_unit || 1)) + ' Reset(s)',
                warning: 'Deduce el contador de Resets del personaje de forma irreversible (requiere cuenta desconectada).'
            },
            {
                key: 'grandReset',
                backendKey: 'grand_resets',
                name: String(grCfg.label || 'Grand Resets'),
                short: 'GRAND RESETS',
                balanceKey: 'grandResets',
                unit: Math.max(1, Number(grCfg.cost_per_unit || 1)),
                xp: Math.max(1, Number(grCfg.bpxp_awarded || 2000)),
                maxPerTx: Math.max(1, Number(grCfg.max_units_per_tx || 5)),
                minBalance: Math.max(0, Number(grCfg.min_remaining_gr || 0)),
                minLevel: 1,
                enabled: grCfg.enabled !== undefined ? !!grCfg.enabled : true,
                icon: 'fa-crown',
                detail: Math.max(1, Number(grCfg.cost_per_unit || 1)) + ' Grand Reset(s)',
                warning: 'Deduce el contador de Grand Resets del personaje de forma irreversible.'
            }
        ];
    }

    var defaultCharacters = [
        { id: 'char-demo-01', name: 'AstraKnight', className: 'Blade Master', level: 400, balances: { exp: 24500000, resets: 28, grandResets: 3 } },
        { id: 'char-demo-02', name: 'LunarMage', className: 'Grand Master', level: 380, balances: { exp: 11300000, resets: 12, grandResets: 1 } }
    ];

    function normalizeCharacters(list) {
        if (!Array.isArray(list) || list.length === 0) return defaultCharacters;
        return list.map(function (c, idx) {
            var b = c.balances || {};
            return {
                id: String(c.id || ('char-' + idx + '-' + c.name)),
                name: String(c.name || ('Hero' + (idx + 1))),
                className: String(c.className || 'Aventurero'),
                level: Number(c.level || 400),
                balances: {
                    exp: Number(b.exp !== undefined ? b.exp : 0),
                    resets: Number(b.resets !== undefined ? b.resets : 0),
                    grandResets: Number(b.grandResets !== undefined ? b.grandResets : (b.grand_resets !== undefined ? b.grand_resets : 0))
                }
            };
        });
    }

    var initialChars = normalizeCharacters(
        (serverPlayer && Array.isArray(serverPlayer.characters) && serverPlayer.characters.length > 0)
            ? serverPlayer.characters
            : ((Array.isArray(bootstrap.characters) && bootstrap.characters.length > 0) ? bootstrap.characters : global.BP_BOOTSTRAP_CHARACTERS)
    );

    var rewards = buildRewardsFromConfig();
    var sacrifices = buildSacrificesFromConfig();
    var unlockConfig = (serverConfig && (serverConfig.elite_unlock || serverConfig.unlock_elite)) ? (serverConfig.elite_unlock || serverConfig.unlock_elite) : {
        enabled: true,
        unlock_mode: 'vip_discount',
        currency_code: 'WCOINC',
        currency_label: 'WCoinC',
        price: 1500,
        min_vip_level: 1,
        vip_discount_percent: 25
    };

    // The VIP state as the panel renders it.
    function readVipStatus(vipState) {
        if (!vipState || typeof vipState !== 'object') return { is_vip: false, level: 0, title: t('rankStandard', 'Estándar') };
        return {
            is_vip: !!vipState.is_vip,
            level: Number(vipState.vip_level !== undefined ? vipState.vip_level : (vipState.level || 0)),
            title: String(vipState.vip_name || vipState.title || t('rankStandard', 'Estándar'))
        };
    }

    var cfg = {
        account: String(bootstrap.account || ''),
        season: {
            id: (serverConfig && serverConfig.season_id) || 'eclipse-s1',
            name: (serverConfig && serverConfig.season_name) || t('seasonNameDefault', 'Temporada 01 · Altar de Ascensión'),
            startAt: (serverConfig && serverConfig.start_time) || iso(-14),
            endAt: (serverConfig && serverConfig.end_time) || iso(42),
            tiers: (serverConfig && Number(serverConfig.max_tier || serverConfig.max_tiers)) || 40,
            xpPerLevel: (serverConfig && Number(serverConfig.xp_per_tier)) || 1000,
            premiumLabel: t('premiumLabel', 'Pase Élite')
        },
        progress: {
            xp: 12750,
            premium: false,
            claimed: Array.from({ length: 10 }, function (_, idx) { return 's1-' + (idx + 1) + '-free'; })
        },
        characters: initialChars,
        sacrifices: sacrifices,
        sacrificeHistory: [
            { id: 'sac-seed-1', at: iso(-1) + 'T18:25:00', character: initialChars[0].name, source: 'grandReset', cost: 1, xp: 2000, actionType: 'sacrifice' },
            { id: 'sac-seed-2', at: iso(-2) + 'T09:17:00', character: initialChars[0].name, source: 'reset', cost: 4, xp: 1000, actionType: 'sacrifice' },
            { id: 'sac-seed-3', at: iso(-4) + 'T20:40:00', character: (initialChars[1] || initialChars[0]).name, source: 'exp', cost: 10000000, xp: 1000, actionType: 'sacrifice' }
        ],
        rewards: rewards,
        unlockQuote: (serverPlayer && serverPlayer.unlock_quote) ? serverPlayer.unlock_quote : null,
        vipStatus: (serverPlayer && (serverPlayer.vip_info || serverPlayer.vip)) ? readVipStatus(serverPlayer.vip_info || serverPlayer.vip) : { is_vip: false, level: 0, title: t('rankStandard', 'Estándar') },
        vaults: (serverPlayer && Array.isArray(serverPlayer.vaults)) ? serverPlayer.vaults : [{ vault_id: 0, label: t('rewardsVaultMain', 'Baúl Principal (Vault #0)'), occupied_slots: 0 }]
    };

    var storageKey = 'omnidragon-bp-sacrifice-demo-v4-' + cfg.season.id;
    var clone = function (x) { return JSON.parse(JSON.stringify(x)); };

    function syncStateFromServerPlayer(pState) {
        if (!pState || typeof pState !== 'object') return;
        // The SDK publishes the claimed tiers as "tier:track" entries; the UI
        // answers with the reward identifiers it renders, so a tier that was
        // already claimed is shown as claimed instead of claimable again.
        var claimedIds = [];
        var cMap = pState.claimed || {};
        Object.keys(cMap).forEach(function (key) {
            var entry = cMap[key];
            if (!entry) return;
            var parts = String(key).split(':');
            var tier = Number(entry.tier !== undefined ? entry.tier : parts[0]);
            var track = String(entry.track !== undefined ? entry.track : (parts[1] || '')).toLowerCase();
            if (!isFinite(tier) || tier <= 0) return;
            if (track === 'free') claimedIds.push(rewardId(tier, 'free'));
            else if (track === 'elite') claimedIds.push(rewardId(tier, 'premium'));
        });
        var logs = Array.isArray(pState.logs) ? pState.logs.map(function (l) {
            // The SDK publishes the operation as it is recorded: the action
            // it was, the resource it consumed and the character it used.
            var rawAction = String(l.action_type || '').toLowerCase();
            var rawSource = String(l.source_key || l.source_type || '');
            var source = rawSource.indexOf(':') >= 0 ? rawSource.split(':')[0] : rawSource;
            var action = rawAction;
            if (action.indexOf('sacrifice_') === 0) action = 'sacrifice';
            else if (action === 'claim_reward') action = 'claim';
            else if (action === 'unlock_elite') action = 'unlock_elite';
            return {
                id: 'log-' + (l.id !== undefined ? l.id : (l.log_id || Math.random())),
                at: l.created_at || new Date().toISOString(),
                character: l.character || l.character_name || pState.account || 'Cuenta',
                source: source || action,
                cost: Number(l.units || 0),
                xp: Number(l.bpxp_delta || 0),
                actionType: action,
                summary: String(l.resource_label || l.reward_summary || '')
            };
        }) : [];

        cfg.unlockQuote = pState.unlock_quote || cfg.unlockQuote;
        var vipState = pState.vip_info || pState.vip;
        if (vipState) {
            // The SDK publishes the VIP state with its own names; the panel
            // reads it with the ones it renders.
            cfg.vipStatus = readVipStatus(vipState);
        }
        if (Array.isArray(pState.vaults) && pState.vaults.length > 0) {
            cfg.vaults = pState.vaults;
        }

        state = {
            version: 4,
            progress: {
                xp: Number(pState.xp || 0),
                premium: !!pState.elite_unlocked,
                claimed: claimedIds
            },
            characters: normalizeCharacters(pState.characters),
            history: logs
        };
    }

    function loadState() {
        if (isLiveBackend && serverPlayer) {
            var liveObj = { version: 4, progress: { xp: 0, premium: false, claimed: [] }, characters: initialChars, history: [] };
            state = liveObj;
            syncStateFromServerPlayer(serverPlayer);
            return state;
        }
        try {
            var raw = localStorage.getItem(storageKey);
            if (raw) {
                var x = JSON.parse(raw);
                if (x && x.version === 4 && typeof x.progress === 'object' && Array.isArray(x.characters) && Array.isArray(x.history)) {
                    return x;
                }
            }
        } catch (e) {}
        return {
            version: 4,
            progress: clone(cfg.progress),
            characters: clone(cfg.characters),
            history: clone(cfg.sacrificeHistory)
        };
    }

    var state = loadState();
    var filter = 'all';
    var selectedSource = (cfg.sacrifices.find(function (s) { return s.enabled; }) || cfg.sacrifices[0]).key;
    var selectedCharacter = state.characters[0] ? state.characters[0].id : '';
    var isBusy = false;
    // One request per reward: a second click on the same reward while the
    // first request is still in flight must never reach the server.
    var pendingClaims = {};

    function saveState() {
        if (isLiveBackend) return;
        try {
            localStorage.setItem(storageKey, JSON.stringify(state));
        } catch (e) {}
    }

    var $ = function (sel) { return root.querySelector(sel); };
    var esc = function (s) {
        return String(s || '').replace(/[&<>"']/g, function (c) {
            return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
        });
    };
    var fmt = function (n) { return Number(n || 0).toLocaleString('es-AR'); };

    function makeIdempotencyKey(prefix) {
        return prefix + '_' + Date.now() + '_' + Math.random().toString(36).slice(2, 10);
    }

    // Claiming the same reward twice is the same logical operation, so it
    // carries the same key. The server then answers the second request as a
    // replay of the first one instead of refusing it as an already claimed
    // reward, and the account never receives the reward twice.
    function stableIdempotencyKey(scope, parts) {
        var raw = scope + '_' + parts.join('_');
        var safe = raw.replace(/[^A-Za-z0-9_\-:.]/g, '');
        var hash = 2166136261;
        for (var i = 0; i < raw.length; i++) {
            hash ^= raw.charCodeAt(i);
            hash = Math.imul(hash, 16777619) >>> 0;
        }
        var suffix = ('0000000' + hash.toString(16)).slice(-8);
        return ('bp_' + safe + '_' + suffix).slice(0, 96);
    }

    function postAction(action, payload) {
        var body = Object.assign({}, payload || {}, {
            bp_action: action,
            idempotency_key: (payload && payload.idempotency_key) ? payload.idempotency_key : makeIdempotencyKey(action)
        });
        return fetch(ajaxEndpoint, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'Accept': 'application/json',
                'X-Requested-With': 'XMLHttpRequest'
            },
            body: JSON.stringify(body)
        }).then(function (res) {
            return res.json().catch(function () {
                return { ok: false, error: t('errorInvalidResponse', 'Respuesta inválida del servidor.') };
            });
        });
    }

    function rewardArtSvg(type) {
        var shapes = {
            wings: '<path d="M39 38C24 11 10 18 4 10c-2 26 12 35 34 40M41 38c15-27 29-20 35-28 2 26-12 35-34 40" fill="url(#m)" stroke="#f8dfaa" stroke-width="1.7"/><path d="M15 23c5 11 14 14 23 19M65 23c-5 11-14 14-23 19" stroke="#fff2ca" stroke-width="2"/><path d="m40 31 8 14-8 20-8-20Z" fill="url(#b)"/>',
            sword: '<path d="m40 4 9 13-6 39-3 5-3-5-6-39Z" fill="url(#b)" stroke="#f0d6a6" stroke-width="2"/><path d="M40 16v38" stroke="#ddf7ff"/><path d="M21 53q19-9 38 0l-4 8-15-4-15 4z" fill="url(#m)"/><path d="M37 59h6v14l-3 4-3-4Z" fill="url(#m)"/>',
            chest: '<path d="M11 31q29-23 58 0v25H11Z" fill="url(#m)" stroke="#d5b378" stroke-width="3"/><path d="M9 35h62v32H9Z" fill="#4f3b31" stroke="#c49d5b" stroke-width="3"/><path d="M9 40h62M27 35v32M53 35v32" stroke="#e5b76d" stroke-width="3"/><path d="M36 44h8v14h-8z" fill="url(#b)"/>',
            crystal: '<path d="m41 3 20 22-7 36-14 15-16-15-6-36Z" fill="url(#b)" stroke="#cff5ff" stroke-width="2.3"/><path d="M18 25h43L41 3 40 76M18 25l22 51 21-51" fill="none" stroke="#ceffff" stroke-opacity=".75" stroke-width="1.5"/>',
            coin: '<circle cx="40" cy="39" r="29" fill="url(#m)" stroke="#fff0be" stroke-width="2"/><circle cx="40" cy="39" r="21" fill="none" stroke="#916333" stroke-width="3"/><path d="m40 20 5 12 13 2-10 9 2 13-10-7-11 7 3-13-10-9 13-2Z" fill="#fce6a9"/>'
        };
        return '<svg viewBox="0 0 80 80" aria-hidden="true"><defs>' +
            '<linearGradient id="m" x1="0" y1="0" x2="1" y2="1"><stop stop-color="#fff0bd"/><stop offset=".45" stop-color="#c28a4b"/><stop offset="1" stop-color="#765134"/></linearGradient>' +
            '<linearGradient id="b" x1="0" y1="0" x2="1" y2="1"><stop stop-color="#d9ffff"/><stop offset=".43" stop-color="#4cc9e7"/><stop offset="1" stop-color="#265383"/></linearGradient>' +
            '</defs>' + (shapes[type] || shapes.crystal) + '</svg>';
    }

    function renderRewardIconHtml(o) {
        if (o.rewardType === 'item' && o.imageUrl) {
            return '<img src="' + esc(o.imageUrl) + '" alt="' + esc(o.name) + '" class="bp-reward-item-img" loading="lazy">';
        }
        return rewardArtSvg(o.type);
    }

    var levelFor = function (amount) {
        return Math.min(cfg.season.tiers, 1 + Math.floor(Math.max(0, amount) / cfg.season.xpPerLevel));
    };
    var currentLevel = function () { return levelFor(state.progress.xp); };
    var hasClaimed = function (id) { return state.progress.claimed.includes(id); };
    var markClaimed = function (id) {
        if (state.progress.claimed.indexOf(id) === -1) state.progress.claimed.push(id);
    };
    var claimable = function (r, t) {
        // A tier the season leaves without a reward is not claimable.
        if (!r[t] || r[t].empty) return false;
        return r.tier <= currentLevel() && (t === 'free' || state.progress.premium) && !hasClaimed(r[t].id);
    };

    function showToast(message, error) {
        var toastRoot = document.getElementById('toastRoot');
        if (!toastRoot) return;
        var el = document.createElement('div');
        el.className = 'bp-toast' + (error ? ' error' : '');
        el.innerHTML = '<i class="fa-solid ' + (error ? 'fa-circle-xmark' : 'fa-circle-check') + '"></i><span>' + esc(message) + '</span>';
        toastRoot.appendChild(el);
        setTimeout(function () { el.remove(); }, 4200);
    }

    function describeUnlockMode() {
        var q = cfg.unlockQuote;
        var mode = String((q && q.mode) || unlockConfig.unlock_mode || 'coins');
        var price = Number((q && q.effective_price !== undefined) ? q.effective_price : (unlockConfig.price || 0));
        var basePrice = Number((q && q.base_price !== undefined) ? q.base_price : (unlockConfig.price || 0));
        var currLabel = String((q && q.currency_label) || unlockConfig.currency_label || unlockConfig.currency_code || 'WCoinC');
        var minVip = Number((q && q.min_vip_level !== undefined) ? q.min_vip_level : (unlockConfig.min_vip_level || 1));
        var discount = Number((q && (q.vip_discount_percent !== undefined ? q.vip_discount_percent : q.discount_percent)) !== undefined ? (q.vip_discount_percent !== undefined ? q.vip_discount_percent : q.discount_percent) : (unlockConfig.vip_discount_percent || 0));

        if (mode === 'free') return t('unlockFree', 'Desbloqueo gratuito habilitado');
        if (mode === 'vip') return t('unlockVip', 'Requiere Rango VIP Nivel {level}+', { '{level}': minVip });
        if (mode === 'both') return t('unlockBoth', 'Requiere VIP Nv.{level}+ y {price} {currency}', { '{level}': minVip, '{price}': fmt(price), '{currency}': currLabel });
        if (mode === 'vip_discount') {
            return t('unlockDiscount', '{price} {currency} ({discount}% Dto. VIP Nv.{level}+)', { '{level}': minVip, '{price}': fmt(price), '{currency}': currLabel, '{discount}': discount });
        }
        return t('unlockPrice', 'Precio: {price} {currency}', { '{price}': fmt(basePrice), '{currency}': currLabel });
    }

    function renderVaultSelector() {
        var sel = $('#bpVaultSelect');
        if (!sel) return;
        var currentVal = sel.value || '0';
        sel.innerHTML = cfg.vaults.map(function (v) {
            var vId = Number(v.vault_id || 0);
            var occ = v.occupied_slots !== undefined ? t('vaultItems', ' · {count} ítems', { '{count}': v.occupied_slots }) : '';
            return '<option value="' + vId + '">' + esc(v.label || t('vaultLabel', 'Baúl #{number}', { '{number}': vId + 1 })) + occ + '</option>';
        }).join('');
        if (cfg.vaults.some(function (v) { return String(v.vault_id) === String(currentVal); })) {
            sel.value = currentVal;
        }
    }

    function getSelectedVaultId() {
        var sel = $('#bpVaultSelect');
        return sel ? Number(sel.value || 0) : 0;
    }

    function renderProgress() {
        var level = currentLevel();
        var amount = state.progress.xp % cfg.season.xpPerLevel;

        var lvlVal = $('#levelValue');
        if (lvlVal) lvlVal.innerHTML = level + '<span> / ' + cfg.season.tiers + '</span>';
        var lvlMed = $('#levelMedallion');
        if (lvlMed) lvlMed.textContent = level;

        var xpBar = $('#xpBar');
        if (xpBar) xpBar.style.width = (level === cfg.season.tiers ? '100%' : (amount / cfg.season.xpPerLevel * 100) + '%');

        var xpLbl = $('#xpLabel');
        if (xpLbl) xpLbl.textContent = (level === cfg.season.tiers ? t('maxLevel', 'NIVEL MÁXIMO') : fmt(amount) + ' / ' + fmt(cfg.season.xpPerLevel) + ' BP XP');

        var nextLvl = $('#nextLevel');
        if (nextLvl) nextLvl.textContent = (level === cfg.season.tiers ? t('maxShort', 'MÁX') : level + 1);

        var rankTag = $('#bpAccountRankTag');
        if (rankTag) {
            rankTag.textContent = (cfg.vipStatus && cfg.vipStatus.is_vip)
                ? ('VIP · ' + String(cfg.vipStatus.title || ('NV.' + cfg.vipStatus.level)).toUpperCase())
                : 'AVENTURERO';
        }

        var qty = cfg.rewards.reduce(function (acc, r) {
            return acc + (claimable(r, 'free') ? 1 : 0) + (claimable(r, 'premium') ? 1 : 0);
        }, 0);
        var claimCount = $('#claimableCount');
        if (claimCount) claimCount.textContent = qty;

        var claimAllBtn = $('#claimAllButton');
        if (claimAllBtn) claimAllBtn.disabled = !qty || isBusy;

        var trackName = $('#trackName');
        if (trackName) trackName.textContent = state.progress.premium ? t('heirOfEclipse', 'HEREDERO DEL ECLIPSE') : t('trackName', 'SENDERO DEL HÉROE');

        var trackDesc = $('#trackDescription');
        if (trackDesc) trackDesc.textContent = state.progress.premium ? t('bothTracksActive', 'Ambas rutas de recompensas están activas.') : t('eliteRewardsUnlocked', 'Desbloqueá {count} premios Élite adicionales.', { '{count}': cfg.season.tiers });

        var unlockBadge = $('#unlockRuleBadge');
        if (unlockBadge) {
            unlockBadge.textContent = state.progress.premium ? t('eliteConsecrated', '✦ Pase Élite consagrado en esta temporada') : describeUnlockMode();
        }

        var trackTag = $('#accountTrackTag');
        if (trackTag) {
            trackTag.textContent = state.progress.premium ? t('eliteActive', 'ÉLITE ACTIVO') : t('trackFree', 'GRATUITO');
            trackTag.className = 'bp-tag ' + (state.progress.premium ? 'bp-tag-premium' : 'bp-tag-free');
        }

        var upgBtn = $('#upgradeButton');
        if (upgBtn) {
            upgBtn.innerHTML = state.progress.premium
                ? t('seeMyRewards', 'VER MIS PREMIOS') + ' <i class="fa-solid fa-arrow-right"></i>'
                : t('unlockEliteAction', 'DESBLOQUEAR PASE ÉLITE') + ' <i class="fa-solid fa-arrow-right"></i>';
        }

        var endParsed = new Date(cfg.season.endAt.indexOf('T') !== -1 ? cfg.season.endAt : (cfg.season.endAt + 'T23:59:59')).getTime();
        var remaining = isNaN(endParsed) ? 42 : Math.max(0, Math.ceil((endParsed - Date.now()) / (1000 * 60 * 60 * 24)));
        var daysRem = $('#daysRemaining');
        if (daysRem) daysRem.innerHTML = '<i class="fa-regular fa-clock"></i> ' + remaining + t('heroDays', '{days} DÍAS RESTANTES', { '{days}': remaining });

        renderVaultSelector();
    }

    var rewardLookupMap = {};

    function renderRewards() {
        var rail = $('#rewardRail');
        if (!rail) return;
        rewardLookupMap = {};
        var html = '';
        for (var idx = 0; idx < cfg.rewards.length; idx++) {
            var r = cfg.rewards[idx];
            var isCurrent = currentLevel() === r.tier;
            html += '<div class="tier-column ' + (r.milestone ? 'milestone ' : '') + (isCurrent ? 'current ' : '') + 'filter-' + filter + '" data-tier="' + r.tier + '">';
            html += '<div class="tier-heading">' + (r.tier <= currentLevel() ? '<i class="fa-solid fa-check" style="color:var(--bp-green);font-size:11px;"></i> ' : '') + '<span>' + esc(t('levelLabel', 'NIVEL')) + '</span><strong>' + r.tier + '</strong>' + (r.milestone ? '✦' : '') + '</div>';

            var tracks = ['premium', 'free'];
            for (var tIdx = 0; tIdx < tracks.length; tIdx++) {
                var track = tracks[tIdx];
                var o = r[track];
                rewardLookupMap[o.id] = o;
                var claimed = hasClaimed(o.id);
                var available = claimable(r, track);
                var unlocked = r.tier <= currentLevel();
                var lockedPremium = track === 'premium' && !state.progress.premium;

                var label = o.empty ? t('labelNoPrize', 'SIN PREMIO') : (claimed ? t('rewardClaimed', 'RECLAMADO') : (available ? t('labelClaim', 'RECLAMAR') : (lockedPremium ? t('labelUnlock', 'DESBLOQUEAR') : (unlocked ? t('labelUnavailable', 'NO DISPONIBLE') : t('labelLocked', 'BLOQUEADO')))));
                var buttonClass = o.empty ? 'locked' : (claimed ? 'claimed' : (available ? 'claim-ready' : (lockedPremium ? 'premium-locked' : 'locked')));
                var rarityClass = 'rarity-' + esc(o.rarity || 'normal');
                var metaPill = o.empty ? '—' : (o.rewardType === 'item'
                    ? (o.width + '×' + o.height + (o.amount > 1 ? ' · x' + o.amount : ''))
                    : (o.rewardType === 'coins' ? ('+' + fmt(o.amount) + (o.currencyTitle ? ' ' + o.currencyTitle : '')) : '+' + fmt(o.amount) + ' Zen'));

                html += '<div class="tier-reward ' + track + ' ' + rarityClass + (claimed ? ' is-claimed' : '') + (o.empty ? ' is-empty' : '') + '" data-detail="' + esc(o.id) + '" data-reward-id="' + esc(o.id) + '" tabindex="0">';
                if (claimed) html += '<span class="reward-claimed-stamp"><i class="fa-solid fa-circle-check" aria-hidden="true"></i> ' + esc(t('claimedStamp', 'RECLAMADO')) + '</span>';
                if (r.milestone) html += '<span class="reward-ribbon">' + esc(t('milestoneStamp', '✦ HITO')) + '</span>';
                html += '<span class="bp-reward-meta-tag">' + esc(metaPill) + '</span>';
                html += '<div class="reward-icon">' + (o.empty ? '' : renderRewardIconHtml(o)) + '</div>';
                html += '<div class="reward-title">' + esc(o.empty ? t('rewardEmpty', 'Sin recompensa') : o.name) + '</div>';
                html += '<div class="reward-subtitle">' + esc(o.empty ? t('rewardNoPrize', 'Este nivel no tiene recompensa en este track.') : o.subtitle) + '</div>';
                html += '<button type="button" class="reward-button ' + buttonClass + '" data-claim="' + esc(o.id) + '" ' + (claimed || isBusy || o.empty ? 'disabled' : '') + '>' + label + '</button>';
                html += '</div>';
            }
            html += '</div>';
        }
        rail.innerHTML = html;
    }

    // Floating MU Online Item Tooltip Portal
    var tooltipPortal = document.getElementById('bpItemTooltipPortal');
    var activeTooltipCard = null;

    function positionTooltipPortal(targetEl) {
        if (!tooltipPortal || !targetEl) return;
        var rect = targetEl.getBoundingClientRect();
        var portalRect = tooltipPortal.getBoundingClientRect();
        var pWidth = portalRect.width || 270;
        var pHeight = portalRect.height || 220;

        var left = rect.left + (rect.width / 2) - (pWidth / 2);
        left = Math.max(12, Math.min(window.innerWidth - pWidth - 12, left));

        var top = rect.top - pHeight - 10;
        if (top < 12) {
            top = Math.min(window.innerHeight - pHeight - 12, rect.bottom + 10);
        }

        tooltipPortal.style.left = Math.round(left) + 'px';
        tooltipPortal.style.top = Math.round(top) + 'px';
    }

    function showRewardTooltip(cardEl) {
        if (!tooltipPortal || !cardEl) return;
        var rewardId = cardEl.getAttribute('data-reward-id');
        var rewardObj = rewardLookupMap[rewardId];
        if (!rewardObj || !rewardObj.tooltipHtml) {
            hideRewardTooltip();
            return;
        }
        activeTooltipCard = cardEl;
        tooltipPortal.innerHTML = rewardObj.tooltipHtml;
        tooltipPortal.classList.add('visible');
        tooltipPortal.setAttribute('aria-hidden', 'false');
        positionTooltipPortal(cardEl);
    }

    function hideRewardTooltip() {
        activeTooltipCard = null;
        if (!tooltipPortal) return;
        tooltipPortal.classList.remove('visible');
        tooltipPortal.setAttribute('aria-hidden', 'true');
    }

    function tryClaim(id) {
        if (isBusy) return;
        if (pendingClaims[id]) return;
        var r = cfg.rewards.find(function (item) { return item.free.id === id || item.premium.id === id; });
        if (!r) return;
        var slotKey = r.free.id === id ? 'free' : 'premium';
        var backendTrack = slotKey === 'premium' ? 'elite' : 'free';
        if (hasClaimed(id)) return;
        if (slotKey === 'premium' && !state.progress.premium) {
            openUpgrade();
            return;
        }
        if (!claimable(r, slotKey)) {
            showToast(t('reachLevel', 'Alcanzá el nivel {level} para desbloquear esta recompensa.', { '{level}': r.tier }), true);
            return;
        }

        if (isLiveBackend) {
            isBusy = true;
            pendingClaims[id] = true;
            renderRewards();
            postAction('claim_reward', {
                tier: r.tier,
                track: backendTrack,
                vault_id: getSelectedVaultId(),
                idempotency_key: stableIdempotencyKey('claim', [cfg.season.id, cfg.account, r.tier, backendTrack])
            }).then(function (res) {
                isBusy = false;
                delete pendingClaims[id];
                if (!res || !res.ok) {
                    var reason = (res && res.error) ? String(res.error) : 'No se pudo reclamar la recompensa.';
                    // The reward is already in the vault: the claim did land and
                    // only the interface had to catch up. Mark it and continue
                    // instead of showing an error for a delivered reward.
                    if (/ya fue reclamada/i.test(reason)) {
                        markClaimed(id);
                        renderAll();
                        showToast('Esta recompensa ya estaba reclamada.');
                        return;
                    }
                    renderAll();
                    showToast(reason, true);
                    return;
                }
                if (res.state) syncStateFromServerPlayer(res.state);
                markClaimed(id);
                renderAll();
                showToast(res.replayed
                    ? t('alreadyInVault', '¡{name} ya estaba en tu Baúl!', { '{name}': r[slotKey].name })
                    : t('deliveredToVault', '¡{name} entregado en tu Baúl!', { '{name}': r[slotKey].name }));
            }).catch(function () {
                isBusy = false;
                delete pendingClaims[id];
                renderAll();
                showToast('Error de red al reclamar la recompensa.', true);
            });
            return;
        }

        state.progress.claimed.push(id);
        saveState();
        renderAll();
        showToast(t('claimedSuccess', '¡{name} reclamado con éxito!', { '{name}': r[slotKey].name }));
    }

    var maxXp = function () { return (cfg.season.tiers - 1) * cfg.season.xpPerLevel; };

    function getSource() {
        return cfg.sacrifices.find(function (s) { return s.key === selectedSource; }) || cfg.sacrifices[0];
    }

    function getCharacter() {
        return state.characters.find(function (c) { return c.id === selectedCharacter; }) || state.characters[0];
    }

    function sourceCost(s, q) {
        return s.unit * q;
    }

    function resourceLabel(source) {
        return source.key === 'exp' ? 'EXP' : (source.key === 'reset' ? 'Resets' : 'Grand Resets');
    }

    function quote() {
        var s = getSource();
        var c = getCharacter();
        var qtyInput = $('#sacrificeQuantity');
        var quantity = qtyInput ? Number(qtyInput.value) : 1;
        var balance = c ? Number(c.balances[s.balanceKey] || 0) : 0;
        var charLevel = c ? Number(c.level || 1) : 1;
        var meetsLevel = s.key !== 'exp' || charLevel >= (s.minLevel || 1);
        var availableUnits = (Number.isSafeInteger(balance) && meetsLevel) ? Math.floor(Math.max(0, balance - s.minBalance) / s.unit) : 0;
        var room = Math.ceil(Math.max(0, maxXp() - state.progress.xp) / s.xp);
        var maxQty = Math.max(0, Math.min(s.maxPerTx, availableUnits, room));
        var valid = !!s.enabled && meetsLevel && Number.isSafeInteger(quantity) && quantity >= 1 && quantity <= maxQty && Number.isSafeInteger(sourceCost(s, quantity));
        return {
            s: s,
            c: c,
            quantity: quantity,
            balance: balance,
            meetsLevel: meetsLevel,
            maxQty: maxQty,
            valid: valid,
            cost: valid ? sourceCost(s, quantity) : 0,
            gain: valid ? quantity * s.xp : 0
        };
    }

    function renderCharacters() {
        var charSelect = $('#sacrificeCharacter');
        if (!charSelect) return;
        charSelect.innerHTML = state.characters.map(function (c) {
            return '<option value="' + esc(c.id) + '">' + esc(c.name) + ' · ' + esc(c.className) + ' · Nv. ' + fmt(c.level) + '</option>';
        }).join('');
        if (!state.characters.some(function (c) { return c.id === selectedCharacter; })) {
            selectedCharacter = state.characters[0] ? state.characters[0].id : '';
        }
        charSelect.value = selectedCharacter;
    }

    function renderSources() {
        var c = getCharacter();
        var sourcesDiv = $('#sacrificeSources');
        if (!sourcesDiv || !c) return;
        sourcesDiv.innerHTML = cfg.sacrifices.map(function (s) {
            var bal = fmt(c.balances[s.balanceKey] || 0);
            return '<button type="button" class="source-card ' + (selectedSource === s.key ? 'selected' : '') + ' ' + (s.enabled ? '' : 'source-disabled') + '" data-source="' + esc(s.key) + '" aria-pressed="' + (selectedSource === s.key) + '" ' + (s.enabled ? '' : 'disabled') + '>' +
                '<span class="source-icon"><i class="fa-solid ' + s.icon + '"></i></span>' +
                '<span class="source-main"><strong>' + esc(s.name) + '</strong><small>Saldo: ' + bal + ' ' + esc(s.short) + '</small></span>' +
                '<span class="source-rate">+' + fmt(s.xp) + ' <i>BP XP</i><small>por ' + esc(s.detail) + '</small></span>' +
                '</button>';
        }).join('');
    }

    function renderCalculator() {
        var q = quote();
        var s = q.s;

        var qtyInput = $('#sacrificeQuantity');
        if (qtyInput) qtyInput.max = String(Math.max(1, q.maxQty));

        var qHint = $('#quantityHint');
        if (qHint) qHint.textContent = t('maxUnitsHint', 'MÁX. {max} UNIDADES · LÍMITE POR OPERACIÓN: {limit}', { '{max}': fmt(q.maxQty), '{limit}': fmt(s.maxPerTx) });

        var rPreview = $('#ratePreview');
        if (rPreview) rPreview.textContent = fmt(q.quantity) + ' × ' + fmt(s.xp) + ' BP XP';

        var yPreview = $('#yieldPreview');
        if (yPreview) yPreview.innerHTML = '+' + fmt(q.gain) + ' <small>BP XP</small>';

        var future = state.progress.xp + q.gain;
        var projLvl = $('#projectedLevel');
        if (projLvl) projLvl.textContent = levelFor(future) + ' / ' + cfg.season.tiers;

        var remMax = $('#remainingToMax');
        if (remMax) remMax.textContent = fmt(Math.max(0, maxXp() - state.progress.xp));

        var summary = $('#sacrificeSummary');
        if (summary) {
            summary.innerHTML = '<div><span>' + esc(t('youDeliver', 'ENTREGÁS')) + '</span><strong>' + (q.valid ? fmt(q.cost) + ' ' + resourceLabel(s) : '—') + '</strong></div>' +
                '<div><span>' + esc(t('balanceAfterOffering', 'SALDO TRAS OFRENDA')) + '</span><strong>' + (q.valid ? fmt(q.balance - q.cost) + ' ' + resourceLabel(s) : '—') + '</strong></div>' +
                '<div><span>' + esc(t('resultingLevel', 'NIVEL RESULTANTE')) + '</span><strong>' + (q.valid ? t('levelWord', 'Nivel') + ' ' + levelFor(future) : '—') + '</strong></div>';
        }

        var sacBtn = $('#sacrificeButton');
        if (sacBtn) sacBtn.disabled = !q.valid || isBusy;

        var err = '';
        if (!s.enabled) err = t('resourceDisabled', 'Este recurso está deshabilitado en la configuración de esta temporada.');
        else if (!q.meetsLevel) err = t('minimumLevel', 'El personaje debe tener al menos Nivel {level} para sacrificar EXP.', { '{level}': fmt(s.minLevel) });
        else if (q.maxQty < 1) err = state.progress.xp >= maxXp() ? t('maxLevelReached', 'El pase alcanzó el nivel máximo ({tiers}). ¡Felicitaciones!', { '{tiers}': cfg.season.tiers }) : t('insufficientBalance', 'Saldo insuficiente del personaje o reserva mínima protegida.');
        else if (!q.valid) err = t('invalidQuantity', 'Elegí una cantidad válida entre 1 y {max}.', { '{max}': fmt(q.maxQty) });

        var errEl = $('#sacrificeError');
        if (errEl) errEl.textContent = err;
    }

    function renderHistory() {
        var tbody = $('#sacrificeHistory');
        if (!tbody) return;
        var names = { exp: 'EXP', reset: 'Resets', resets: 'Resets', grandReset: 'Grand Resets', grand_resets: 'Grand Resets', unlock_elite: t('premiumLabel', 'Pase Élite'), claim: 'Recompensa', claim_all: 'Reclamo Múltiple', sacrifice: 'Sacrificio', free: 'Recompensa', elite: 'Recompensa Élite' };
        if (!state.history || state.history.length === 0) {
            tbody.innerHTML = '<tr><td colspan="5" style="text-align:center;padding:20px;color:var(--bp-muted);">' + esc(t('noOperations', 'Todavía no registraste operaciones en esta temporada.')) + '</td></tr>';
            return;
        }
        tbody.innerHTML = state.history.slice(0, 15).map(function (h) {
            var parsedDate = new Date(h.at);
            var dateStr = isNaN(parsedDate.getTime()) ? String(h.at || '') : parsedDate.toLocaleString('es-AR');
            var detailHtml = h.summary
                ? '<span class="bp-history-res">' + esc(names[h.actionType] || h.actionType || t('prize', 'Premio')) + '</span> ' + esc(h.summary)
                : '<span class="bp-history-res">' + esc(names[h.source] || h.source) + '</span> ' + fmt(h.cost);
            var gainHtml = h.xp > 0 ? ('+' + fmt(h.xp) + ' BP XP') : (h.summary ? t('deliveredToVaultShort', 'Entregado al Baúl') : t('completed', 'Completado'));
            return '<tr>' +
                '<td>' + esc(dateStr) + '</td>' +
                '<td class="bp-history-char">' + esc(h.character) + '</td>' +
                '<td>' + detailHtml + '</td>' +
                '<td class="bp-history-gain">' + esc(gainHtml) + '</td>' +
                '<td><span class="bp-history-status"><i class="fa-solid fa-circle-check"></i> CONFIRMADO</span></td>' +
                '</tr>';
        }).join('');
    }

    function renderSacrifices() {
        renderCharacters();
        renderSources();
        renderCalculator();
        renderHistory();
    }

    function chooseSource(key) {
        var src = cfg.sacrifices.find(function (s) { return s.key === key && s.enabled; });
        if (!src) return;
        selectedSource = src.key;
        var qtyInput = $('#sacrificeQuantity');
        if (qtyInput) {
            qtyInput.value = selectedSource === 'exp' ? '10' : (selectedSource === 'reset' ? '4' : '1');
        }
        renderSources();
        renderCalculator();
    }

    function closeModal() {
        var modalRoot = document.getElementById('modalRoot');
        if (modalRoot) modalRoot.innerHTML = '';
        document.body.style.overflow = '';
    }

    function openModal(inner) {
        hideRewardTooltip();
        var modalRoot = document.getElementById('modalRoot');
        if (!modalRoot) return;
        modalRoot.innerHTML = '<div class="bp-modal-scrim" role="presentation"><div class="bp-modal" role="dialog" aria-modal="true" aria-label="Detalles del Pase de Batalla">' + inner + '</div></div>';
        document.body.style.overflow = 'hidden';

        var scrim = modalRoot.querySelector('.bp-modal-scrim');
        if (scrim) {
            scrim.addEventListener('click', function (e) {
                if (e.target === scrim) closeModal();
            });
        }
        var closeBtns = modalRoot.querySelectorAll('[data-close], [data-close-second]');
        closeBtns.forEach(function (btn) {
            btn.addEventListener('click', closeModal);
        });
    }

    function openSacrificeReview() {
        var q = quote();
        if (!q.valid) {
            renderCalculator();
            showToast('El sacrificio no puede realizarse con los valores actuales.', true);
            return;
        }
        var c = q.c;
        var s = q.s;
        var cost = q.cost;
        var gain = q.gain;
        var quantity = q.quantity;

        var inner = '<button type="button" class="bp-modal-close" aria-label="' + esc(t('closeLabel', 'Cerrar')) + '" data-close><i class="fa-solid fa-xmark"></i></button>' +
            '<div class="bp-modal-kicker">' + esc(t('sacrificeConfirmHeading', 'CONFIRMACIÓN DE SACRIFICIO')) + '</div>' +
            '<h2>' + esc(t('sacrificeConfirmTitle', 'El precio del poder')) + '</h2>' +
            '<p>' + esc(t('sacrificeConfirmText', 'Estás a punto de consagrar recursos de {name}. Esta operación verifica que tu cuenta esté desconectada (Offline) y convierte el recurso en BP XP.', { '{name}': c.name })) + '</p>' +
            '<div class="bp-sacrifice-review">' +
            '<div><span>' + esc(t('offeringCharacter', 'PERSONAJE OFRENDANTE')) + '</span><b>' + esc(c.name) + ' (' + esc(c.className) + ')</b></div>' +
            '<div><span>' + esc(t('resourceDelivered', 'RECURSO ENTREGADO')) + '</span><b>' + fmt(cost) + ' ' + resourceLabel(s) + '</b></div>' +
            '<div><span>' + esc(t('xpCredited', 'BP XP ACREDITADOS')) + '</span><b>+' + fmt(gain) + ' BP XP</b></div>' +
            '<div><span>' + esc(t('levelAfterRitual', 'NIVEL TRAS EL RITUAL')) + '</span><b>' + levelFor(state.progress.xp + gain) + ' / ' + cfg.season.tiers + '</b></div>' +
            '</div>' +
            '<p class="bp-modal-safety"><i class="fa-solid fa-triangle-exclamation"></i> ' + esc(s.warning) + '</p>' +
            '<label class="bp-confirm-check"><input type="checkbox" id="confirmSacrifice"> ' + esc(t('understandLoss', 'Entiendo que perderé el recurso seleccionado ({amount}) de forma definitiva.', { '{amount}': fmt(cost) + ' ' + resourceLabel(s) })) + '</label>' +
            '<div class="bp-modal-actions">' +
            '<button type="button" class="bp-btn bp-btn-gold" id="confirmSacrificeButton" disabled><i class="fa-solid fa-fire"></i> ' + esc(t('consecrateSacrifice', 'CONSECRAR SACRIFICIO')) + '</button>' +
            '<button type="button" class="bp-btn bp-btn-outline" data-close-second>' + esc(t('cancel', 'CANCELAR')) + '</button>' +
            '</div>';

        openModal(inner);

        var modalRoot = document.getElementById('modalRoot');
        var chk = modalRoot.querySelector('#confirmSacrifice');
        var btn = modalRoot.querySelector('#confirmSacrificeButton');
        if (chk && btn) {
            chk.addEventListener('change', function (e) {
                btn.disabled = !e.target.checked || isBusy;
            });
            btn.addEventListener('click', function () {
                if (isBusy) return;
                if (isLiveBackend) {
                    isBusy = true;
                    btn.disabled = true;
                    btn.innerHTML = '<i class="fa-solid fa-spinner fa-spin"></i> PROCESANDO...';
                    postAction('sacrifice', {
                        character: c.name,
                        source_type: s.backendKey,
                        units: quantity
                    }).then(function (res) {
                        isBusy = false;
                        closeModal();
                        if (!res || !res.ok) {
                            renderAll();
                            showToast((res && res.error) ? res.error : 'No se pudo completar el sacrificio.', true);
                            return;
                        }
                        if (res.state) syncStateFromServerPlayer(res.state);
                        renderAll();
                        showToast(t('sacrificeConfirmed', '¡Sacrificio consagrado! +{xp} BP XP sumados.', { '{xp}': fmt(res.bpxp_gain || gain) }));
                    }).catch(function () {
                        isBusy = false;
                        closeModal();
                        renderAll();
                        showToast('Error de red al procesar el sacrificio.', true);
                    });
                    return;
                }

                var fresh = quote();
                if (!fresh.valid || fresh.s.key !== s.key || fresh.c.id !== c.id || fresh.quantity !== quantity || fresh.cost !== cost || fresh.gain !== gain) {
                    closeModal();
                    renderAll();
                    showToast(t('offeringChanged', 'El saldo o las tasas cambiaron. Revisá la ofrenda nuevamente.'), true);
                    return;
                }
                fresh.c.balances[s.balanceKey] -= cost;
                state.progress.xp += gain;
                state.history.unshift({
                    id: 'sac-' + Date.now() + '-' + state.history.length,
                    at: new Date().toISOString(),
                    character: c.name,
                    source: s.key,
                    cost: cost,
                    xp: gain,
                    actionType: 'sacrifice'
                });
                saveState();
                closeModal();
                renderAll();
                showToast(t('sacrificeConfirmed', '¡Sacrificio consagrado! +{xp} BP XP sumados.', { '{xp}': fmt(gain) }));
            });
        }
    }

    function openUpgrade() {
        if (state.progress.premium) {
            var rewEl = document.getElementById('bp-rewards');
            if (rewEl) rewEl.scrollIntoView({ behavior: 'smooth' });
            return;
        }
        var uq = cfg.unlockQuote || {};
        var mode = String(uq.mode || unlockConfig.unlock_mode || 'coins');
        var effPrice = Number(uq.effective_price !== undefined ? uq.effective_price : (unlockConfig.price || 0));
        var currLabel = String(uq.currency_label || unlockConfig.currency_label || unlockConfig.currency_code || 'WCoinC');
        var minVip = Number(uq.min_vip_level !== undefined ? uq.min_vip_level : (unlockConfig.min_vip_level || 1));
        var discount = Number(uq.discount_percent !== undefined ? uq.discount_percent : (unlockConfig.vip_discount_percent || 0));
        var balanceInfo = (uq.current_balance !== undefined && isLiveBackend)
            ? t('unlockBalance', 'Saldo disponible: {price} {currency}', { '{price}': fmt(uq.current_balance), '{currency}': currLabel })
            : describeUnlockMode();
        // The server states why the pass cannot be unlocked. The player reads
        // that reason here instead of pressing a button that will refuse.
        var blockReason = String(uq.block_reason || '');
        var canUnlock = uq.can_unlock === undefined ? true : !!uq.can_unlock;

        var reqLines = [];
        if (mode === 'coins') {
            reqLines.push('<div><i class="fa-solid fa-coins"></i> ' + esc(t('unlockCost', 'Costo de activación: {price} {currency}', { '{price}': fmt(effPrice), '{currency}': currLabel })) + '</div>');
        } else if (mode === 'vip') {
            reqLines.push('<div><i class="fa-solid fa-crown"></i> ' + esc(t('unlockRequirement', 'Requisito exclusivo: Rango VIP Nivel {level} o superior', { '{level}': minVip })) + '</div>');
        } else if (mode === 'both') {
            reqLines.push('<div><i class="fa-solid fa-crown"></i> ' + esc(t('unlockBoth', 'Requiere VIP Nv.{level}+ y {price} {currency}', { '{level}': minVip, '{price}': fmt(effPrice), '{currency}': currLabel })) + '</div>');
        } else if (mode === 'vip_discount') {
            reqLines.push('<div><i class="fa-solid fa-tags"></i> ' + esc(t('unlockFinal', 'Precio final: {price} {currency} ({discount}% Dto. para VIP Nv.{level}+)', { '{price}': fmt(effPrice), '{currency}': currLabel, '{discount}': discount, '{level}': minVip })) + '</div>');
        } else {
            reqLines.push('<div><i class="fa-solid fa-gift"></i> ' + esc(t('unlockPromo', 'Desbloqueo gratuito promocional de temporada')) + '</div>');
        }

        var inner = '<button type="button" class="bp-modal-close" aria-label="' + esc(t('closeLabel', 'Cerrar')) + '" data-close><i class="fa-solid fa-xmark"></i></button>' +
            '<img class="bp-modal-crest" src="' + esc(crestUrl) + '" alt="Emblema BattlePass">' +
            '<div class="bp-modal-kicker">EL SENDERO DE LOS ELEGIDOS</div>' +
            '<h2>Despertá el Pase Élite</h2>' +
            '<p>La ruta Élite desbloquea 40 recompensas prémium con ítems Excellent, Ancient, Armas 380, Alas y paquetes de WCoinC entregados directo a tu Baúl.</p>' +
            '<div class="bp-modal-benefits">' +
            reqLines.join('') +
            '<div><i class="fa-solid fa-check"></i> 40 recompensas Élite adicionales con entrega al Baúl</div>' +
            '<div><i class="fa-solid fa-check"></i> Desbloqueo retroactivo inmediato para tu Nivel actual (' + currentLevel() + ')</div>' +
            '<div><i class="fa-solid fa-wallet"></i> ' + esc(balanceInfo) + '</div>' +
            '</div>' +
            '<div class="bp-modal-actions">' +
            '<button type="button" class="bp-btn bp-btn-gold" id="activateEliteBtn"' + (canUnlock ? '' : ' disabled') + '><i class="fa-solid fa-crown"></i> ' + (isLiveBackend ? esc(t('unlockEliteAction', 'DESBLOQUEAR PASE ÉLITE')) : esc(t('activateSimulator', 'ACTIVAR PASE ÉLITE (SIMULADOR)'))) + '</button>' +
            '<button type="button" class="bp-btn bp-btn-outline" data-close-second>' + esc(t('later', 'MÁS TARDE')) + '</button>' +
            '</div>' +
            (blockReason ? '<p class="bp-modal-blocked"><i class="fa-solid fa-circle-exclamation"></i> ' + esc(blockReason) + '</p>' : '') +
            '<p class="bp-modal-note">' + (isLiveBackend ? 'La operación deduce el importe configurado de forma atómica a través del Omniversal SDK.' : 'Modo simulador activo. Iniciá sesión para adquirir el Pase Élite en tu cuenta.') + '</p>';

        openModal(inner);

        var modalRoot = document.getElementById('modalRoot');
        var actBtn = modalRoot.querySelector('#activateEliteBtn');
        if (actBtn) {
            actBtn.addEventListener('click', function () {
                if (isBusy) return;
                if (isLiveBackend) {
                    isBusy = true;
                    actBtn.disabled = true;
                    actBtn.innerHTML = '<i class="fa-solid fa-spinner fa-spin"></i> ACTIVANDO...';
                    postAction('unlock_elite', {
                        idempotency_key: stableIdempotencyKey('elite', [cfg.season.id, cfg.account])
                    }).then(function (res) {
                        isBusy = false;
                        closeModal();
                        if (!res || !res.ok) {
                            renderAll();
                            showToast((res && res.error) ? res.error : 'No se pudo activar el Pase Élite.', true);
                            return;
                        }
                        if (res.state) syncStateFromServerPlayer(res.state);
                        renderAll();
                        showToast('¡Pase Élite desbloqueado exitosamente!');
                    }).catch(function () {
                        isBusy = false;
                        closeModal();
                        renderAll();
                        showToast('Error de red al desbloquear el Pase Élite.', true);
                    });
                    return;
                }

                state.progress.premium = true;
                saveState();
                closeModal();
                renderAll();
                showToast('¡Pase Élite activado! Recompensas prémium desbloqueadas.');
            });
        }
    }

    function showRewardDetail(id) {
        var r = cfg.rewards.find(function (item) { return item.free.id === id || item.premium.id === id; });
        if (!r) return;
        var track = r.free.id === id ? 'free' : 'premium';
        var item = r[track];
        var isClaimableNow = claimable(r, track);
        var alreadyClaimed = hasClaimed(item.id);

        var inner = '<button type="button" class="bp-modal-close" aria-label="' + esc(t('closeLabel', 'Cerrar')) + '" data-close><i class="fa-solid fa-xmark"></i></button>' +
            '<div class="bp-modal-detail-icon">' + renderRewardIconHtml(item) + '</div>' +
            '<div class="bp-modal-detail-label">' + esc(t('levelLabel', 'NIVEL')) + ' ' + r.tier + ' · ' + (track === 'premium' ? esc(t('eliteTrackHeading', 'PASE ÉLITE')) : esc(t('rewardsFreeTrack', 'SENDERO GRATUITO'))) + '</div>' +
            '<h2>' + esc(item.name) + '</h2>' +
            '<p>' + esc(item.subtitle) + '. ' + esc(t('rewardDeliveryNote', 'Los ítems se insertan verificando espacio 2D (8×15) en el Baúl seleccionado.')) + '</p>' +
            (item.tooltipHtml ? '<div class="bp-modal-tooltip-preview">' + item.tooltipHtml + '</div>' : '') +
            '<div class="bp-modal-actions">' +
            (isClaimableNow && !alreadyClaimed ? '<button type="button" class="bp-btn bp-btn-gold" id="modalClaimRewardBtn"><i class="fa-solid fa-box-open"></i> RECLAMAR AL BAÚL</button>' : '') +
            '<button type="button" class="bp-btn bp-btn-outline" data-close-second>CERRAR</button>' +
            '</div>';

        openModal(inner);

        var modalRoot = document.getElementById('modalRoot');
        var claimBtn = modalRoot ? modalRoot.querySelector('#modalClaimRewardBtn') : null;
        if (claimBtn) {
            claimBtn.addEventListener('click', function () {
                closeModal();
                tryClaim(item.id);
            });
        }
    }

    function renderAll() {
        renderProgress();
        renderRewards();
        renderSacrifices();
    }

    function scrollCurrent() {
        var rail = $('#rewardRail');
        if (!rail) return;
        var col = rail.querySelector('[data-tier="' + currentLevel() + '"]');
        if (col) {
            rail.scrollTo({ left: Math.max(0, col.offsetLeft - rail.offsetLeft - 160), behavior: 'smooth' });
        }
    }

    // Attach Event Listeners
    var filterWrap = $('#rewardFilter');
    if (filterWrap) {
        filterWrap.addEventListener('click', function (e) {
            var btn = e.target.closest('[data-filter]');
            if (!btn) return;
            filter = btn.dataset.filter;
            filterWrap.querySelectorAll('[data-filter]').forEach(function (b) {
                b.classList.toggle('selected', b === btn);
            });
            renderRewards();
        });
    }

    var rPrev = $('#railPrev');
    if (rPrev) rPrev.addEventListener('click', function () {
        var rail = $('#rewardRail');
        if (rail) rail.scrollBy({ left: -450, behavior: 'smooth' });
    });

    var rNext = $('#railNext');
    if (rNext) rNext.addEventListener('click', function () {
        var rail = $('#rewardRail');
        if (rail) rail.scrollBy({ left: 450, behavior: 'smooth' });
    });

    var jumpBtn = $('#jumpToCurrent');
    if (jumpBtn) jumpBtn.addEventListener('click', scrollCurrent);

    var railEl = $('#rewardRail');
    if (railEl) {
        // The rail browses by hand: hold the pointer and move left or right,
        // the way a shelf of rewards moves under a finger. A browse never
        // claims the reward it started on.
        var railDrag = null;
        var railDragged = false;
        railEl.addEventListener('pointerdown', function (e) {
            if (e.pointerType === 'mouse' && e.button !== 0) return;
            railDragged = false;
            railDrag = { x: e.clientX, scroll: railEl.scrollLeft };
            railEl.classList.add('is-dragging');
        });
        railEl.addEventListener('pointermove', function (e) {
            if (!railDrag) return;
            var delta = e.clientX - railDrag.x;
            if (!railDrag.moved && Math.abs(delta) < 6) return;
            railDrag.moved = true;
            var before = railEl.scrollLeft;
            railEl.scrollLeft = railDrag.scroll - delta;
            // Only a browse that really moved the rail swallows the click that
            // follows it. A click that stays put still claims its reward.
            if (Math.abs(railEl.scrollLeft - before) > 2) railDragged = true;
        });
        var endRailDrag = function () {
            if (!railDrag) return;
            railDrag = null;
            railEl.classList.remove('is-dragging');
        };
        railEl.addEventListener('pointerup', endRailDrag);
        railEl.addEventListener('pointercancel', endRailDrag);
        railEl.addEventListener('pointerleave', endRailDrag);
        // The click that follows a browse is swallowed, so holding the rail
        // never claims a reward.
        railEl.addEventListener('click', function (e) {
            if (!railDragged) return;
            railDragged = false;
            e.preventDefault();
            e.stopPropagation();
        }, true);

        railEl.addEventListener('click', function (e) {
            var claimBtn = e.target.closest('[data-claim]');
            if (claimBtn) {
                e.stopPropagation();
                tryClaim(claimBtn.dataset.claim);
                return;
            }
            var detailCard = e.target.closest('[data-detail]');
            if (detailCard) {
                showRewardDetail(detailCard.dataset.detail);
            }
        });

        railEl.addEventListener('mouseover', function (e) {
            if (railDrag) return;
            var card = e.target.closest('.tier-reward[data-reward-id]');
            if (card) {
                showRewardTooltip(card);
            }
        });

        railEl.addEventListener('mousemove', function () {
            if (railDrag || !activeTooltipCard) return;
            positionTooltipPortal(activeTooltipCard);
        });

        railEl.addEventListener('mouseout', function (e) {
            var card = e.target.closest('.tier-reward[data-reward-id]');
            if (card && (!e.relatedTarget || !card.contains(e.relatedTarget))) {
                hideRewardTooltip();
            }
        });

        railEl.addEventListener('focusin', function (e) {
            var card = e.target.closest('.tier-reward[data-reward-id]');
            if (card) showRewardTooltip(card);
        });

        railEl.addEventListener('focusout', function () {
            hideRewardTooltip();
        });

        railEl.addEventListener('scroll', function () {
            if (activeTooltipCard) hideRewardTooltip();
        }, { passive: true });
    }

    window.addEventListener('scroll', function () {
        if (activeTooltipCard) hideRewardTooltip();
    }, { passive: true });

    var charSel = $('#sacrificeCharacter');
    if (charSel) {
        charSel.addEventListener('change', function (e) {
            selectedCharacter = e.target.value;
            renderSources();
            renderCalculator();
        });
    }

    var srcGrid = $('#sacrificeSources');
    if (srcGrid) {
        srcGrid.addEventListener('click', function (e) {
            var b = e.target.closest('[data-source]');
            if (b) chooseSource(b.dataset.source);
        });
    }

    var qtyInp = $('#sacrificeQuantity');
    if (qtyInp) qtyInp.addEventListener('input', renderCalculator);

    var qMinus = $('#qtyMinus');
    if (qMinus) qMinus.addEventListener('click', function () {
        if (!qtyInp) return;
        qtyInp.value = Math.max(1, Number(qtyInp.value || 1) - 1);
        renderCalculator();
    });

    var qPlus = $('#qtyPlus');
    if (qPlus) qPlus.addEventListener('click', function () {
        if (!qtyInp) return;
        qtyInp.value = Math.min(999999, Number(qtyInp.value || 0) + 1);
        renderCalculator();
    });

    var sacButton = $('#sacrificeButton');
    if (sacButton) sacButton.addEventListener('click', openSacrificeReview);

    var upgButton = $('#upgradeButton');
    if (upgButton) upgButton.addEventListener('click', openUpgrade);

    var claimAll = $('#claimAllButton');
    if (claimAll) {
        claimAll.addEventListener('click', function () {
            if (isBusy) return;
            if (isLiveBackend) {
                isBusy = true;
                claimAll.disabled = true;
                postAction('claim_all', {
                    claim_all: true,
                    vault_id: getSelectedVaultId()
                }).then(function (res) {
                    isBusy = false;
                    if (!res || !res.ok) {
                        renderAll();
                        showToast((res && res.error) ? res.error : 'No se pudieron reclamar las recompensas.', true);
                        return;
                    }
                    if (res.state) syncStateFromServerPlayer(res.state);
                    renderAll();
                    showToast('¡' + (res.claimed_count || 1) + ' recompensas entregadas en tu Baúl!');
                }).catch(function () {
                    isBusy = false;
                    renderAll();
                    showToast('Error de red al reclamar las recompensas.', true);
                });
                return;
            }

            var claimed = 0;
            cfg.rewards.forEach(function (r) {
                ['free', 'premium'].forEach(function (t) {
                    if (claimable(r, t)) {
                        state.progress.claimed.push(r[t].id);
                        claimed++;
                    }
                });
            });
            if (claimed) {
                saveState();
                renderAll();
                showToast('¡' + claimed + ' recompensas reclamadas!');
            }
        });
    }

    var resetBtn = $('#resetDemo');
    if (resetBtn) {
        resetBtn.addEventListener('click', function () {
            localStorage.removeItem(storageKey);
            state = loadState();
            renderAll();
            showToast('Estado del simulador restaurado.');
        });
    }

    // Subnav smooth scroll
    root.querySelectorAll('.bp-nav-link[data-anchor]').forEach(function (link) {
        link.addEventListener('click', function (e) {
            var targetId = 'bp-' + link.dataset.anchor;
            var targetEl = document.getElementById(targetId);
            if (targetEl) {
                e.preventDefault();
                targetEl.scrollIntoView({ behavior: 'smooth' });
                root.querySelectorAll('.bp-nav-link').forEach(function (l) { l.classList.remove('active'); });
                link.classList.add('active');
            }
        });
    });

    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape') {
            hideRewardTooltip();
            closeModal();
        }
    });

    // Initial render
    renderAll();
    setTimeout(scrollCurrent, 400);

})(window);
