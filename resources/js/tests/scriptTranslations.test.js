// @vitest-environment node
import { globSync, readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import { describe, it, expect } from 'vitest';

const ROOT = resolve(__dirname, '..');
const GLOBAL_TRANSLATION = /import\s*\{[^}]*\b(?:trans|wTrans|transChoice|wTransChoice)\b[^}]*\}\s*from\s*['"]laravel-vue-i18n['"]/;

const sources = globSync('**/*.{js,vue}', { cwd: ROOT }).filter((file) => !file.endsWith('.test.js'));

describe('texts built in a script', () => {
    it('come from the application, never from the global language of the translation library', () => {
        const offenders = sources.filter((file) => GLOBAL_TRANSLATION.test(readFileSync(resolve(ROOT, file), 'utf8')));

        expect(sources.length).toBeGreaterThan(0);
        expect(offenders, 'use useTranslate() or useTranslateChoice() instead').toEqual([]);
    });
});
