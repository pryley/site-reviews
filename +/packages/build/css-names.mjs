/**
 * The check of the class names in the stylesheets of the admin screens and the editors.
 *
 * - glsr-{component}, glsr-{component}__{part} and glsr-{component}--{kind}
 * - is-{state} and has-{thing} are written with their component
 * - & is followed by a pseudo-class, a pseudo-element or an attribute
 * - the rules of a component are in one partial
 */
import { execFileSync } from 'child_process';
import { existsSync, readFileSync } from 'fs';
import path from 'path';

const WORDS = '[a-z0-9]+(?:-[a-z0-9]+)*';
const OURS = new RegExp(`^glsr-${WORDS}(?:__${WORDS})?(?:--${WORDS})?$`);
const STATE = /^(?:has|is)-/;

const read = (root, file) => readFileSync(path.join(root, file), 'utf8');

/**
 * The files of a repository that match the pathspecs, the ones that aren't committed yet included.
 */
export const listFiles = (root, pathspecs) =>
    execFileSync('git', ['ls-files', '-co', '--exclude-standard', '-z', '--', ...pathspecs], { cwd: root, maxBuffer: 1 << 26 })
        .toString()
        .split('\0')
        .filter((file) => file && existsSync(path.join(root, file)));

/**
 * The selectors of a stylesheet with their depth and line.
 *
 * @return {{ depth: number, line: number, selector: string }[]}
 */
export const listSelectors = (css) => {
    const blank = (match) => match.replace(/[^\n]/g, ' ');
    const text = css
        .replace(/\/\*[\s\S]*?\*\//g, blank)
        .replace(/(^|\s)\/\/.*$/gm, blank)
        .replace(/(["'])(?:\\.|(?!\1).)*\1/g, blank);
    const blocks = []; // true for a rule, false for an at-rule
    const selectors = [];
    let start = 0;
    for (const { 0: char, index } of text.matchAll(/[;{}]/g)) {
        if (char === '{') {
            const prelude = text.slice(start, index);
            const selector = prelude.trim().replace(/\s+/g, ' ');
            const isRule = !selector.startsWith('@');
            if (isRule) {
                const offset = start + prelude.search(/\S/);
                selectors.push({
                    depth: blocks.filter(Boolean).length,
                    line: text.slice(0, offset).split('\n').length,
                    selector,
                });
            }
            blocks.push(isRule);
        } else if (char === '}') {
            blocks.pop();
        }
        start = index + 1;
    }
    return selectors;
};

/**
 * The components of a selector when its last part is one of ours, such as ['strings', 'search'].
 */
const listComponents = (selector) => {
    const parts = selector.replace(/:(?:has|is|not|where)\((?:[^()]|\([^()]*\))*\)/g, '').split(/[\s>+~]+/);
    const components = (part) => [...part.matchAll(/\.glsr-([a-z0-9]+(?:-[a-z0-9]+)*)/g)].map((match) => match[1]);
    return components(parts.at(-1)).length ? parts.flatMap(components) : [];
};

/**
 * The names that break a rule, one line per name and file.
 *
 * @param {Object} options
 * @param {(string|RegExp)[]} options.built   the classes of ours that are built at run time
 * @param {(string|RegExp)[]} options.foreign the classes of WordPress and other plugins
 * @param {Object<string, string>} options.partials the partial of a component that doesn't have its name
 * @param {string[]} options.sources          the text of the files that print the classes
 * @param {{ css: string, file: string }[]} options.stylesheets
 * @return {string[]}
 */
export const checkNames = ({ built = [], foreign = [], partials, sources, stylesheets }) => {
    const errors = new Set();
    const printed = new Set(sources.flatMap((source) => source.match(/[\w-]+/g) ?? []));
    const matches = (list, name) => list.some((item) => item === name || (item instanceof RegExp && item.test(name)));
    for (const { css, file } of stylesheets) {
        for (const { depth, line, selector } of listSelectors(css)) {
            const add = (message) => errors.add(`${file}:${line} ${message}`);
            const names = [...selector.matchAll(/\.(-?[a-z_][\w-]*)/gi)].map((match) => match[1]);
            if (/&[\w-]|&[^\s,]*\.[a-z_-]|\S\s*&/i.test(selector.replace(/&(?::{1,2}[\w-]+(?:\((?:[^()]|\([^()]*\))*\))?)+/g, '&').replace(/,\s*&/g, ','))) {
                add(`write the class of "${selector}" in full`);
            }
            for (const name of names) {
                if (STATE.test(name) || matches(foreign, name)) {
                    continue;
                }
                if (!OURS.test(name)) {
                    add(`"${name}" isn't a glsr-{component}__{part}--{kind} name`);
                } else if (!printed.has(name) && !matches(built, name)) {
                    add(`"${name}" isn't printed`);
                }
            }
            if (!depth && names.length && names.every((name) => STATE.test(name)) && !selector.includes('#')) {
                add(`write the component of "${selector}"`);
            }
            if (!partials || depth) {
                continue;
            }
            for (const part of selector.split(/,(?![^(]*\))/)) {
                const components = listComponents(part);
                const partial = path.basename(file, path.extname(file));
                if (components.length && !components.some((name) => partial === (partials[name] ?? name))) {
                    const name = components.at(-1);
                    add(`move "${part.trim()}" to ${partials[name] ?? name}${path.extname(file)}`);
                }
            }
        }
    }
    return [...errors];
};

/**
 * Check the stylesheets of a repository against the files that print their classes.
 *
 * @param {Object} options
 * @param {string[]} options.stylesheets the pathspecs of the stylesheets
 * @param {{ paths: string[], root: string }[]} options.sources
 */
export const checkRepository = ({ root, sources, stylesheets, ...options }) =>
    checkNames({
        ...options,
        sources: sources.flatMap(({ paths, root: from }) =>
            listFiles(from, paths)
                .filter((file) => /\.(?:jsx?|mjs|php|svg|tsx?)$/.test(file) && !/(?:^|\/)tests?\/|smoke/.test(file))
                .map((file) => read(from, file))
        ),
        stylesheets: listFiles(root, stylesheets)
            .filter((file) => /\.s?css$/.test(file))
            .map((file) => ({ css: read(root, file), file })),
    });
