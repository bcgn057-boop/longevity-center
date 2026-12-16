<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import WeeklyCheckin from '@/components/prescriptions/WeeklyCheckin.vue';
import { Button } from '@/components/ui/button';
import { index as prescriptionsIndex } from '@/routes/patients/prescriptions';
import type { PatientPrescription } from '@/types';

defineProps<{
    linked: boolean;
    prescriptions: PatientPrescription[];
    // Kept for the daily record; the page works in weeks.
    days: string[];
    today: string;
    // A clinician's copy of the patient's page: nothing can be saved.
    readOnly: boolean;
    patient: { id: number; full_name: string } | null;
}>();
</script>

<template>
    <Head
        :title="
            readOnly && patient
                ? `Protocols: ${patient.full_name}`
                : 'My protocols'
        "
    />

    <div class="flex h-full max-w-5xl flex-1 flex-col gap-6 p-4">
        <div
            v-if="readOnly && patient"
            class="flex flex-wrap items-start justify-between gap-3"
        >
            <div>
                <h1 class="text-xl font-semibold">
                    Protocols: {{ patient.full_name }}
                </h1>
                <p class="text-sm text-muted-foreground">
                    What the patient sees in their portal, with their weekly
                    check-ins. Read-only.
                </p>
            </div>
            <Button variant="outline" as-child>
                <Link :href="prescriptionsIndex(patient.id)">
                    Manage protocols
                </Link>
            </Button>
        </div>
        <div v-else>
            <h1 class="text-xl font-semibold">My protocols</h1>
            <p class="text-sm text-muted-foreground">
                Your protocol runs in weeks. On the last day of each week, check
                in once for the whole week, rating how well you followed each
                part. You have a further 7 days to check in if you miss the day.
            </p>
        </div>

        <p
            v-if="!linked"
            class="rounded-lg border px-4 py-3 text-sm text-muted-foreground"
        >
            Your account isn't linked to a patient record yet. Please contact
            the clinic.
        </p>

        <p
            v-else-if="prescriptions.length === 0"
            class="rounded-lg border px-4 py-3 text-sm text-muted-foreground"
        >
            {{
                readOnly
                    ? 'No protocols are in effect today.'
                    : 'You have no protocols in effect today.'
            }}
        </p>

        <template v-else>
            <WeeklyCheckin
                v-for="prescription in prescriptions"
                :key="prescription.id"
                :prescription="prescription"
                :read-only="readOnly"
                open-by-type
            />

            <p v-if="!readOnly" class="text-xs text-muted-foreground">
                Your check-ins are shared with your care team. If something
                feels wrong, contact the clinic rather than waiting for them to
                read a check-in.
            </p>
        </template>

    </div>
</template>
