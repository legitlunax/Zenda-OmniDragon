'use strict';
const assert = require('node:assert/strict');
const requests = require('../../admincp/js/omnidragon-editor.js');
(async function () {
    const pending = [];
    const api = requests((url, options) => new Promise(resolve => pending.push({resolve, options})), '/api/');
    const old = api.read('account', {account: 'Alpha'});
    const current = api.read('account', {account: 'Beta'});
    assert.equal(pending[0].options.signal.aborted, true);
    pending[1].resolve({ok: true, json: async () => ({data: {account: 'Beta'}})});
    assert.deepEqual(await current, {account: 'Beta'});
    pending[0].resolve({ok: true, json: async () => ({data: {account: 'Alpha'}})});
    assert.equal(await old, null);
    const canceled = api.read('character'); api.cancel();
    pending[2].resolve({ok: true, json: async () => ({data: {name: 'Old'}})});
    assert.equal(await canceled, null);
    const failure = api.read('account');
    pending[3].resolve({ok: false, json: async () => ({error: {message: 'Owner required'}})});
    await assert.rejects(failure, /Owner required/);
    assert.equal(pending[0].options.credentials, 'same-origin');
    assert.equal(pending[0].options.cache, 'no-store');
    const timers = new Map(); let timerId = 0;
    const clock = {setTimeout(callback, delay) { assert.equal(delay, 15000); const id = ++timerId; timers.set(id, callback); return id; }, clearTimeout(id) { timers.delete(id); }};
    const stalled = [];
    const bounded = requests((url, options) => new Promise(resolve => stalled.push({resolve, options})), '/api/', clock);
    const timedOut = bounded.read('account');
    const timeoutAssertion = assert.rejects(timedOut, /Read timed out\. Please retry\./);
    timers.values().next().value();
    await timeoutAssertion;
    assert.equal(stalled[0].options.signal.aborted, true);
    assert.equal(timers.size, 0);
    const retried = bounded.read('account');
    stalled[1].resolve({ok: true, json: async () => ({data: {account: 'Fresh'}})});
    assert.deepEqual(await retried, {account: 'Fresh'});
    assert.equal(timers.size, 0);
    // Deadline covers response decoding too, not only initial fetch headers.
    const decoding = bounded.read('account');
    stalled[2].resolve({ok: true, json: () => new Promise(() => {})});
    await Promise.resolve();
    const decodingAssertion = assert.rejects(decoding, /Read timed out/);
    timers.values().next().value(); await decodingAssertion;
    assert.equal(timers.size, 0);
    const canceledStall = bounded.read('account'); bounded.cancel();
    assert.equal(await canceledStall, null);
    assert.equal(timers.size, 0);
    assert.equal(stalled[3].options.signal.aborted, true);
    // Canceling a superseded request must not clear the new request's deadline.
    const superseded = bounded.read('account');
    const replacement = bounded.read('account');
    assert.equal(await superseded, null);
    assert.equal(timers.size, 1);
    const replacementAssertion = assert.rejects(replacement, /Read timed out/);
    timers.values().next().value(); await replacementAssertion;
    assert.equal(timers.size, 0);
    const diagnosticCases = [
        [{ok: false, json: async () => ({error: {message: 'Read unavailable.', request_id: '0123456789abcdef'}})}, /Read unavailable\. Reference: 0123456789abcdef/],
        [{ok: false, json: async () => ({error: {message: 'Read unavailable.', request_id: '<unsafe-reference>'}})}, /^Read unavailable\.$/],
        [{ok: false, json: async () => ({error: {message: {secret: 'not a message'}, request_id: 'short'}})}, /^Read unavailable\.$/],
        [{ok: false, json: async () => ({error: {message: 'Denied', request_id: 'a'.repeat(65)}})}, /^Denied$/],
        [{ok: true, json: async () => { throw new SyntaxError('private HTML response'); }}, /^Invalid server response\. Please retry\.$/],
        ...[null, [], 'private response', {}, {data: null}, {data: []}, {data: 'private row'}].map(body => [{ok: true, json: async () => body}, /^Invalid server response\. Please retry\.$/])
    ];
    for (const [response, expected] of diagnosticCases) {
        const diagnostic = requests(async () => response, '/api/', clock);
        await assert.rejects(diagnostic.read('account'), error => expected.test(error.message));
        assert.equal(timers.size, 0);
    }
    const valid = requests(async () => ({ok: true, json: async () => ({data: {account: '<literal>'}})}), '/api/', clock);
    assert.deepEqual(await valid.read('account'), {account: '<literal>'});
    assert.equal(timers.size, 0);
    console.log('PASS: ' + (23 + diagnosticCases.length * 2) + ' OmniDragon Editor cancellation, deadline, diagnostics and transport checks.');
}()).catch(error => { console.error(error); process.exitCode = 1; });