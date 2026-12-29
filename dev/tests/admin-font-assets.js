'use strict';
// Source and bundled-font checks only. No HTTP, installed configuration or writes.
const fs = require('fs');
const path = require('path');
const assert = require('assert');
const root = path.resolve(__dirname, '../..');
const admin = path.join(root, 'admincp');
let checks = 0;
function check(value, label) { assert.ok(value, label); checks++; }
function read(file) { return fs.readFileSync(file, 'utf8').replace(/^\uFEFF/, ''); }
const css = read(path.join(admin, 'css/vendor/fontawesome/css/all.min.css'));
check(css.includes('Font Awesome Free 6.4.0'), 'AdminCP uses its own complete local Font Awesome bundle.');
const known = new Set(Array.from(css.matchAll(/\.(fa-[a-z0-9-]+)(?=[:\s,{.])/g), match => match[1]));
const glyphs = new Map();
for (const rule of css.matchAll(/([^{}]+)\{content:"\\([0-9a-f]+)"\}/g)) {
    for (const name of rule[1].matchAll(/\.(fa-[a-z0-9-]+):before/g)) glyphs.set(name[1], parseInt(rule[2], 16));
}
// Verify cmap coverage against the actual TTF files, not CSS names alone.
function fontCodepoints(file) {
    const data = fs.readFileSync(file), tables = data.readUInt16BE(4);
    let cmap;
    for (let index = 0; index < tables; index++) {
        const offset = 12 + index * 16;
        if (data.toString('ascii', offset, offset + 4) === 'cmap') cmap = data.readUInt32BE(offset + 8);
    }
    check(cmap !== undefined, 'Bundled font has a character map: ' + path.basename(file));
    const result = new Set();
    for (let index = 0; index < data.readUInt16BE(cmap + 2); index++) {
        const record = cmap + 4 + index * 8;
        const platform = data.readUInt16BE(record), encoding = data.readUInt16BE(record + 2);
        if (platform !== 0 && !(platform === 3 && [1, 10].includes(encoding))) continue;
        const offset = cmap + data.readUInt32BE(record + 4), format = data.readUInt16BE(offset);
        if (format === 12) {
            for (let group = 0; group < data.readUInt32BE(offset + 12); group++) {
                const pos = offset + 16 + group * 12;
                const start = data.readUInt32BE(pos), end = data.readUInt32BE(pos + 4), glyph = data.readUInt32BE(pos + 8);
                for (let point = start; point <= end; point++) if (glyph + point - start !== 0) result.add(point);
            }
        } else if (format === 4) {
            const count = data.readUInt16BE(offset + 6) / 2;
            const ends = offset + 14, starts = ends + count * 2 + 2, deltas = starts + count * 2, ranges = deltas + count * 2;
            for (let segment = 0; segment < count; segment++) {
                const start = data.readUInt16BE(starts + segment * 2), end = data.readUInt16BE(ends + segment * 2);
                const delta = data.readInt16BE(deltas + segment * 2), range = data.readUInt16BE(ranges + segment * 2);
                for (let point = start; point <= end && point !== 65535; point++) {
                    let glyph = range ? data.readUInt16BE(ranges + segment * 2 + range + (point - start) * 2) : (point + delta) & 65535;
                    if (range && glyph) glyph = (glyph + delta) & 65535;
                    if (glyph) result.add(point);
                }
            }
        }
    }
    return result;
}
const coverage = {};
for (const [style, filename] of Object.entries({solid: 'fa-solid-900.ttf', regular: 'fa-regular-400.ttf', brands: 'fa-brands-400.ttf'})) {
    coverage[style] = fontCodepoints(path.join(admin, 'css/vendor/fontawesome/webfonts', filename));
}
function sources(directory) {
    return fs.readdirSync(directory, {withFileTypes: true}).flatMap(entry => {
        const file = path.join(directory, entry.name);
        return entry.isDirectory() ? sources(file) : (/\.php$/.test(entry.name) ? [file] : []);
    });
}
const files = sources(admin).concat(fs.readdirSync(path.join(admin, 'js')).filter(name => name.endsWith('.js')).map(name => path.join(admin, 'js', name)));
for (const file of files) {
    const source = read(file);
    for (const icon of new Set(source.match(/\bfa-[a-z0-9-]+/g) || [])) {
        check(['fa-solid', 'fa-regular', 'fa-brands'].includes(icon) || known.has(icon), 'Supported icon ' + icon + ' in ' + path.relative(root, file));
    }
    for (const match of source.matchAll(/\b(fas|far|fab|fa-solid|fa-regular|fa-brands|fa)\s+(fa-[a-z0-9-]+)/g)) {
        if (!glyphs.has(match[2])) continue; // Utility classes do not declare a glyph.
        const style = ['far', 'fa-regular'].includes(match[1]) ? 'regular' : (['fab', 'fa-brands'].includes(match[1]) ? 'brands' : 'solid');
        check(coverage[style].has(glyphs.get(match[2])), 'Icon has a ' + style + ' glyph: ' + match[2] + ' in ' + path.relative(root, file));
    }
}
for (const filename of ['style.css', 'style.min.css']) {
    const source = read(path.join(admin, 'css', filename));
    check(source.includes('vendor/fontawesome/css/all.min.css') && !source.includes('icons/font-awesome/css/fontawesome-all.css'), 'Theme loads the current icon bundle: ' + filename);
    check((source.match(/@import url\("vendor\/nunito\/fonts\.css"\)/g) || []).length === 1, 'Theme imports Nunito once: ' + filename);
}
const head = read(path.join(admin, 'inc/stylesheets.php'));
const queue = Array.from(head.matchAll(/'([^']+\.css)'/g), match => path.join(admin, match[1])).concat(path.join(admin, 'css/style.css'));
const visited = new Set();
while (queue.length) {
    const file = queue.shift();
    if (visited.has(file)) continue;
    visited.add(file);
    check(fs.existsSync(file), 'Admin stylesheet exists: ' + path.relative(root, file));
    const source = read(file);
    for (const match of source.matchAll(/url\(\s*["']?([^\)"']+)["']?\s*\)|@import\s+["']([^"']+)/g)) {
        const url = (match[1] || match[2]).trim();
        if (/^(?:data:|#)/.test(url)) continue;
        check(!/^(?:https?:)?\/\//.test(url), 'AdminCP fonts and styles satisfy its same-origin CSP: ' + url);
        const target = path.resolve(path.dirname(file), url.split(/[?#]/)[0]);
        if (/\.(?:css|woff2?|ttf|eot|svg)$/i.test(target)) {
            check(fs.existsSync(target), 'Bundled stylesheet/font dependency exists: ' + url);
            if (target.endsWith('.css')) queue.push(target);
        }
    }
}
console.log('PASS: ' + checks + ' AdminCP icon names, font glyphs, local dependencies and stylesheet checks. No HTTP or writes.');
