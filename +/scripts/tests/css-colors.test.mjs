import assert from 'node:assert/strict';
import { test } from 'node:test';
import { fileURLToPath } from 'node:url';
import { checkColors, checkRepository } from '../../packages/build/css-colors.mjs';

const root = fileURLToPath(new URL('../../../', import.meta.url));

const check = (css) => checkColors([{ css, file: 'a.css' }]);

test('the admin stylesheets write a transparent colour as a color-mix', () => {
    assert.deepEqual(checkRepository({ root, stylesheets: ['+/styles/admin'] }), []);
});

test('a color-mix with transparent and a colour without an alpha pass', () => {
    assert.deepEqual(check('.a { box-shadow: 0 1px 1px color-mix(in srgb, var(--b) 4%, transparent); color: rgb(0 0 0); fill: #fff }'), []);
});

test('rgba, hsla, a slash alpha and a hex with an alpha fail', () => {
    for (const color of ['rgba(0, 0, 0, 0.1)', 'hsla(0, 0%, 0%, 0.1)', 'rgb(0 0 0 / 10%)', 'hsl(0 0% 0% / 0.1)', 'rgb(var(--b) / 0.5)', '#0000001a', '#0001']) {
        assert.deepEqual(check(`\n.a { color: ${color} }`), [`a.css:2 write "${color}" with a color-mix() with transparent`], color);
    }
});

test('a color-mix with transparent in another colour space fails', () => {
    assert.match(check('.a { color: color-mix(in oklab, red 10%, transparent) }')[0], /in srgb/);
    assert.deepEqual(check('.a { color: color-mix(in oklab, red 10%, white) }'), []);
});

test('a Sass colour function fails', () => {
    assert.match(check('.a { color: lighten(#007017, 5) }')[0], /CSS can read/);
});

test('a selector, a comment and a string are skipped', () => {
    assert.deepEqual(check('#feed, #deadbeef { /* rgba(0,0,0,.1) */ content: "rgba("; &:hover { color: red } }'), []);
});
