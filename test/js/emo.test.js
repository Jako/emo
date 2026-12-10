/**
 * emo JavaScript tests
 *
 * Run with `npm run test:js` (Node.js 18 or newer, no dependencies).
 * The browser script is loaded in a vm context with a minimal document.
 */
const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const source = fs.readFileSync(path.join(__dirname, '../../source/js/emo.js'), 'utf8');

const STANDARD = 'ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz0123456789+/';
// A fixed shuffle of the custom alphabet 'ABC…xyz0123456789+.'
const KEY = 'qPzLmWx3vKd9JhGf+TnBcRs7YuEa.ZtXeOiS5NgHb1VyDkCj0MlIrAo2Fw8U4Q6p';

/**
 * Encode like the PHP class: standard base 64 without padding in the custom alphabet.
 */
function encode(data, key = KEY) {
    const base64 = Buffer.from(data, 'utf8').toString('base64').replace(/=+$/, '');
    return [...base64].map((c) => key[STANDARD.indexOf(c)]).join('');
}

/**
 * Load the script in a fresh context and set the address array.
 */
function load(addresses, elements = {}) {
    const context = vm.createContext({
        document: {getElementById: (id) => elements[id] || null},
        window: {},
        emo_addresses: addresses
    });
    vm.runInContext(source, context);
    return context;
}

test('the test key is a permutation of the custom alphabet', () => {
    const alphabet = 'ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz0123456789+.';
    assert.equal([...KEY].sort().join(''), [...alphabet].sort().join(''));
});

test('decode_base64 round trips every unpadded length', () => {
    const ctx = load([KEY]);
    for (const text of ['a', 'ab', 'abc', 'abcd', 'abcde', 'abcdef', 'a@example.com']) {
        assert.equal(ctx.decode_base64(encode(text)), text);
    }
});

test('decode_base64 never adds NUL characters for the last short block', () => {
    const ctx = load([KEY]);
    for (const text of ['a', 'ab', 'abcd', 'abcde']) {
        assert.ok(!ctx.decode_base64(encode(text)).includes('\0'), text);
    }
});

test('decode_base64 decodes UTF-8 text', () => {
    const ctx = load([KEY]);
    for (const text of ['info@müller.de', 'Straße €', 'Ünïcödé 😀']) {
        assert.equal(ctx.decode_base64(encode(text)), text);
    }
});

test('decode_base64 returns the raw bytes for invalid UTF-8', () => {
    const ctx = load([KEY]);
    // A lone 0xE4 byte is not valid UTF-8 (it is "ä" in Latin-1)
    const base64 = Buffer.from([0xe4]).toString('base64').replace(/=+$/, '');
    const crypted = [...base64].map((c) => KEY[STANDARD.indexOf(c)]).join('');
    assert.equal(ctx.decode_base64(crypted), 'ä');
});

test('decode_base64 uses the key in the first array entry', () => {
    const otherKey = [...KEY].reverse().join('');
    const ctx = load([otherKey]);
    assert.equal(ctx.decode_base64(encode('a@example.com', otherKey)), 'a@example.com');
});

test('decrypt_string decrypts an index of the address array', () => {
    const ctx = load([KEY, encode('one@example.com'), encode('two@example.com')]);
    assert.equal(ctx.decrypt_string(1), 'one@example.com');
    assert.equal(ctx.decrypt_string(2), 'two@example.com');
});

test('decrypt_string returns an error message for an invalid index', () => {
    const ctx = load([KEY, encode('one@example.com'), '']);
    assert.equal(ctx.decrypt_string(5), 'Error, not a valid index.');
    assert.equal(ctx.decrypt_string(2), 'Error, not a valid index.');
});

test('decrypt_string caches the decrypted strings', () => {
    const addresses = [KEY, encode('one@example.com')];
    const ctx = load(addresses);
    assert.equal(ctx.decrypt_string(1), 'one@example.com');
    addresses[1] = encode('changed@example.com');
    assert.equal(ctx.decrypt_string(1), 'one@example.com');
});

test('emo_replace replaces the placeholder content and skips the key entry', () => {
    const elements = {
        _emoaddrId1: {firstChild: {}, innerHTML: 'placeholder', removeChild(child) { this.removed = child; }},
        _emoaddrId2: {firstChild: null, innerHTML: 'placeholder', removeChild() { throw new Error('no child'); }}
    };
    const link = '<a class="emo_address" href="mailto:a@example.com">a@example.com</a>';
    const ctx = load([KEY, encode(link), encode('b@example.com')], elements);
    ctx.emo_replace();

    assert.equal(elements._emoaddrId1.innerHTML, link);
    assert.ok(elements._emoaddrId1.removed, 'the fallback child is removed');
    assert.equal(elements._emoaddrId2.innerHTML, 'b@example.com');
});

test('emo_replace ignores placeholders that are not in the document', () => {
    const ctx = load([KEY, encode('a@example.com'), encode('b@example.com')], {});
    assert.doesNotThrow(() => ctx.emo_replace());
});

test('addLoadEvent chains the load handlers in order', () => {
    const ctx = load([KEY]);
    const calls = [];
    ctx.window.onload = null;
    ctx.addLoadEvent(() => calls.push('first'));
    ctx.addLoadEvent(() => calls.push('second'));
    ctx.window.onload();
    assert.deepEqual(calls, ['first', 'second']);
});
