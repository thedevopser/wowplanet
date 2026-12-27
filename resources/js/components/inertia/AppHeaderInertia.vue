<template>
    <header class="sticky top-0 z-header shrink-0 border-b border-default bg-surface">
        <div class="mx-auto flex h-16 max-w-7xl items-center gap-4 px-4 md:px-6">
            <Link :href="localizedUrl('/')" class="flex shrink-0 items-center gap-2 rounded-ui-md focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-accent">
                <img src="/images/logo.webp" alt="WowPlanet" width="44" height="44" class="size-11 rounded-ui-md object-cover">
                <span aria-hidden="true" class="hidden font-display text-xl font-semibold text-default sm:inline">WowPlanet</span>
            </Link>

            <nav :aria-label="$t('nav.main')" class="hidden lg:flex">
                <ul class="flex items-center gap-1">
                    <li v-for="entry in entries" :key="entry.href">
                        <Link
                            :href="entry.href"
                            :aria-current="entry.active ? 'page' : undefined"
                            :class="[NAV_LINK, entry.active ? NAV_LINK_ACTIVE : NAV_LINK_IDLE]"
                        >
                            {{ entry.label }}
                        </Link>
                    </li>
                </ul>
            </nav>

            <div class="ml-auto flex items-center gap-2">
                <LanguageSwitcher />
                <template v-if="store.isAuthenticated">
                    <DropdownMenu
                        :items="userMenuItems"
                        :label="$t('nav.account_menu')"
                        :choices="THEME_CHOICES"
                        :choice="themeChoice"
                        @update:choice="setThemeChoice"
                        @select="onUserMenuSelect"
                    >
                        <template #trigger>
                            <Button variant="ghost" size="md" class="max-w-48">
                                <Icon :icon="CircleUser" />
                                <span class="truncate max-sm:sr-only">{{ accountName }}</span>
                                <Icon :icon="ChevronDown" size="sm" />
                            </Button>
                        </template>
                    </DropdownMenu>
                </template>
                <template v-else>
                    <!-- The wrapper owns the display: Button sets its own inline-flex, which would beat hidden. -->
                    <div class="hidden sm:block">
                        <DropdownMenu
                            v-model:checked="rememberMe"
                            :items="loginMenuItems"
                            :label="$t('nav.login')"
                            :toggle="REMEMBER_TOGGLE"
                            @update:open="rememberMe = true"
                        >
                            <template #trigger>
                                <Button variant="primary">
                                    {{ $t('nav.login') }}
                                    <Icon :icon="ChevronDown" size="sm" />
                                </Button>
                            </template>
                        </DropdownMenu>
                    </div>
                    <div class="hidden lg:block">
                        <IconButton
                            :icon="effectiveTheme === DARK ? Sun : Moon"
                            :label="effectiveTheme === DARK ? $t('theme.switch_to_light') : $t('theme.switch_to_dark')"
                            @click="toggleTheme()"
                        />
                    </div>
                </template>

                <Drawer v-model:open="drawerOpen" :title="$t('nav.menu')">
                    <template #trigger>
                        <IconButton class="lg:hidden" :icon="Menu" :label="$t('nav.open_menu')" />
                    </template>
                    <nav :aria-label="$t('nav.main')">
                        <ul class="flex flex-col gap-1">
                            <li v-for="entry in entries" :key="entry.href">
                                <Link
                                    :href="entry.href"
                                    :aria-current="entry.active ? 'page' : undefined"
                                    :class="[DRAWER_LINK, entry.active ? DRAWER_LINK_ACTIVE : DRAWER_LINK_IDLE]"
                                >
                                    {{ entry.label }}
                                </Link>
                            </li>
                        </ul>
                    </nav>
                    <div v-if="!store.isAuthenticated" class="mt-6 flex flex-col gap-2 border-t border-default pt-6">
                        <RememberMeLogin />
                        <Button variant="ghost" @click="toggleTheme()">
                            <Icon :icon="effectiveTheme === DARK ? Sun : Moon" />
                            {{ effectiveTheme === DARK ? $t('theme.light_mode') : $t('theme.dark_mode') }}
                        </Button>
                    </div>
                </Drawer>
            </div>
        </div>
    </header>
</template>

<script>
import { ChevronDown, CircleUser, LogIn, LogOut, Menu, MessageCircle, Moon, Shield, Sun } from 'lucide-vue-next';

const DARK = 'dark';
const LOGOUT = 'logout';
const DISCORD_URL = 'https://discord.gg/wa49gGF8cr';
const ACCOUNT_PATH = '/mon-compte';


