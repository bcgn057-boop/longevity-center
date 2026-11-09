<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import AssessmentSummary from '@/components/assessments/AssessmentSummary.vue';
import { index as patientsIndex, show as showPatient } from '@/routes/patients';
import type {
    AssessmentEntry,
    LatestMeasurement,
} from '@/types';

defineProps<{
    patient: {
        id: number;
        full_name: string;
        medical_record_number: string | null;
    };
    latest: LatestMeasurement[];
    history: AssessmentEntry[];
}>();

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Patients', href: patientsIndex() }],
    },
});
</script>

<template>
    <Head :title="`Measurements: ${patient.full_name}`" />

    <div class="flex h-full max-w-5xl flex-1 flex-col gap-6 p-4">
        <div>
            <h1 class="text-xl font-semibold">
                Measurement history
            </h1>
            <p class="text-sm">
                <Link
                    :href="showPatient(patient.id)"
                    class="font-medium underline-offset-4 hover:underline"
                >
                    {{ patient.full_name }}
                </Link>
                <span class="ml-2 font-mono text-xs text-muted-foreground">
                    {{ patient.medical_record_number }}
                </span>
            </p>
        </div>

        <AssessmentSummary :latest="latest" :history="history" />

        <p class="text-sm text-muted-foreground">
            To add measurements, use the Functional assessment and scoring
            section on the patient's Measurements tab.
        </p>
    </div>
</template>
