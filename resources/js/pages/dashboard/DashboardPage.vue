<script setup lang="ts">
import { ArrowRight, CalendarDays, ShieldCheck } from '@lucide/vue';
import { computed } from 'vue';
import { RouterLink } from 'vue-router';
import AppAvatar from '@/components/ui/AppAvatar.vue';
import AppBadge from '@/components/ui/AppBadge.vue';
import AppCard from '@/components/ui/AppCard.vue';
import EmptyState from '@/components/ui/EmptyState.vue';
import { TONE_ICON } from '@/components/ui/variants';
import { quickActions } from '@/config/quickActions';
import { useNavigation } from '@/composables/useNavigation';
import { useAuthStore } from '@/stores/auth';
import { useSettingsStore } from '@/stores/settings';
import { cn } from '@/utils/cn';
import { APP_TIMEZONE, formatDate } from '@/utils/format';

const auth = useAuthStore();
const settings = useSettingsStore();
const { sections } = useNavigation();

const now = new Date();
const hour = Number(
    new Intl.DateTimeFormat('en-GB', {
        hour: 'numeric',
        hourCycle: 'h23',
        timeZone: APP_TIMEZONE,
    }).format(now),
);
const greeting =
    hour < 12 ? 'Good morning' : hour < 17 ? 'Good afternoon' : 'Good evening';
const weekday = new Intl.DateTimeFormat('en-GB', {
    weekday: 'long',
    timeZone: APP_TIMEZONE,
}).format(now);
const today = `${weekday}, ${formatDate(now)}`;

const firstName = computed(() => auth.user?.name.split(/\s+/)[0] ?? '');
const actions = computed(() =>
    quickActions.filter((action) => auth.can(action.permission)),
);

/** Modules the user can open, grouped as in the sidebar (Main excluded). */
const workspace = computed(() =>
    sections.value
        .filter((section) => section.label !== 'Main')
        .map((section) => ({
            label: section.label,
            links: section.items.flatMap((item) =>
                item.children?.length
                    ? item.children.map((child) => ({
                          label:
                              child.label === 'Categories' ||
                              child.label.startsWith('All ')
                                  ? `${item.label}: ${child.label}`
                                  : child.label,
                          to: child.to ?? '/',
                          icon: item.icon,
                      }))
                    : [
                          {
                              label: item.label,
                              to: item.to ?? '/',
                              icon: item.icon,
                          },
                      ],
            ),
        })),
);
</script>

