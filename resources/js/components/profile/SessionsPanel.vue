<script setup lang="ts">
import {
    KeyRound,
    Laptop,
    LogOut,
    Monitor,
    RotateCcw,
    Smartphone,
    Tablet,
    Trash,
} from '@lucide/vue';
import { computed, onMounted } from 'vue';
import {
    listSessions,
    listTokens,
    logoutOtherSessions,
    revokeSession,
    revokeToken,
} from '@/api/auth';
import AppAlert from '@/components/ui/AppAlert.vue';
import AppBadge from '@/components/ui/AppBadge.vue';
import AppButton from '@/components/ui/AppButton.vue';
import AppCard from '@/components/ui/AppCard.vue';
import EmptyState from '@/components/ui/EmptyState.vue';
import SkeletonBlock from '@/components/ui/SkeletonBlock.vue';
import { useAsync } from '@/composables/useAsync';
import { useConfirm } from '@/composables/useConfirm';
import { useToast } from '@/composables/useToast';
import type { ApiToken, UserSession } from '@/types/auth';
import { formatDateTime, formatRelativeTime } from '@/utils/format';

const toast = useToast();
const { confirm, prompt } = useConfirm();

const sessions = useAsync(() => listSessions());
const tokens = useAsync(() => listTokens());

onMounted(() => {
    void sessions.execute();
    void tokens.execute();
});

const sessionList = computed<UserSession[]>(
    () => sessions.data.value?.data ?? [],
);
const listingSupported = computed(
    () => sessions.data.value?.meta?.supported !== false,
);
const otherSessions = computed(() =>
    sessionList.value.filter((session) => !session.is_current),
);
const tokenList = computed<ApiToken[]>(() => tokens.data.value?.data ?? []);

function deviceIcon(session: UserSession) {
    const device =
        `${session.device ?? ''} ${session.platform ?? ''}`.toLowerCase();
    if (device.includes('tablet') || device.includes('ipad')) {
        return Tablet;
    }
    if (
        device.includes('mobile') ||
        device.includes('phone') ||
        device.includes('android') ||
        device.includes('ios')
    ) {
        return Smartphone;
    }
    if (device.includes('mac') || device.includes('laptop')) {
        return Laptop;
    }
    return Monitor;
}

function sessionTitle(session: UserSession): string {
    const parts = [session.browser, session.platform].filter(
        (part): part is string => !!part,
    );
    return parts.length > 0
        ? parts.join(' on ')
        : (session.user_agent ?? 'Unknown device');
}

async function endSession(session: UserSession): Promise<void> {
    const confirmed = await confirm({
        title: 'Sign out this session?',
        message: `${sessionTitle(session)} (${session.ip_address ?? 'unknown IP'}) will be signed out immediately.`,
        confirmText: 'Sign out session',
        variant: 'danger',
        onConfirm: () => revokeSession(session.id),
    });
    if (confirmed) {
        toast.success('The session has been signed out.');
        await sessions.reload();
    }
}

async function endOtherSessions(): Promise<void> {
    const value = await prompt({
        title: 'Sign out other devices',
        message:
            'All of your other browser sessions and API tokens will be signed out. This device stays signed in.',
        inputLabel: 'Current password',
        inputType: 'password',
        required: true,
        errorField: 'current_password',
        confirmText: 'Sign out other devices',
        variant: 'warning',
        onConfirm: (password) => logoutOtherSessions(password),
    });
    if (value !== null) {
        toast.success('All other sessions have been signed out.');
        await Promise.all([sessions.reload(), tokens.reload()]);
    }
}

async function removeToken(token: ApiToken): Promise<void> {
    const confirmed = await confirm({
        title: 'Revoke API token?',
        message: `Applications using “${token.name}” will lose access immediately.`,
        confirmText: 'Revoke token',
        variant: 'danger',
        onConfirm: () => revokeToken(token.id),
    });
    if (confirmed) {
        toast.success('The API token has been revoked.');
        await tokens.reload();
    }
}
</script>

