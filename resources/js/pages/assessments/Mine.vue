<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import MyMeasurementsForm from '@/components/assessments/MyMeasurementsForm.vue';
import AssessmentSummary from '@/components/assessments/AssessmentSummary.vue';
import { store } from '@/routes/my-measurements';
import type {
    AssessmentEntry,
    LatestMeasurement,
    MeasurementFormGroup,
} from '@/types';

defineProps<{
    linked: boolean;
    form: MeasurementFormGroup[];
    latest: LatestMeasurement[];
    history: AssessmentEntry[];
}>();
</script>

<template>
    <Head title="My measurements" />

    <div class="flex h-full max-w-5xl flex-1 flex-col gap-6 p-4">
        <div>
            <h1 class="text-xl font-semibold">My measurements</h1>
            <p class="text-sm text-muted-foreground">
                Add your own measurements, including grip strength, and see
                your full history below. Your clinician adds the scores at
                your assessments.
            </p>
        </div>

        <p
            v-if="!linked"
            class="rounded-lg border px-4 py-3 text-sm text-muted-foreground"
        >
            Your account isn't linked to a patient record yet. Please contact
            the clinic.
        </p>

        <template v-else>
            <MyMeasurementsForm :groups="form" :url="store().url" />
            <AssessmentSummary :latest="latest" :history="history" />
        </template>
    </div>
</template>
