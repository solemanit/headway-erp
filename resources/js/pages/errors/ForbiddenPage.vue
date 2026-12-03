<script setup lang="ts">
import { computed } from 'vue';
import { useRoute } from 'vue-router';
import ErrorScreen from '@/components/layout/ErrorScreen.vue';

const route = useRoute();
const attempted = computed(() =>
    typeof route.query.from === 'string' ? route.query.from : null,
);
</script>

<template>
    <ErrorScreen
        code="403"
        title="Access denied"
        description="You don't have permission to view this page. If you believe you should, ask an administrator to update your role."
    >
        <p
            v-if="attempted"
            class="mt-3 text-sm text-gray-400 dark:text-gray-500"
        >
            Requested page:
            <code
                class="rounded bg-gray-100 px-1.5 py-0.5 text-gray-600 dark:bg-white/5 dark:text-gray-300"
                >{{ attempted }}</code
            >
        </p>
    </ErrorScreen>
</template>
