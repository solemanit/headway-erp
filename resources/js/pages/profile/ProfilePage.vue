<script setup lang="ts">
import { KeyRound, MonitorSmartphone, UserRound } from '@lucide/vue';
import { ref } from 'vue';
import PasswordForm from '@/components/profile/PasswordForm.vue';
import ProfileInfoForm from '@/components/profile/ProfileInfoForm.vue';
import SessionsPanel from '@/components/profile/SessionsPanel.vue';
import AppTabs from '@/components/ui/AppTabs.vue';
import PageHeader from '@/components/ui/PageHeader.vue';
import type { TabItem } from '@/components/ui/types';

const tabs: TabItem[] = [
    { value: 'profile', label: 'Profile', icon: UserRound },
    { value: 'password', label: 'Password', icon: KeyRound },
    { value: 'sessions', label: 'Sessions', icon: MonitorSmartphone },
];

const tab = ref('profile');
</script>

<template>
    <div>
        <PageHeader
            title="My profile"
            description="Manage your personal details, password and signed-in devices."
        />
        <AppTabs v-model="tab" :tabs="tabs" sync-query="tab">
            <template #profile>
                <ProfileInfoForm />
            </template>
            <template #password>
                <PasswordForm />
            </template>
            <template #sessions>
                <SessionsPanel />
            </template>
        </AppTabs>
    </div>
</template>
