/**
 * The check of the transparent colours in the stylesheets of the admin screens.
 *
 * - a transparent colour is color-mix(in srgb, {colour} {n}%, transparent)
 * - rgba(), hsla(), a slash alpha and a hex with an alpha fail
 * - a Sass colour function fails
 */
import { readFileSync } from 'fs';
import path from 'path';
import { listFiles } from './css-names.mjs';

const FORMS = [
    [/\b(?:hsla|rgba)\(/i, 'a color-mix() with transparent'],
    [/\b(?:hsl|rgb)\((?:[^()]|\([^()]*\))*\//i, 'a color-mix() with transparent'], // a slash alpha
    [/#(?:[0-9a-f]{4}|[0-9a-f]{8})\b/i, 'a color-mix() with transparent'], // a hex with an alpha
    [/\bcolor-mix\(\s*in\s+(?!srgb\b)[^;]*\btransparent\b/i, 'a color-mix() in srgb'],
    [/\b(?:darken|fade-in|fade-out|lighten|transparentize)\(/i, 'a colour that CSS can read'],
];

/**
 * The declarations of a stylesheet with their line.
 *
 * @return {{ line: number, value: string }[]}
 */
export const listDeclarations = (css) => {
    const blank = (match) => match.replace(/[^\n]/g, ' ');
    const text = css
        .replace(/\/\*[\s\S]*?\*\//g, blank)
        .replace(/(^|\s)\/\/.*$/gm, blank)
        .replace(/(["'])(?:\\.|(?!\1).)*\1/g, blank);
    const declarations = [];
    let start = 0;
    for (const { 0: char, index } of text.matchAll(/[;{}]/g)) {
        const segment = text.slice(start, index);
        const colon = segment.indexOf(':');
        if (char !== '{' && colon > 0) {
            declarations.push({
                line: text.slice(0, start + segment.search(/\S/)).split('\n').length,
                value: segment.slice(colon + 1).trim().replace(/\s+/g, ' '),
            });
        }
        start = index + 1;
    }
    return declarations;
};

/**
 * The colours that break a rule, one line per declaration.
 *
 * @param {{ css: string, file: string }[]} stylesheets
 * @return {string[]}
 */
export const checkColors = (stylesheets) => {
    const errors = [];
    for (const { css, file } of stylesheets) {
        for (const { line, value } of listDeclarations(css)) {
            const form = FORMS.find(([pattern]) => pattern.test(value));
            if (form) {
                errors.push(`${file}:${line} write "${value}" with ${form[1]}`);
            }
        }
    }
    return errors;
};

/**
 * Check the stylesheets of a repository.
 *
 * @param {Object} options
 * @param {string} options.root
 * @param {string[]} options.stylesheets the pathspecs of the stylesheets
 */
export const checkRepository = ({ root, stylesheets }) =>
    checkColors(
        listFiles(root, stylesheets)
            .filter((file) => /\.s?css$/.test(file))
            .map((file) => ({ css: readFileSync(path.join(root, file), 'utf8'), file }))
    );
