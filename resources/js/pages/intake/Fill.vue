<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { computed } from 'vue';
import AssessmentSection from '@/components/intake/AssessmentSection.vue';
import IntakeFormEditor from '@/components/intake/IntakeFormEditor.vue';
import IntakeSummary from '@/components/intake/IntakeSummary.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { index as myIntakeIndex } from '@/routes/my-intake';
import { show as showPatient } from '@/routes/patients';
import type { IntakeForm, IntakeSection } from '@/types';

const props = defineProps<{
    // Who is filling it in: the patient, or a clinician at the clinic.
    mode: 'patient' | 'clinician';
    patient: { id: number; full_name: string } | null;
    form: IntakeForm;
    schema: Record<string, IntakeSection>;
    editable: boolean;
}>();

const patientSections = computed(() =>
    Object.fromEntries(
        Object.entries(props.schema).filter(([key]) => key !== 'clinical'),
    ),
);
</script>

<template>
    <Head title="Intake & Assessment" />

    <div class="flex h-full max-w-5xl flex-1 flex-col gap-6 p-4">
        <div class="flex flex-wrap items-start justify-between gap-3">
            <div>
                <h1 class="text-xl font-semibold">Intake & Assessment</h1>
                <p v-if="patient" class="text-sm">
                    <Link
                        :href="
                            showPatient(
                                { patient: patient.id },
                                { query: { tab: 'intake' } },
                            )
                        "
                        class="font-medium underline-offset-4 hover:underline"
                    >
                        {{ patient.full_name }}
                    </Link>
                </p>
                <p class="text-sm text-muted-foreground">
                    <template v-if="editable && mode === 'patient'">
                        Answer what you can and save as you go. Leave anything
                        you're unsure about blank. Your answers go only to your
                        care team.
                    </template>
                    <template v-else-if="editable">
                        Filling in with the patient at the clinic.
                    </template>
                    <template v-else-if="form.submitted_at">
                        Submitted {{ form.submitted_at }}.
                    </template>
                </p>
            </div>
            <Badge variant="outline">{{ form.status_label }}</Badge>
        </div>

        <IntakeFormEditor
            v-if="editable"
            :mode="mode"
            :form="form"
            :schema="schema"
        />

        <div v-else class="space-y-6" :class="mode === 'patient' && 'rounded-2xl border border-[#f2d3c1] bg-[#fbeee6]/60 p-6 dark:border-[#5a3a28] dark:bg-[#3a2418]/30'">
            <AssessmentSection
                v-if="schema.clinical && Object.keys(form.clinical).length"
                :form="form"
                :functional="schema.functional"
                :scoring="schema.clinical"
                :editable="false"
            />
            <IntakeSummary :schema="patientSections" :answers="form.answers" />
            <Link
                v-if="mode === 'patient'"
                :href="myIntakeIndex()"
                class="text-sm underline underline-offset-4"
            >
                All your intake & assessment forms
            </Link>
        </div>
    </div>
</template>
