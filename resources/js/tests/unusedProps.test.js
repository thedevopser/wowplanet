// @vitest-environment node
import { globSync, readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import { compileScript, parse } from 'vue/compiler-sfc';
import { describe, it, expect } from 'vitest';

const ROOT = resolve(__dirname, '..');
const ATTRIBUTE_NAMES = /[:@#]?[\w.:-]+=(?=")/g;
const QUOTED_TEXTS = /'[^'\n]*'|"[^"\n]*"/g;
const COMMENTS = /\/\*[\s\S]*?\*\/|\/\/.*$/gm;
const MODELS = /defineModel(?:<[^>]*>)?\(\s*(?:'(\w+)')?/g;
const WHOLE_PROPS = /\$props\b|\.\.\.props\b|toRefs\(props\)/;

function withoutDeclaration({ scriptSetupAst, scriptSetup }) {
    const isDeclaration = (node) => node?.type === 'CallExpression' && node.callee.name === 'defineProps';
    const calls = scriptSetupAst.flatMap((statement) => [statement.expression, ...(statement.declarations ?? []).map(({ init }) => init)]);
    const { start, end } = calls.find(isDeclaration);

    return scriptSetup.content.slice(0, start) + scriptSetup.content.slice(end);
}

function unusedProps(source) {
    const { descriptor } = parse(source);

    if (!descriptor.scriptSetup?.content.includes('defineProps(')) {
        return [];
    }

    const script = compileScript(descriptor, { id: 'props' });
    // The compiler lists a model among the props, but it is read through the ref defineModel() returns.
    const models = [...descriptor.scriptSetup.content.matchAll(MODELS)].map(([, name]) => name ?? 'modelValue');
    const props = Object.keys(script.bindings).filter((name) => script.bindings[name] === 'props' && !models.includes(name));
    const reads = [
        (descriptor.template?.content ?? '').replace(ATTRIBUTE_NAMES, ''),
        withoutDeclaration({ scriptSetupAst: script.scriptSetupAst, scriptSetup: descriptor.scriptSetup }).replace(QUOTED_TEXTS, '').replace(COMMENTS, ''),
    ].join('\n');

    return WHOLE_PROPS.test(reads) ? [] : props.filter((name) => !new RegExp(`(?<![\\w$-])${name}(?![\\w-])`).test(reads));
}

const component = (template, script) => `<template>${template}</template>\n<script setup>\n${script}\n</script>`;

describe('the props of a component', () => {
    it.each([
        ['neither read nor bound', '<p>{{ total }}</p>', "const props = defineProps({ total: Number, expansions: Array });\nconst dataOnly = ['expansions'];", ['expansions']],
        ['only named as the attribute of a child', '<Child :expansion="name" />', 'defineProps({ expansion: String, name: String });', ['expansion']],
        ['read by the template', '<p v-if="total">{{ name }}</p>', 'defineProps({ total: Number, name: String });', []],
        ['read by the script', '<p />', 'const props = defineProps({ total: Number });\nconst double = props.total * 2;', []],
        ['the value of a model', '<input v-model="value">', "defineProps({});\nconst value = defineModel({ type: String });", []],
        ['passed on as a whole', '<Child v-bind="$props" />', 'defineProps({ total: Number });', []],
    ])('are found when %s', (_, template, script, unused) => {
        expect(unusedProps(component(template, script))).toEqual(unused);
    });

    it('are all read by the component that declares them', () => {
        const files = globSync('**/*.vue', { cwd: ROOT });
        const offenders = files.flatMap((file) => unusedProps(readFileSync(resolve(ROOT, file), 'utf8')).map((name) => `${file}: ${name}`));

        expect(files.length).toBeGreaterThan(0);
        expect(offenders, 'stop sending and declaring the props that nothing reads').toEqual([]);
    });
});