const NAV_LINK = 'relative inline-flex h-11 items-center rounded-ui-sm px-2 text-sm font-medium xl:px-3 transition-colors duration-fast '
    + 'focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-accent';
const NAV_LINK_ACTIVE = 'text-default after:absolute after:inset-x-2 after:-bottom-2.5 xl:after:inset-x-3 after:h-0.5 after:rounded-full after:bg-accent';
const NAV_LINK_IDLE = 'text-muted hover:text-default';
const DRAWER_LINK = 'flex h-11 items-center rounded-ui-sm border-l-2 px-3 text-base font-medium transition-colors duration-fast '
    + 'focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-accent';
const DRAWER_LINK_ACTIVE = 'border-accent bg-surface-raised text-default';
const DRAWER_LINK_IDLE = 'border-transparent text-muted hover:text-default';
</script>

<script setup>
import { computed, ref, watch } from 'vue';
import { Link, router, usePage } from '@inertiajs/vue3';
import { useCharacterStore } from '../../stores/character';
import { useTheme } from '../../composables/useTheme';
import LanguageSwitcher from './LanguageSwitcher.vue';
import RememberMeLogin from '../RememberMeLogin.vue';
import { useLocalizedUrl } from '../../composables/useLocalizedUrl';
import { useTranslate } from '../../composables/useTranslate';
import { DEFAULT_LOCALE, localizePath } from '../../i18n/localizePath';
import Button from '../ui/Button.vue';
import Drawer from '../ui/Drawer.vue';
import DropdownMenu from '../ui/DropdownMenu.vue';
import Icon from '../ui/Icon.vue';
import IconButton from '../ui/IconButton.vue';
import { loginOrigin, loginUrl } from '../../utils/auth';
import { useActiveLocale } from '../../composables/useActiveLocale';

const activeLocale = useActiveLocale();

const page = usePage();
const store = useCharacterStore();
const { effective: effectiveTheme, choice: themeChoice, toggle: toggleTheme, setChoice: setThemeChoice } = useTheme();

const t = useTranslate();
const { localizedUrl } = useLocalizedUrl();

// Compared in French, the reference language of the paths: the English pages match too.
const currentPath = computed(() => localizePath(page.url.split('?')[0], DEFAULT_LOCALE));

const THEME_CHOICES = computed(() => ({
    label: t('theme.label'),
    options: [
        { value: 'system', label: t('theme.system') },
        { value: 'dark', label: t('theme.dark') },
        { value: 'light', label: t('theme.light') },
    ],
}));
const drawerOpen = ref(false);

// Unchecking only counts for the departure at hand: the menu always opens with the box checked.
const rememberMe = ref(true);
const REMEMBER_TOGGLE = computed(() => ({ label: t('auth.remember.label'), hint: t('auth.remember.hint') }));
const loginMenuItems = computed(() => [{
    key: 'login',
    label: t('auth.login_menu.continue'),
    href: loginUrl(activeLocale.value, { ...loginOrigin(page.component, page.url), remember: rememberMe.value }),
    fullLoad: true,
    icon: LogIn,
}]);

const isAccountPage = computed(() => currentPath.value === ACCOUNT_PATH || currentPath.value.startsWith(`${ACCOUNT_PATH}/`)
    || (currentPath.value.startsWith('/character/') && page.props.isOwner === true));

const entries = computed(() => {
    const list = [
        { label: t('nav.database'), href: localizedUrl('/base-de-donnees'), active: currentPath.value.startsWith('/base-de-donnees') },
        { label: t('nav.pvp'), href: localizedUrl('/classements-pvp'), active: currentPath.value.startsWith('/classements-pvp') },
    ];

    if (store.isAuthenticated) {
        list.push({ label: t('nav.account'), href: localizedUrl(ACCOUNT_PATH), active: isAccountPage.value });
    }

    return list;
});

// The battletag reads "Name#1234": the number only matters to Battle.net.
const accountName = computed(() => store.battletag.split('#')[0] || t('nav.account'));

const userMenuItems = computed(() => [
    { key: 'discord', label: 'Discord', href: DISCORD_URL, external: true, icon: MessageCircle },
    ...(store.isAdmin ? [{ key: 'admin', label: t('nav.admin'), href: '/admin', icon: Shield }] : []),
    { key: LOGOUT, label: t('nav.logout'), icon: LogOut, tone: 'danger' },
]);

async function onUserMenuSelect(key) {
    if (key !== LOGOUT) {
        return;
    }

    await store.logout();
    router.visit(localizedUrl('/'));
}

watch(currentPath, () => {
    drawerOpen.value = false;
});
</script>
