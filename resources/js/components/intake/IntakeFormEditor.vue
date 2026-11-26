<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import { computed } from 'vue';
import InputError from '@/components/InputError.vue';
import IntakeSectionEditor from '@/components/intake/IntakeSectionEditor.vue';
import { Button } from '@/components/ui/button';
import {
    complete as completeIntake,
    update as updateIntake,
} from '@/routes/intake-forms';
import {
    submit as submitMine,
    update as updateMine,
} from '@/routes/my-intake';
import type { IntakeForm, IntakeSection } from '@/types';

// The questionnaire's input form, used on the full page (the patient, or an
// earlier form) and inside the patient record's Intake tab (the clinic).
const props = defineProps<{
    // Who is filling it in: the patient, or a clinician at the clinic.
    mode: 'patient' | 'clinician';
    form: IntakeForm;
    schema: Record<string, IntakeSection>;
}>();

// The clinic records the functional assessment on the Assessments tab; the
// patient fills in what they can measure themselves here.
const patientSections = computed(() =>
    Object.fromEntries(
        Object.entries(props.schema).filter(
            ([key]) =>
                key !== 'clinical' &&
                !(props.mode === 'clinician' && key === 'functional'),
        ),
    ),
);

// Start from saved answers; rows sections are lists, the rest objects.
const data = useForm<Record<string, any>>(
    Object.fromEntries(
        Object.entries(patientSections.value).map(([key, section]) => {
            const saved = props.form.answers[key];

            return [
                key,
                section.shape === 'rows'
                    ? Array.isArray(saved)
                        ? saved.map((row) => ({ ...row }))
                        : []
                    : JSON.parse(JSON.stringify(saved ?? {})),
            ];
        }),
    ),
);

const errors = () => data.errors as Record<string, string | undefined>;

function save(): void {
    const url =
        props.mode === 'patient'
            ? updateMine(props.form.id).url
            : updateIntake(props.form.id).url;
    data.put(url, { preserveScroll: true });
}

function finish(): void {
    const url =
        props.mode === 'patient'
            ? submitMine(props.form.id).url
            : completeIntake(props.form.id).url;
    data.post(url);
}
</script>

<template>
    <form class="space-y-6" @submit.prevent="save">
        <IntakeSectionEditor
            v-for="(section, key) in patientSections"
            :key="key"
            v-model="data[key]"
            :section-key="String(key)"
            :section="section"
            :errors="errors()"
        />
        <InputError :message="errors().intake" />
        <div
            class="sticky bottom-0 flex flex-wrap gap-2 border-t bg-background py-3"
        >
            <Button type="submit" variant="outline" :disabled="data.processing">
                Save progress
            </Button>
            <Button type="button" :disabled="data.processing" @click="finish">
                {{
                    mode === 'patient'
                        ? 'Submit to my clinician'
                        : 'Mark as complete'
                }}
            </Button>
        </div>
    </form>
</template>
