import { afterEach, beforeEach, describe, it, expect, vi } from 'vitest';
import { defineComponent, nextTick } from 'vue';
import { mount } from '@vue/test-utils';
import { useSampleAnswers } from './useSampleAnswers';

const REPORT = { id: 7, createdAt: '2026-12-29T18:40:00' };

const mountAnswers = (report = REPORT) => {
    let answers;
    const wrapper = mount(defineComponent({
        props: { report: { type: Object, default: null } },
        setup(props) {
            answers = useSampleAnswers(() => props.report);

            return () => null;
        },
    }), { props: { report } });

    return { wrapper, ...answers };
};

const storedKeys = () => Array.from({ length: localStorage.length }, (_, index) => localStorage.key(index));

beforeEach(() => localStorage.clear());
afterEach(() => vi.unstubAllGlobals());

describe('useSampleAnswers', () => {
    it('finds the answers of the same report again', () => {
        const first = mountAnswers();
        first.answer('quest:1', 'right');
        first.answer('quest:2', 'wrong');

        expect(first.answers.value).toEqual({ 'quest:1': 'right', 'quest:2': 'wrong' });
        expect(mountAnswers().answers.value).toEqual({ 'quest:1': 'right', 'quest:2': 'wrong' });
        expect(mountAnswers().isKept.value).toBe(true);
    });

    it('changes an answer, and removes the one given twice', () => {
        const { answer, answers } = mountAnswers();

        answer('quest:1', 'right');
        answer('quest:1', 'wrong');
        expect(answers.value).toEqual({ 'quest:1': 'wrong' });

        answer('quest:1', 'wrong');
        expect(answers.value).toEqual({});
        expect(mountAnswers().answers.value).toEqual({});
    });

    it('starts afresh on another report, and forgets the previous one', async () => {
        localStorage.setItem('wowplanet-theme', 'dark');
        const { wrapper, answer, answers } = mountAnswers();
        answer('quest:1', 'right');

        await wrapper.setProps({ report: { id: 8, createdAt: '2026-12-30T09:00:00' } });
        await nextTick();

        expect(answers.value).toEqual({});
        expect(storedKeys()).toEqual(['wowplanet-theme']);
    });

    it('keeps the answers of a newer report when the browser goes back to an older one', async () => {
        const newer = { id: 10, createdAt: '2026-12-30T09:00:00' };
        const { wrapper, answer, answers } = mountAnswers(newer);
        answer('quest:1', 'right');

        await wrapper.setProps({ report: REPORT });
        expect(answers.value).toEqual({});

        await wrapper.setProps({ report: newer });
        expect(answers.value).toEqual({ 'quest:1': 'right' });
    });

    it('does not take the report of another database for its own', () => {
        mountAnswers().answer('quest:1', 'right');

        expect(mountAnswers({ ...REPORT, createdAt: '2026-01-01T00:00:00' }).answers.value).toEqual({});
    });

    it('keeps the answers given meanwhile in another tab', () => {
        const here = mountAnswers();
        const there = mountAnswers();

        here.answer('quest:1', 'right');
        there.answer('quest:2', 'wrong');

        expect(mountAnswers().answers.value).toEqual({ 'quest:1': 'right', 'quest:2': 'wrong' });
    });

    it('keeps the answers for the time of the page when the browser refuses to store them', () => {
        vi.stubGlobal('localStorage', {
            length: 0,
            getItem: () => null,
            setItem: () => {
                throw new DOMException('full', 'QuotaExceededError');
            },
        });
        const { answer, answers, isKept } = mountAnswers();

        expect(isKept.value).toBe(false);
        answer('quest:1', 'right');
        answer('quest:2', 'wrong');
        expect(answers.value).toEqual({ 'quest:1': 'right', 'quest:2': 'wrong' });
    });

    it('works without any storage at all', () => {
        const storage = Object.getOwnPropertyDescriptor(globalThis, 'localStorage');
        Object.defineProperty(globalThis, 'localStorage', {
            configurable: true,
            get: () => {
                throw new DOMException('denied', 'SecurityError');
            },
        });

        try {
            const { answer, answers, isKept } = mountAnswers();
            answer('quest:1', 'right');

            expect(isKept.value).toBe(false);
            expect(answers.value).toEqual({ 'quest:1': 'right' });
        } finally {
            Object.defineProperty(globalThis, 'localStorage', storage);
        }
    });

    it.each(['{', 'null', '[]', '"text"', '{"quest:1":"maybe","quest:2":3}'])('ignores stored answers it cannot read: %s', (stored) => {
        mountAnswers().answer('quest:1', 'right');
        localStorage.setItem(storedKeys()[0], stored);

        expect(mountAnswers().answers.value).toEqual({});
    });

    it('has nothing to keep without a report', () => {
        const { answers, isKept } = mountAnswers(null);

        expect(answers.value).toEqual({});
        expect(isKept.value).toBe(true);
        expect(storedKeys()).toEqual([]);
    });
});
