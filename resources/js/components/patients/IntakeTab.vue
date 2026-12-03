<script setup lang="ts">
import { Link, useForm } from '@inertiajs/vue3';
import { onMounted } from 'vue';
import { Send } from '@lucide/vue';
import InputError from '@/components/InputError.vue';
import IntakeFormEditor from '@/components/intake/IntakeFormEditor.vue';
import IntakeSummary from '@/components/intake/IntakeSummary.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { edit as editIntake } from '@/routes/intake-forms';
import {
    send as sendIntake,
    start as startIntake,
} from '@/routes/patients/intake';
import type {
    AssessmentEntry,
    IntakeForm,
    IntakeSection,
    LatestMeasurement,
    Patient,
} from '@/types';

export type IntakeTabData = {
    latest: LatestMeasurement[];
    history: AssessmentEntry[];
    intake: {
        current: IntakeForm | null;
        previous: {
            id: number;
            status_label: string;
            submitted_at: string | null;
        }[];
        schema: Record<string, IntakeSection>;
        hasPortalAccount: boolean;
        primary_physician: string | null;
    };
};

const props = defineProps<{
    patient: Patient;
    data: IntakeTabData;
    canManageIntake: boolean;
}>();

const patientId = props.patient.id;
const sendForm = useForm({});
const startForm = useForm({});

// The questionnaire is always there to fill in: the first time a clinician
// opens the tab for a patient with none, an empty one is started.
onMounted(() => {
    if (props.canManageIntake && !props.data.intake.current) {
        startForm.post(startIntake(patientId).url, { preserveScroll: true });
    }
});

const patientSections = Object.fromEntries(
    Object.entries(props.data.intake.schema).filter(
        ([key]) => key !== 'clinical' && key !== 'functional',
    ),
);
</script>

<template>
    <div class="space-y-8">
        <dl
            class="grid gap-x-6 gap-y-2 rounded-lg border p-4 text-sm sm:grid-cols-2 lg:grid-cols-4"
        >
            <div>
                <dt class="text-muted-foreground">Name</dt>
                <dd class="font-medium">{{ patient.full_name }}</dd>
            </div>
            <div>
                <dt class="text-muted-foreground">Age / sex</dt>
                <dd>{{ patient.age }} / {{ patient.sex_label }}</dd>
            </div>
            <div>
                <dt class="text-muted-foreground">Primary treating physician</dt>
                <dd>
                    {{
                        data.intake.primary_physician ??
                        data.intake.current?.answers.demographics
                            ?.primary_physician ??
                        '—'
                    }}
                </dd>
            </div>
            <div>
                <dt class="text-muted-foreground">Emergency contact</dt>
                <dd>
                    <template v-if="patient.emergency_contacts[0]">
                        {{ patient.emergency_contacts[0].name }} ·
                        {{ patient.emergency_contacts[0].phone }}
                    </template>
                    <template v-else>
                        {{
                            data.intake.current?.answers.demographics
                                ?.emergency_name ?? '—'
                        }}
                    </template>
                </dd>
            </div>
        </dl>

        <section class="space-y-4">
            <div class="flex flex-wrap items-start justify-between gap-3">
                <div>
                    <h2 class="text-base font-medium">Intake form</h2>
                    <p class="text-sm text-muted-foreground">
                        Medical history and lifestyle, filled in by the patient
                        (through a secure link or in their portal) or with you
                        at the clinic. Assessments are on their own tab.
                    </p>
                </div>
                <div v-if="canManageIntake" class="flex flex-wrap gap-2">
                    <Button
                        :disabled="
                            sendForm.processing || !data.intake.hasPortalAccount
                        "
                        :title="
                            data.intake.hasPortalAccount
                                ? undefined
                                : 'Link a portal account first'
                        "
                        @click="
                            sendForm.post(sendIntake(patientId).url, {
                                preserveScroll: true,
                            })
                        "
                    >
                        <Send class="size-4" />
                        {{
                            data.intake.current?.status === 'sent_to_patient'
                                ? 'Resend form to patient'
                                : 'Send form to patient'
                        }}
                    </Button>
                </div>
            </div>
            <InputError
                :message="(sendForm.errors as Record<string, string>).intake"
            />
            <p
                v-if="canManageIntake && !data.intake.hasPortalAccount"
                class="text-xs text-muted-foreground"
            >
                To send the form, link the patient's portal account on the
                Overview tab. You can still fill it in at the clinic.
            </p>

            <p
                v-if="!data.intake.current"
                class="text-sm text-muted-foreground"
            >
                {{ canManageIntake ? 'Starting the form…' : 'No questionnaire yet.' }}
            </p>
            <template v-else>
                <div class="flex flex-wrap items-center gap-2 text-sm">
                    <Badge variant="outline">{{
                        data.intake.current.status_label
                    }}</Badge>
                    <span
                        v-if="data.intake.current.sent_at"
                        class="text-muted-foreground"
                    >
                        Sent {{ data.intake.current.sent_at }}
                        <template v-if="data.intake.current.doctor">
                            by {{ data.intake.current.doctor }}</template
                        ><template v-if="data.intake.current.link_expires">
                            · link works until
                            {{ data.intake.current.link_expires }}</template
                        >
                    </span>
                    <span
                        v-if="data.intake.current.submitted_at"
                        class="text-muted-foreground"
                    >
                        · submitted {{ data.intake.current.submitted_at }}
                    </span>
                </div>

                <IntakeFormEditor
                    v-if="
                        canManageIntake &&
                        data.intake.current.status !== 'completed'
                    "
                    :key="data.intake.current.id"
                    mode="clinician"
                    :form="data.intake.current"
                    :schema="data.intake.schema"
                />
                <IntakeSummary
                    v-else-if="data.intake.current.status === 'completed'"
                    :schema="patientSections"
                    :answers="data.intake.current.answers"
                />
            </template>

            <details v-if="data.intake.previous.length" class="text-sm">
                <summary class="cursor-pointer text-muted-foreground">
                    Earlier questionnaires ({{ data.intake.previous.length }})
                </summary>
                <ul class="mt-2 space-y-1 pl-4">
                    <li v-for="form in data.intake.previous" :key="form.id">
                        <Link
                            :href="editIntake(form.id)"
                            class="underline-offset-4 hover:underline"
                        >
                            {{ form.submitted_at ?? 'Not submitted' }}
                        </Link>
                        · {{ form.status_label }}
                    </li>
                </ul>
            </details>
        </section>
    </div>
</template>
