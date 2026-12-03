<script setup lang="ts">
import { computed } from 'vue';
import { useRoute } from 'vue-router';
import StudentForm from '@/components/students/StudentForm.vue';

/**
 * /students/:id/edit — edit a student's profile (students.edit). The form is
 * keyed by id so moving to another student's edit page starts fresh.
 */
const route = useRoute();

const studentId = computed(() => {
    const id = Number(route.params.id);
    return Number.isInteger(id) && id > 0 ? id : null;
});
</script>

<template>
    <StudentForm :key="studentId ?? 'invalid'" :student-id="studentId" />
</template>
