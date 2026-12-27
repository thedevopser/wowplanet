import { describe, it, expect } from 'vitest';
import { mount } from '@vue/test-utils';
import Checkbox from './Checkbox.vue';
import { expectNoAxeViolations } from '../../tests/axe';

const mountCheckbox = (props = {}) => mount(Checkbox, { props: { label: 'Se souvenir de moi', ...props }, attachTo: document.body });
const input = (wrapper) => wrapper.get('input[type="checkbox"]');

describe('Checkbox', () => {
    it('is a native checkbox named by its label', () => {
        const wrapper = mountCheckbox();

        expect(wrapper.get('label').attributes('for')).toBe(input(wrapper).attributes('id'));
        expect(wrapper.get('label').text()).toBe('Se souvenir de moi');
        expect(input(wrapper).element.checked).toBe(false);
    });

    it('follows its model and reports a change', async () => {
        const wrapper = mountCheckbox({ modelValue: true });
        expect(input(wrapper).element.checked).toBe(true);

        await input(wrapper).setValue(false);

        expect(wrapper.emitted('update:modelValue')).toEqual([[false]]);
    });

    it('describes itself by its hint, kept out of its name', () => {
        const wrapper = mountCheckbox({ hint: 'Pendant 30 jours.' });

        expect(document.getElementById(input(wrapper).attributes('aria-describedby')).textContent.trim()).toBe('Pendant 30 jours.');
        expect(wrapper.get('label').text()).not.toContain('30 jours');
    });

    it('describes itself by nothing without a hint', () => {
        expect(input(mountCheckbox()).attributes('aria-describedby')).toBeUndefined();
    });

    it('gives its whole row a 44 px target', () => {
        expect(mountCheckbox().get('label').classes()).toContain('min-h-11');
    });

    it('can be disabled', () => {
        expect(input(mountCheckbox({ disabled: true })).attributes('disabled')).toBeDefined();
    });

    it('shows no accessibility violation that axe can detect', async () => {
        await expectNoAxeViolations(mountCheckbox({ hint: 'Pendant 30 jours.' }).element);
    });
});