<template>
    <div class="space-y-6">
        <AppCard
            title="Browser sessions"
            description="Devices currently signed in to your account."
        >
            <template #actions>
                <AppButton
                    variant="outline"
                    size="sm"
                    :icon="LogOut"
                    :disabled="
                        sessions.loading.value ||
                        (otherSessions.length === 0 && tokenList.length === 0)
                    "
                    @click="endOtherSessions"
                >
                    Sign out other devices
                </AppButton>
            </template>

            <div
                v-if="sessions.loading.value && !sessions.data.value"
                class="space-y-4"
            >
                <div
                    v-for="index in 3"
                    :key="index"
                    class="flex items-center gap-4"
                >
                    <SkeletonBlock rounded="lg" class="size-10 shrink-0" />
                    <SkeletonBlock :lines="2" class="flex-1" />
                </div>
            </div>
            <EmptyState
                v-else-if="sessions.error.value"
                compact
                title="Unable to load sessions"
                :description="sessions.error.value.message"
            >
                <AppButton
                    variant="outline"
                    size="sm"
                    :icon="RotateCcw"
                    @click="sessions.reload()"
                    >Retry</AppButton
                >
            </EmptyState>
            <template v-else>
                <AppAlert v-if="!listingSupported" variant="info" class="mb-4">
                    Session listing is not available with the current session
                    driver. You can still sign out other devices.
                </AppAlert>
                <ul
                    v-if="sessionList.length > 0"
                    class="divide-y divide-gray-100 dark:divide-gray-800"
                >
                    <li
                        v-for="session in sessionList"
                        :key="session.id"
                        class="flex flex-col gap-3 py-4 first:pt-0 last:pb-0 sm:flex-row sm:items-center"
                    >
                        <span
                            class="flex size-10 shrink-0 items-center justify-center rounded-lg bg-gray-100 text-gray-600 dark:bg-gray-800 dark:text-gray-300"
                            aria-hidden="true"
                        >
                            <component
                                :is="deviceIcon(session)"
                                class="size-5"
                            />
                        </span>
                        <div class="min-w-0 flex-1">
                            <p
                                class="flex flex-wrap items-center gap-2 text-sm font-medium text-gray-800 dark:text-white/90"
                            >
                                {{ sessionTitle(session) }}
                                <AppBadge
                                    v-if="session.is_current"
                                    tone="success"
                                    dot
                                    >This device</AppBadge
                                >
                            </p>
                            <p
                                class="mt-0.5 text-theme-xs text-gray-500 dark:text-gray-400"
                            >
                                {{ session.ip_address ?? 'Unknown IP' }} ·
                                <time
                                    v-if="session.last_activity"
                                    :datetime="session.last_activity"
                                    :title="
                                        formatDateTime(session.last_activity)
                                    "
                                >
                                    {{
                                        session.is_current
                                            ? 'Active now'
                                            : `Last active ${formatRelativeTime(session.last_activity)}`
                                    }}
                                </time>
                            </p>
                        </div>
                        <AppButton
                            v-if="!session.is_current"
                            variant="ghost"
                            size="sm"
                            :icon="Trash"
                            class="self-start text-error-600 hover:bg-error-50 sm:self-center dark:text-error-400 dark:hover:bg-error-500/10"
                            @click="endSession(session)"
                        >
                            Sign out
                        </AppButton>
                    </li>
                </ul>
                <p
                    v-else-if="listingSupported"
                    class="text-sm text-gray-500 dark:text-gray-400"
                >
                    No active browser sessions were found.
                </p>
            </template>
        </AppCard>

        <AppCard
            title="API tokens"
            description="Tokens issued when external apps sign in with a device name."
        >
            <div
                v-if="tokens.loading.value && !tokens.data.value"
                class="space-y-3"
            >
                <SkeletonBlock
                    v-for="index in 2"
                    :key="index"
                    class="h-12"
                    rounded="lg"
                />
            </div>
            <EmptyState
                v-else-if="tokens.error.value"
                compact
                title="Unable to load API tokens"
                :description="tokens.error.value.message"
            >
                <AppButton
                    variant="outline"
                    size="sm"
                    :icon="RotateCcw"
                    @click="tokens.reload()"
                    >Retry</AppButton
                >
            </EmptyState>
            <EmptyState
                v-else-if="tokenList.length === 0"
                compact
                :icon="KeyRound"
                title="No API tokens"
                description="Tokens appear here when a mobile or external client signs in to your account."
            />
            <ul v-else class="divide-y divide-gray-100 dark:divide-gray-800">
                <li
                    v-for="token in tokenList"
                    :key="token.id"
                    class="flex flex-col gap-3 py-4 first:pt-0 last:pb-0 sm:flex-row sm:items-center"
                >
                    <span
                        class="flex size-10 shrink-0 items-center justify-center rounded-lg bg-brand-50 text-brand-500 dark:bg-brand-500/15 dark:text-brand-400"
                        aria-hidden="true"
                    >
                        <KeyRound class="size-5" />
                    </span>
                    <div class="min-w-0 flex-1">
                        <p
                            class="flex flex-wrap items-center gap-2 text-sm font-medium text-gray-800 dark:text-white/90"
                        >
                            {{ token.name }}
                            <AppBadge v-if="token.is_current" tone="success" dot
                                >Current</AppBadge
                            >
                        </p>
                        <p
                            class="mt-0.5 text-theme-xs text-gray-500 dark:text-gray-400"
                        >
                            Created {{ formatDateTime(token.created_at) }} ·
                            {{
                                token.last_used_at
                                    ? `Last used ${formatRelativeTime(token.last_used_at)}`
                                    : 'Never used'
                            }}
                            <template v-if="token.expires_at">
                                · Expires
                                {{ formatDateTime(token.expires_at) }}</template
                            >
                        </p>
                    </div>
                    <AppButton
                        variant="ghost"
                        size="sm"
                        :icon="Trash"
                        class="self-start text-error-600 hover:bg-error-50 sm:self-center dark:text-error-400 dark:hover:bg-error-500/10"
                        @click="removeToken(token)"
                    >
                        Revoke
                    </AppButton>
                </li>
            </ul>
        </AppCard>
    </div>
</template>
