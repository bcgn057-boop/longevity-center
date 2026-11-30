<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import { Check } from '@lucide/vue';
import { computed, ref, watch } from 'vue';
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

const filled = (value: unknown) =>
    value !== undefined && value !== null && value !== '' && value !== false;

// How much of each section is answered, for the stepper and its badges.
const progress = computed(() =>
    Object.entries(patientSections.value).map(([key, section]) => {
        const answer = data[key];
        let done = 0;
        let total = 1;

        if (section.shape === 'fields') {
            total = section.fields?.length ?? 0;
            done = (section.fields ?? []).filter((f) => filled(answer?.[f.key])).length;
        } else if (section.shape === 'checklist') {
            total = section.items?.length ?? 0;
            done = (section.items ?? []).filter((row) =>
                Object.values(answer?.[row.key] ?? {}).some(filled),
            ).length;
        } else {
            done = Array.isArray(answer) && answer.length > 0 ? 1 : 0;
        }

        return { key, title: section.title, done, total, complete: total > 0 && done === total };
    }),
);

const totals = computed(() => {
    const done = progress.value.reduce((sum, item) => sum + item.done, 0);
    const total = progress.value.reduce((sum, item) => sum + item.total, 0);

    return { done, total, percent: total ? Math.round((done / total) * 100) : 0 };
});

const currentStep = computed(() => progress.value.find((item) => !item.complete)?.key);
const stepProgress = (key: string) => progress.value.find((item) => item.key === key)!;

// Every section starts closed; a step or a header toggles it.
const openSteps = ref<string[]>([]);
const isOpen = (key: string) => openSteps.value.includes(key);

function toggle(key: string): void {
    openSteps.value = isOpen(key)
        ? openSteps.value.filter((item) => item !== key)
        : [...openSteps.value, key];
}

// Never hide a validation error inside a closed section.
watch(
    () => data.errors,
    (errs) => {
        const keys = Object.keys(errs).map((k) => k.split('.')[0]);
        openSteps.value = [...new Set([...openSteps.value, ...keys.filter((k) => k in patientSections.value)])];
    },
);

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
        <div class="space-y-3 rounded-lg border p-4">
            <ol class="flex items-start justify-between gap-1 overflow-x-auto">
                <li
                    v-for="(step, index) in progress"
                    :key="step.key"
                    class="flex min-w-16 flex-1 flex-col items-center gap-1 text-center"
                >
                    <button
                        type="button"
                        class="flex size-8 items-center justify-center rounded-full border text-sm font-medium focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                        :class="
                            step.complete
                                ? 'border-transparent bg-gradient-to-br from-[#f2b594] to-[#d98862] text-white shadow-sm'
                                : currentStep === step.key
                                  ? 'border-[#d98862] text-[#c2714a] dark:text-[#f2b594]'
                                  : 'text-muted-foreground'
                        "
                        :aria-label="`Toggle ${step.title}`"
                        :aria-expanded="isOpen(step.key)"
                        @click="toggle(step.key)"
                    >
                        <Check v-if="step.complete" class="size-4" />
                        <template v-else>{{ index + 1 }}</template>
                    </button>
                    <span class="text-xs" :class="currentStep === step.key ? 'font-medium text-[#c2714a] dark:text-[#f2b594]' : 'text-muted-foreground'">{{ step.title }}</span>
                </li>
            </ol>
            <div class="flex items-center gap-3 text-xs text-muted-foreground">
                <div class="h-1.5 flex-1 overflow-hidden rounded-full bg-muted">
                    <div class="h-full rounded-full bg-gradient-to-r from-[#f2b594] to-[#d98862] transition-all" :style="{ width: `${totals.percent}%` }" />
                </div>
                <span class="whitespace-nowrap">{{ totals.percent }}% complete · {{ totals.done }} of {{ totals.total }} filled</span>
            </div>
        </div>

        <IntakeSectionEditor
            v-for="(section, key) in patientSections"
            :key="key"
            v-model="data[key]"
            :section-key="String(key)"
            :section="section"
            :errors="errors()"
            :open="isOpen(String(key))"
            :done="stepProgress(String(key)).done"
            :total="stepProgress(String(key)).total"
            @toggle="toggle(String(key))"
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
