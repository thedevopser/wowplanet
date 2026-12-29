import { describe, it, expect, vi, afterEach } from 'vitest';
import { defineComponent, h } from 'vue';
import { mountWithPlugins } from '../tests/helpers';
import { useLocaleFormat } from './useLocaleFormat.js';

const Formats = defineComponent({
    setup() {
        const { formatNumber, formatScore, formatDate, compareNames } = useLocaleFormat();

        return () => h('span', [
            formatNumber(12345),
            formatNumber(null),
            formatScore(72.46),
            formatDate('2026-11-22T10:00:00Z', { day: 'numeric', month: 'long', year: 'numeric' }),
            ['Éclair', 'Zèbre', 'Ange'].toSorted(compareNames).join(','),
        ].join('|'));
    },
});

const Calendar = defineComponent({
    setup() {
        const { formatDay, formatMonth } = useLocaleFormat();

        return () => h('span', [formatDay('2026-12-26'), formatMonth('2027-03')].join('|'));
    },
});

describe('useLocaleFormat', () => {
    afterEach(() => vi.unstubAllEnvs());

    it.each([['fr', '26/12/2026|mars 2027'], ['en', '12/26/2026|March 2027']])('writes calendar days and months in %s', async (locale, expected) => {
        const wrapper = await mountWithPlugins(Calendar, { locale });

        expect(wrapper.text()).toBe(expected);
    });

    it('keeps a calendar day and month whole west of Greenwich', async () => {
        vi.stubEnv('TZ', 'America/New_York');

        expect((await mountWithPlugins(Calendar, { locale: 'fr' })).text()).toBe('26/12/2026|mars 2027');
    });

    it('formats numbers, scores and dates the french way on a french page', async () => {
        const wrapper = await mountWithPlugins(Formats, { locale: 'fr' });

        expect(wrapper.text()).toBe('12 345|0|72,5|22 novembre 2026|Ange,Éclair,Zèbre');
    });

    it('formats numbers, scores and dates the english way on an english page', async () => {
        const wrapper = await mountWithPlugins(Formats, { locale: 'en' });

        expect(wrapper.text()).toBe('12,345|0|72.5|November 22, 2026|Ange,Éclair,Zèbre');
    });
});
