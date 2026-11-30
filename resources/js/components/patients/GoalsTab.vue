<script setup lang="ts">
import GoalList from '@/components/patients/GoalList.vue';
import { checkin, store, update } from '@/routes/patients/goals';
import type { Goal } from '@/types';

const props = defineProps<{ patientId: number; goals: Goal[] }>();

const urls = {
    store: store(props.patientId).url,
    update: (goal: number) => update({ patient: props.patientId, goal }).url,
    checkin: (goal: number) => checkin({ patient: props.patientId, goal }).url,
};
</script>

<template>
    <GoalList
        :goals="goals"
        :urls="urls"
        intro="What the patient wants to achieve, in their words, for example &quot;lose weight, improve cognition&quot;. Each goal records when it was set, when it should be reached, and how far it has come. The patient can see their goals and progress from their own account, but only doctors and practitioners can change them."
    />
</template>