<template>
    <div class="space-y-6">
        <section
            class="relative overflow-hidden rounded-2xl border border-gray-200 bg-white p-5 sm:p-6 dark:border-gray-800 dark:bg-white/[0.03]"
            aria-labelledby="dashboard-greeting"
        >
            <div
                class="pointer-events-none absolute -top-24 -right-16 size-64 rounded-full bg-brand-500/10 blur-3xl"
                aria-hidden="true"
            />
            <div
                class="relative flex flex-col gap-5 sm:flex-row sm:items-center sm:justify-between"
            >
                <div class="flex items-center gap-4">
                    <AppAvatar
                        :src="auth.user?.avatar_url"
                        :name="auth.user?.name"
                        size="lg"
                        decorative
                    />
                    <div class="min-w-0">
                        <h1
                            id="dashboard-greeting"
                            class="text-xl font-semibold text-gray-800 sm:text-2xl dark:text-white/90"
                        >
                            {{ greeting }}, {{ firstName }}
                        </h1>
                        <p
                            class="mt-1 text-sm text-gray-500 dark:text-gray-400"
                        >
                            Welcome to the
                            {{ settings.instituteName }} management system.
                        </p>
                        <div class="mt-3 flex flex-wrap items-center gap-2">
                            <AppBadge
                                v-for="role in auth.roles"
                                :key="role"
                                tone="brand"
                                :icon="ShieldCheck"
                                >{{ role }}</AppBadge
                            >
                        </div>
                    </div>
                </div>
                <div
                    class="flex items-center gap-3 rounded-xl border border-gray-200 bg-gray-50 px-4 py-3 dark:border-gray-800 dark:bg-white/[0.03]"
                >
                    <span
                        class="flex size-10 items-center justify-center rounded-lg bg-white text-brand-500 shadow-theme-xs dark:bg-gray-800 dark:text-brand-400"
                        aria-hidden="true"
                    >
                        <CalendarDays class="size-5" />
                    </span>
                    <div>
                        <p
                            class="text-theme-xs text-gray-500 dark:text-gray-400"
                        >
                            Today
                        </p>
                        <p
                            class="text-sm font-medium text-gray-800 dark:text-white/90"
                        >
                            <time :datetime="now.toISOString()">{{
                                today
                            }}</time>
                        </p>
                    </div>
                </div>
            </div>
        </section>

        <section aria-labelledby="quick-actions-heading">
            <h2
                id="quick-actions-heading"
                class="mb-4 text-lg font-semibold text-gray-800 dark:text-white/90"
            >
                Quick actions
            </h2>
            <div
                v-if="actions.length > 0"
                class="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-3 2xl:grid-cols-4"
            >
                <RouterLink
                    v-for="action in actions"
                    :key="action.title"
                    :to="action.to"
                    class="group flex items-start gap-4 rounded-2xl border border-gray-200 bg-white p-5 transition-all hover:-translate-y-0.5 hover:shadow-theme-md focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand-500 dark:border-gray-800 dark:bg-white/[0.03]"
                >
                    <span
                        :class="
                            cn(
                                'flex size-11 shrink-0 items-center justify-center rounded-xl',
                                TONE_ICON[action.tone],
                            )
                        "
                        aria-hidden="true"
                    >
                        <component :is="action.icon" class="size-5" />
                    </span>
                    <span class="min-w-0 flex-1">
                        <span
                            class="flex items-center justify-between gap-2 text-sm font-semibold text-gray-800 dark:text-white/90"
                        >
                            {{ action.title }}
                            <ArrowRight
                                class="size-4 shrink-0 text-gray-400 transition-transform group-hover:translate-x-0.5 group-hover:text-brand-500"
                                aria-hidden="true"
                            />
                        </span>
                        <span
                            class="mt-1 block text-sm text-gray-500 dark:text-gray-400"
                            >{{ action.description }}</span
                        >
                    </span>
                </RouterLink>
            </div>
            <AppCard v-else>
                <EmptyState
                    compact
                    title="No quick actions for your role"
                    description="Your account can view the dashboard only. Ask an administrator if you need access to more modules."
                />
            </AppCard>
        </section>

        <AppCard
            v-if="workspace.length > 0"
            title="Your workspace"
            description="Every module you have access to."
        >
            <div class="grid grid-cols-1 gap-6 sm:grid-cols-2 xl:grid-cols-4">
                <nav
                    v-for="group in workspace"
                    :key="group.label"
                    :aria-label="group.label"
                >
                    <h3
                        class="mb-2 text-theme-xs font-medium tracking-wider text-gray-400 uppercase"
                    >
                        {{ group.label }}
                    </h3>
                    <ul class="space-y-0.5">
                        <li
                            v-for="link in group.links"
                            :key="link.to + link.label"
                        >
                            <RouterLink
                                :to="link.to"
                                class="flex items-center gap-2.5 rounded-lg px-2 py-1.5 text-sm text-gray-700 transition-colors hover:bg-gray-100 hover:text-brand-500 dark:text-gray-300 dark:hover:bg-white/5 dark:hover:text-brand-400"
                            >
                                <component
                                    :is="link.icon"
                                    v-if="link.icon"
                                    class="size-4 shrink-0 text-gray-400"
                                    aria-hidden="true"
                                />
                                {{ link.label }}
                            </RouterLink>
                        </li>
                    </ul>
                </nav>
            </div>
        </AppCard>
    </div>
</template>
