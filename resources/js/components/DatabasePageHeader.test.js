import { describe, it, expect } from 'vitest';
import { mount } from '@vue/test-utils';
import DatabasePageHeader from './DatabasePageHeader.vue';

describe('DatabasePageHeader', () => {
    it('renders the title as the page heading', () => {
        const wrapper = mount(DatabasePageHeader, { props: { title: 'Montures' } });

        expect(wrapper.find('h1').text()).toContain('Montures');
    });

    it('renders the subtitle and the count label', () => {
        const wrapper = mount(DatabasePageHeader, {
            props: { title: 'Montures', subtitle: 'Toutes les montures du jeu', count: 42, countLabel: 'montures' },
        });

        expect(wrapper.text()).toContain('Toutes les montures du jeu');
        expect(wrapper.text()).toContain('montures');
    });

    it('formats the count in French', () => {
        const wrapper = mount(DatabasePageHeader, { props: { title: 'Quêtes', count: 12345 } });

        expect(wrapper.text()).toContain((12345).toLocaleString('fr-FR'));
    });

    it('shows a zero count by default', () => {
        const wrapper = mount(DatabasePageHeader, { props: { title: 'Quêtes' } });

        expect(wrapper.text()).toContain('0');
    });

    it('edges the header with the colour of its section', () => {
        const wrapper = mount(DatabasePageHeader, { props: { title: 'Hauts-faits', dimension: 'achievements' } });

        expect(wrapper.find('[data-section-rule]').attributes('style')).toContain('border-left-color');
    });

    it('stays neutral without a section or with an unknown one', () => {
        const none = mount(DatabasePageHeader, { props: { title: 'Hauts-faits' } });
        const unknown = mount(DatabasePageHeader, { props: { title: 'Hauts-faits', dimension: 'fuchsia' } });

        expect(none.find('[data-section-rule]').attributes('style')).toBeUndefined();
        expect(unknown.find('[data-section-rule]').attributes('style')).toBeUndefined();
    });

    it('keeps the count in tabular figures', () => {
        const wrapper = mount(DatabasePageHeader, { props: { title: 'Quêtes', count: 12 } });

        expect(wrapper.find('[data-count]').classes()).toContain('tabular-nums');
    });
});

describe('DatabasePageHeader in english', () => {
    it('formats the count the english way', async () => {
        const { mountWithPlugins } = await import('../tests/helpers');
        const wrapper = await mountWithPlugins(DatabasePageHeader, { locale: 'en', props: { title: 'Mounts', count: 1673 } });

        expect(wrapper.get('[data-count]').text()).toBe('1,673');
    });
});

describe('DatabasePageHeader synchronisation date', () => {
    it('tells under the heading when the data was last synchronised', async () => {
        const { mountWithPlugins } = await import('../tests/helpers');
        const wrapper = await mountWithPlugins(DatabasePageHeader, { props: { title: 'Montures', syncedAt: '2026-12-10T10:15:00+00:00' } });

        expect(wrapper.get('[data-section-rule] time').text()).toBe('Données synchronisées le 10 décembre 2026');
    });

    it('says nothing about synchronisation without a successful import', async () => {
        const { mountWithPlugins } = await import('../tests/helpers');
        const wrapper = await mountWithPlugins(DatabasePageHeader, { props: { title: 'Montures', syncedAt: null } });

        expect(wrapper.find('time').exists()).toBe(false);
    });
});

describe('DatabasePageHeader introduction', () => {
    it('opens the listing with the introduction written by the server, above the synchronisation date', async () => {
        const { mountWithPlugins } = await import('../tests/helpers');
        const wrapper = await mountWithPlugins(DatabasePageHeader, {
            props: { title: 'Montures', introduction: '6 montures de Battle for Azeroth.', syncedAt: '2026-12-10T10:15:00+00:00' },
        });

        const introduction = wrapper.get('[data-section-rule] [data-introduction]');
        expect(introduction.text()).toBe('6 montures de Battle for Azeroth.');
        expect(introduction.element.compareDocumentPosition(wrapper.get('time').element) & Node.DOCUMENT_POSITION_FOLLOWING).toBeTruthy();
    });

    it('renders no empty paragraph without an introduction', () => {
        const wrapper = mount(DatabasePageHeader, { props: { title: 'Montures' } });

        expect(wrapper.find('[data-introduction]').exists()).toBe(false);
    });
});
