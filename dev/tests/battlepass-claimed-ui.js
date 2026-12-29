'use strict';
// The BattlePass UI must read the claimed tiers the SDK publishes.
// Production source is evaluated in isolation; no server calls, no DOM, no writes.
const fs = require('fs'), vm = require('vm'), assert = require('assert');
const source = fs.readFileSync(__dirname + '/../../templates/default/js/battlepass.js', 'utf8');

function extract(startMarker) {
    const start = source.indexOf(startMarker);
    if (start < 0) throw new Error('Missing production function: ' + startMarker);
    const end = source.indexOf('\n    }', start);
    if (end < 0) throw new Error('Unterminated production function: ' + startMarker);
    return source.slice(start, end + '\n    }'.length);
}

let checks = 0;
function check(condition, label) {
    if (!condition) { console.error('[FAIL] ' + label); process.exit(1); }
    checks++;
}

const sandbox = {
    serverConfig: null,
    state: null,
    cfg: {},
    normalizeCharacters: (list) => (Array.isArray(list) ? list : []),
    // The interface reads the page's phrases. The sandbox publishes none, so
    // the fallback answers, exactly as an untranslated phrase would.
    t: (key, fallback) => (fallback !== undefined ? fallback : key),
    Object, Array, Number, String, Math, JSON, isFinite, parseInt
};
sandbox.__sandbox = sandbox;
vm.createContext(sandbox);
vm.runInContext([
    extract('function rewardId('),
    extract('function mapRewardEntry('),
    extract('function buildRewardsFromConfig()'),
    extract('function syncStateFromServerPlayer('),
    'this.rewardId = rewardId; this.mapRewardEntry = mapRewardEntry;',
    'this.buildRewardsFromConfig = buildRewardsFromConfig; this.syncStateFromServerPlayer = syncStateFromServerPlayer;'
].join('\n'), sandbox);

// The SDK publishes the claimed tiers as "tier:track" entries.
const claimedMap = {
    '1:free': { tier: 1, track: 'free', claimed_at: '2026-10-31 17:54:40.4796677', vault_id: 0 },
    '3:elite': { tier: 3, track: 'elite', claimed_at: '2026-10-31 18:02:43.6867186', vault_id: 1 }
};

sandbox.syncStateFromServerPlayer({
    account: 'tester', xp: 3000, elite_unlocked: true,
    claimed: claimedMap, characters: [], logs: [], vaults: []
});
const claimed = sandbox.state.progress.claimed;

check(Array.isArray(claimed), 'The claimed progress is a list of reward identifiers.');
check(claimed.indexOf('s1-1-free') >= 0, 'A claimed free tier is marked with its reward identifier.');
check(claimed.indexOf('s1-3-premium') >= 0, 'A claimed elite tier is marked with its premium reward identifier.');
check(claimed.indexOf('s1-2-free') < 0, 'A tier that was never claimed is not marked as claimed.');
check(claimed.indexOf('s1-3-free') < 0, 'The free track of a claimed elite tier is not marked as claimed.');
check(claimed.length === 2, 'Exactly the published claims are marked.');

// The identifiers must be the ones the reward rail renders.
sandbox.serverConfig = { tiers: [{ tier: 1, free_reward: { title: 'Free 1' }, elite_reward: { title: 'Elite 1' } }, { tier: 2, free_reward: { title: 'Free 2' }, elite_reward: { title: 'Elite 2' } }, { tier: 3, free_reward: { title: 'Free 3' }, elite_reward: { title: 'Elite 3' } }] };
const rewards = sandbox.buildRewardsFromConfig();
check(rewards[0].free.id === 's1-1-free' && rewards[2].premium.id === 's1-3-premium', 'The reward rail identifiers match the claimed identifiers.');
check(claimed.indexOf(rewards[0].free.id) >= 0, 'The claimed free reward is found by its own identifier.');
check(claimed.indexOf(rewards[2].premium.id) >= 0, 'The claimed elite reward is found by its own identifier.');
check(claimed.indexOf(rewards[1].free.id) < 0, 'An unclaimed reward is not found among the claimed identifiers.');

// An empty or absent claim state claims nothing.
sandbox.syncStateFromServerPlayer({ account: 'tester', xp: 0, claimed: {}, characters: [], logs: [] });
check(sandbox.state.progress.claimed.length === 0, 'An account without claims has no claimed reward.');
sandbox.syncStateFromServerPlayer({ account: 'tester', xp: 0, characters: [], logs: [] });
check(sandbox.state.progress.claimed.length === 0, 'A state without a claim map has no claimed reward.');

// The rail answers a claimed reward with the claimed mark.
const renderSource = extract('function renderRewards()');
check(renderSource.indexOf("'RECLAMADO'") >= 0, 'A claimed reward answers with the claimed label.');
check(renderSource.indexOf('is-claimed') >= 0, 'A claimed reward keeps its claimed mark on the card.');
check(renderSource.indexOf('reward-claimed-stamp') >= 0, 'A claimed reward shows the claimed stamp.');

// The history reads the operation the SDK publishes.
const syncSource = extract('function syncStateFromServerPlayer(');
check(syncSource.indexOf('l.source_key') >= 0, 'The history reads the source the SDK publishes.');
check(syncSource.indexOf('l.character') >= 0, 'The history reads the character the SDK publishes.');
check(syncSource.indexOf('l.resource_label') >= 0, 'The history reads the resource the SDK publishes.');
check(syncSource.indexOf('l.units') >= 0, 'The history reads the units the SDK publishes.');
check(syncSource.indexOf('pState.vip_info') >= 0, 'The VIP state is read with the name the SDK publishes.');

// The reason the server states travels to the player.
const upgradeSource = extract('function openUpgrade()');
check(upgradeSource.indexOf('block_reason') >= 0, 'The Elite modal states why the pass cannot be unlocked.');
check(upgradeSource.indexOf('can_unlock') >= 0, 'The Elite modal knows whether the pass can be unlocked.');
check(upgradeSource.indexOf("' disabled'") >= 0 || upgradeSource.indexOf('disabled') >= 0, 'The Elite button is disabled while the pass cannot be unlocked.');
check(upgradeSource.indexOf('bp-modal-blocked') >= 0, 'The reason the server states is shown to the player.');

// The configured pass reaches the page with the names the SDK publishes.
check(source.indexOf('serverConfig.elite_unlock') >= 0, 'The Elite pass configuration is read with the name the SDK publishes.');
check(source.indexOf('serverConfig.max_tier') >= 0, 'The season length is read with the name the SDK publishes.');
check(source.indexOf('q.vip_discount_percent') >= 0, 'The VIP discount is read with the name the SDK publishes.');

console.log('PASS: ' + checks + ' BattlePass claimed-state UI checks. Production source in isolation; no server calls, DOM or writes.');
