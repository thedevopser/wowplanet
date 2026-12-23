import { afterEach, describe, it, expect, vi } from 'vitest';
import { refreshWowheadLinks } from './useWowheadTooltips';

afterEach(() => {
    delete window.$WowheadPower;
});

describe('refreshWowheadLinks', () => {
    it('asks the Wowhead script to scan the page for new links', () => {
        window.$WowheadPower = { refreshLinks: vi.fn() };

        refreshWowheadLinks();

        expect(window.$WowheadPower.refreshLinks).toHaveBeenCalledOnce();
    });

    it('does nothing while the deferred script has not run yet', () => {
        expect(() => refreshWowheadLinks()).not.toThrow();
    });

    it('does nothing while the script is still setting itself up', () => {
        window.$WowheadPower = {};

        expect(() => refreshWowheadLinks()).not.toThrow();
    });
});
