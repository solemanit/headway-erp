<script setup lang="ts">
import {
    Bell,
    ChevronDown,
    KeyRound,
    LogOut,
    Settings,
    UserRound,
} from '@lucide/vue';
import {
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuPortal,
    DropdownMenuRoot,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from 'reka-ui';
import { computed, ref } from 'vue';
import { useRouter } from 'vue-router';
import AppAvatar from '@/components/ui/AppAvatar.vue';
import {
    MENU_ITEM,
    MENU_ITEM_DANGER,
    POPOVER_PANEL,
} from '@/components/ui/variants';
import { useAuthStore } from '@/stores/auth';
import { cn } from '@/utils/cn';

const auth = useAuthStore();
const router = useRouter();
const open = ref(false);
const signingOut = ref(false);

const firstName = computed(() => auth.user?.name.split(/\s+/)[0] ?? '');
const roleLabel = computed(() => auth.roles.join(', '));

async function signOut(): Promise<void> {
    if (signingOut.value) {
        return;
    }
    signingOut.value = true;
    try {
        await auth.logout();
        await router.replace({ name: 'login' });
    } finally {
        signingOut.value = false;
    }
}
</script>

<template>
    <DropdownMenuRoot v-if="auth.user" v-model:open="open" :modal="false">
        <DropdownMenuTrigger
            class="flex items-center gap-3 rounded-full text-gray-700 dark:text-gray-400"
            :aria-label="`Account menu for ${auth.user.name}`"
        >
            <AppAvatar
                :src="auth.user.avatar_url"
                :name="auth.user.name"
                size="md"
                decorative
                class="size-11"
            />
            <span
                class="hidden max-w-32 truncate text-sm font-medium sm:block"
                >{{ firstName }}</span
            >
            <ChevronDown
                :class="
                    cn(
                        'hidden size-5 text-gray-500 transition-transform duration-200 sm:block dark:text-gray-400',
                        open && 'rotate-180',
                    )
                "
                aria-hidden="true"
            />
        </DropdownMenuTrigger>
        <DropdownMenuPortal>
            <DropdownMenuContent
                align="end"
                :side-offset="12"
                :collision-padding="12"
                :class="cn(POPOVER_PANEL, 'w-[260px] p-3')"
            >
                <div class="px-3 py-2">
                    <span
                        class="block truncate text-sm font-medium text-gray-800 dark:text-white/90"
                        >{{ auth.user.name }}</span
                    >
                    <span
                        class="mt-0.5 block truncate text-theme-xs text-gray-500 dark:text-gray-400"
                        >{{ auth.user.email }}</span
                    >
                    <span
                        v-if="roleLabel"
                        class="mt-2 inline-block rounded-full bg-brand-50 px-2 py-0.5 text-theme-xs font-medium text-brand-600 dark:bg-brand-500/15 dark:text-brand-400"
                    >
                        {{ roleLabel }}
                    </span>
                </div>
                <DropdownMenuSeparator
                    class="my-2 h-px bg-gray-200 dark:bg-gray-800"
                />
                <DropdownMenuItem
                    :class="MENU_ITEM"
                    @select="router.push({ name: 'profile' })"
                >
                    <UserRound aria-hidden="true" />
                    My profile
                </DropdownMenuItem>
                <DropdownMenuItem
                    :class="MENU_ITEM"
                    @select="
                        router.push({
                            name: 'profile',
                            query: { tab: 'password' },
                        })
                    "
                >
                    <KeyRound aria-hidden="true" />
                    Password &amp; security
                </DropdownMenuItem>
                <DropdownMenuItem
                    v-if="auth.can('notifications.view')"
                    :class="MENU_ITEM"
                    @select="router.push({ name: 'notifications' })"
                >
                    <Bell aria-hidden="true" />
                    Notifications
                </DropdownMenuItem>
                <DropdownMenuItem
                    v-if="auth.can('settings.view')"
                    :class="MENU_ITEM"
                    @select="router.push('/settings')"
                >
                    <Settings aria-hidden="true" />
                    System settings
                </DropdownMenuItem>
                <DropdownMenuSeparator
                    class="my-2 h-px bg-gray-200 dark:bg-gray-800"
                />
                <DropdownMenuItem
                    :class="cn(MENU_ITEM, MENU_ITEM_DANGER)"
                    :disabled="signingOut"
                    @select="signOut"
                >
                    <LogOut aria-hidden="true" />
                    {{ signingOut ? 'Signing out…' : 'Sign out' }}
                </DropdownMenuItem>
            </DropdownMenuContent>
        </DropdownMenuPortal>
    </DropdownMenuRoot>
</template>
