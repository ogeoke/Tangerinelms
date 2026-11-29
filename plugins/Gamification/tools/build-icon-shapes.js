/**
 * Builds data/lucide-icon-shapes.json - the shapes of every icon in the LMS's own Lucide build
 * (templates/standard/script/lucide.min.js), so the server can draw a badge's icon into the pictures it makes (the
 * shared-badge preview and the Open Badges image, Sharing\IconRenderer) without an SVG library.
 *
 *   node plugins/Gamification/tools/build-icon-shapes.js
 *
 * Output: { "version": "<lucide version>", "icons": { "<name>": [[tag, {attr: value}], ...] } }, the name being the one
 * the icon picker stores on a badge without its hyphens. Re-run it after the LMS upgrades Lucide (like build-icon-registry.js).
 */
'use strict';

const fs = require('fs');
const path = require('path');

const root = path.resolve(__dirname, '..', '..', '..');
const bundle = path.join(root, 'templates/standard/script/lucide.min.js');
const out = path.join(__dirname, '..', 'data', 'lucide-icon-shapes.json');

const lucide = require(bundle);
const version = (fs.readFileSync(bundle, 'utf8').match(/lucide v([0-9.]+)/) || [])[1] || 'unknown';
// keyed without hyphens ('arrow-down-0-1' -> 'arrowdown01'), as Lucide's PascalCase names do not say where digits split
const key = (name) => name.toLowerCase();

const icons = {};
for (const [name, node] of Object.entries(lucide.icons)) {
    if (icons[key(name)]) continue; // an alias (ArrowDownAZ / ArrowDownAz): same shapes
    icons[key(name)] = node.filter(Array.isArray).map(([tag, attrs]) => {
        const kept = {};
        for (const [k, v] of Object.entries(attrs || {})) {
            if (k !== 'key') kept[k] = v;
        }
        return [tag, kept];
    });
}

fs.mkdirSync(path.dirname(out), { recursive: true });
fs.writeFileSync(out, JSON.stringify({ version, icons }));
console.log('Wrote ' + Object.keys(icons).length + ' icons (lucide ' + version + ') to ' + path.relative(root, out));
