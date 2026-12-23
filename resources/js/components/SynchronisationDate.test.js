import { afterEach, describe, it, expect, vi } from 'vitest';
import SynchronisationDate from './SynchronisationDate.vue';
import { mountWithPlugins } from '../tests/helpers';

describe('SynchronisationDate', () => {
    afterEach(() => {
        vi.unstubAllEnvs();
    });

    it('tells the synchronisation date in French', async () => {
        const wrapper = await mountWithPlugins(SynchronisationDate, { props: { syncedAt: '2026-12-10T10:15:00+00:00' } });

        expect(wrapper.text()).toBe('Données synchronisées le 10 décembre 2026');
    });

    it('tells the synchronisation date in English', async () => {
        const wrapper = await mountWithPlugins(SynchronisationDate, { locale: 'en', props: { syncedAt: '2026-12-10T10:15:00+00:00' } });

        expect(wrapper.text()).toBe('Data synchronised on December 10, 2026');
    });

    it('keeps the calendar day of the sitemap, whatever the time zone of the reader', async () => {
        vi.stubEnv('TZ', 'Pacific/Kiritimati');

        const wrapper = await mountWithPlugins(SynchronisationDate, { props: { syncedAt: '2026-12-10T23:45:00+00:00' } });

        expect(wrapper.text()).toContain('10 décembre 2026');
    });

    it('marks the date up as a machine-readable time', async () => {
        const wrapper = await mountWithPlugins(SynchronisationDate, { props: { syncedAt: '2026-12-10T10:15:00+00:00' } });

        expect(wrapper.find('time').attributes('datetime')).toBe('2026-12-10T10:15:00+00:00');
    });

    it('stays silent without a successful import', async () => {
        const wrapper = await mountWithPlugins(SynchronisationDate, { props: { syncedAt: null } });

        expect(wrapper.find('time').exists()).toBe(false);
        expect(wrapper.text()).toBe('');
    });
});
