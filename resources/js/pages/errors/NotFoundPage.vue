<script setup lang="ts">
import ErrorScreen from '@/components/layout/ErrorScreen.vue';
</script>

<template>
    <ErrorScreen
        code="404"
        title="Page not found"
        description="We can't find the page you're looking for. It may have been moved, or the link may be incorrect."
    />
</template>
