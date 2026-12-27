import { describe, it, expect, vi, beforeEach, afterEach } from 'vitest';

vi.mock('@inertiajs/vue3', async () => {
    const { reactive } = await import('vue');
    const page = reactive({ url: '/', component: 'HomePage', props: {} });

    return { __page: page, usePage: () => page };
});

import { nextTick } from 'vue';
import { __page } from '@inertiajs/vue3';
import { mountWithPlugins } from '../tests/helpers';
import { useAccountDataNotice } from './useAccountDataNotice';

async function mountNotice(locale = 'fr') {
    let notice;
    await mountWithPlugins({
        setup() {
            notice = useAccountDataNotice();

            return () => null;
        },
    }, { locale });

    return notice;
}

beforeEach(() => {
    sessionStorage.clear();
    Object.assign(__page, {
        url: '/mon-compte/score',
        component: 'AccountPage',
        props: { auth: { blizzardAccess: 'expired', accountDataAt: '2026-12-16T20:00:00+00:00' } },
    });
});

afterEach(() => vi.restoreAllMocks());

describe('useAccountDataNotice', () => {
    it('shows on the account once the token has expired, with the date of the data', async () => {
        const notice = await mountNotice();

        expect(notice.visible.value).toBe(true);
        expect(notice.accountDataAt.value).toBe('2026-12-16T20:00:00+00:00');
    });

    it('shows on the sheet of a character, which reads the account too', async () => {
        Object.assign(__page, { url: '/character/hyjal/thrall', component: 'CharacterPage' });

        const notice = await mountNotice();

        expect(notice.visible.value).toBe(true);
        expect(notice.refreshUrl.value).toBe('/auth/blizzard/redirect?from=character&trigger=refresh&return=%2Fcharacter%2Fhyjal%2Fthrall');
    });

    it('has no date when the server knows none', async () => {
        __page.props.auth.accountDataAt = null;

        expect((await mountNotice()).accountDataAt.value).toBeNull();
    });

    it.each(['valid', null, undefined])('stays away when the access is %s', async (blizzardAccess) => {
        __page.props.auth.blizzardAccess = blizzardAccess;

        expect((await mountNotice()).visible.value).toBe(false);
    });

    it.each(['HomePage', 'FaqPage', 'AccountSignInPage', 'CharacterGatePage', 'DatabaseMountsPage'])('stays away from %s', async (component) => {
        __page.component = component;

        expect((await mountNotice()).visible.value).toBe(false);
    });

    it('refreshes from the current page and comes back to it, view changes included', async () => {
        const notice = await mountNotice();
        expect(notice.refreshUrl.value).toBe('/auth/blizzard/redirect?from=account&trigger=refresh&return=%2Fmon-compte%2Fscore');

        __page.url = '/mon-compte/semaine';
        await nextTick();

        expect(notice.refreshUrl.value).toContain('return=%2Fmon-compte%2Fsemaine');
    });

    it('comes back in the language it left', async () => {
        __page.url = '/en/my-account';

        expect((await mountNotice('en')).refreshUrl.value).toBe('/auth/blizzard/redirect?lang=en&from=account&trigger=refresh&return=%2Fen%2Fmy-account');
    });

    it('keeps the device remembered when it already is', async () => {
        __page.props.auth.rememberedDevice = true;

        expect((await mountNotice()).refreshUrl.value).toBe('/auth/blizzard/redirect?from=account&trigger=refresh&remember=1&return=%2Fmon-compte%2Fscore');
    });

    it('does not remember a device that was not', async () => {
        __page.props.auth.rememberedDevice = false;

        expect((await mountNotice()).refreshUrl.value).not.toContain('remember');
    });

    it('stays hidden for the browser session once dismissed', async () => {
        const notice = await mountNotice();

        notice.dismiss();

        expect(notice.visible.value).toBe(false);
        expect((await mountNotice()).visible.value).toBe(false);

        sessionStorage.clear();
        expect((await mountNotice()).visible.value).toBe(true);
    });

    it('still hides when the browser refuses its storage', async () => {
        vi.spyOn(globalThis, 'sessionStorage', 'get').mockImplementation(() => {
            throw new DOMException('denied', 'SecurityError');
        });
        const notice = await mountNotice();
        expect(notice.visible.value).toBe(true);

        notice.dismiss();

        expect(notice.visible.value).toBe(false);
    });
});
