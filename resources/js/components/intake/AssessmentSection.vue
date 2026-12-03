<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import {
    Activity,
    Check,
    Flame,
    FlaskConical,
    ShieldAlert,
    Zap,
    Leaf,
} from '@lucide/vue';
import { computed, ref } from 'vue';
import { ChevronDown } from '@lucide/vue';
import InputError from '@/components/InputError.vue';
import IntakeQuestion from '@/components/intake/IntakeQuestion.vue';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { clinical as saveClinical } from '@/routes/intake-forms';
import type { IntakeField, IntakeForm, IntakeSection } from '@/types';

// The functional assessment and the clinician's scoring. Clinicians edit
// both (the patient may already have entered some measurements); the patient
// sees the scoring read-only.
const props = defineProps<{
    form: IntakeForm;
    functional: IntakeSection;
    scoring: IntakeSection;
    editable: boolean;
}>();

const initial = () => ({
    functional: { ...props.form.answers.functional } as Record<string, any>,
    clinical: { ...props.form.clinical } as Record<string, any>,
});

const data = useForm(initial());

function submit(): void {
    data.put(saveClinical(props.form.id).url, { preserveScroll: true });
}

function clearForm(): void {
    data.functional = {};
    data.clinical = {};
}

function resetToSaved(): void {
    const saved = initial();
    data.functional = saved.functional;
    data.clinical = saved.clinical;
}

const num = (value: unknown) => Number(value) || 0;

const derived = computed(() => {
    const height = num(data.functional.height_cm);
    const weight = num(data.functional.weight_kg);
    const waist = num(data.functional.waist_cm);
    const systolic = num(data.functional.systolic_bp);
    const diastolic = num(data.functional.diastolic_bp);
    const bmi = height && weight ? weight / (height / 100) ** 2 : null;
    const ratio = height && waist ? waist / height : null;

    return {
        bmi: bmi?.toFixed(1) ?? null,
        bmiStatus:
            bmi === null
                ? null
                : bmi < 18.5
                  ? { text: 'Underweight', tone: 'warn' }
                  : bmi < 25
                    ? { text: 'Normal range', tone: 'good' }
                    : bmi < 30
                      ? { text: 'Overweight', tone: 'warn' }
                      : { text: 'Obese range', tone: 'bad' },
        waistToHeight: ratio?.toFixed(2) ?? null,
        ratioStatus:
            ratio === null
                ? null
                : ratio < 0.5
                  ? { text: 'Low risk', tone: 'good' }
                  : ratio < 0.6
                    ? { text: 'Increased risk', tone: 'warn' }
                    : { text: 'High risk', tone: 'bad' },
        bloodPressure:
            systolic && diastolic ? `${systolic}/${diastolic}` : null,
        bpStatus:
            systolic && diastolic
                ? systolic < 120 && diastolic < 80
                    ? { text: 'Normal', tone: 'good' }
                    : systolic < 130 && diastolic < 80
                      ? { text: 'Elevated', tone: 'warn' }
                      : systolic < 140 && diastolic < 90
                        ? { text: 'High, stage 1', tone: 'warn' }
                        : { text: 'High, stage 2', tone: 'bad' }
                : null,
    };
});

const tones: Record<string, string> = {
    good: 'bg-accent-lime-soft text-accent-lime-ink',
    warn: 'bg-accent-yellow-soft text-accent-yellow-ink',
    bad: 'bg-accent-pink-soft text-accent-pink-ink',
};

// Symptom choices run from green (none) to red (severe).
const severity: Record<string, { on: string; dot: string }> = {
    none: { on: 'bg-emerald-500 text-white', dot: 'bg-emerald-500' },
    mild: { on: 'bg-yellow-400 text-yellow-950', dot: 'bg-yellow-400' },
    moderate: { on: 'bg-orange-500 text-white', dot: 'bg-orange-500' },
    severe: { on: 'bg-red-600 text-white', dot: 'bg-red-600' },
};

const yesNo = (value: boolean) => (value ? 'Yes' : 'No');

// One step per card, following the clinic's scoring template.
const steps = computed(() => [
    {
        id: 'functional',
        chip: 'bg-stone-100 text-stone-600 dark:bg-stone-800 dark:text-stone-300',
        bar: 'border-t-blue-500',
        short: 'Functional Assessment',
        title: 'Functional assessment',
        icon: Activity,
        source: 'functional' as const,
        keys: props.functional.fields!.map((item) => item.key),
        derived: [],
    },
    {
        id: 'metabolic',
        chip: 'bg-stone-100 text-stone-600 dark:bg-stone-800 dark:text-stone-300',
        bar: 'border-t-violet-500',
        short: 'Metabolic Score',
        title: 'Metabolic score',
        icon: FlaskConical,
        source: 'clinical' as const,
        keys: ['hba1c', 'fasting_insulin', 'fasting_glucose', 'metabolic_score'],
        derived: [
            { label: 'Blood pressure (from the assessment)', value: derived.value.bloodPressure ? `${derived.value.bloodPressure} mmHg` : null },
            { label: 'Waist-to-height ratio (calculated)', value: derived.value.waistToHeight },
        ],
    },
    {
        id: 'inflammatory',
        chip: 'bg-stone-100 text-stone-600 dark:bg-stone-800 dark:text-stone-300',
        bar: 'border-t-rose-500',
        short: 'Inflammatory Score',
        title: 'Inflammatory score',
        icon: Flame,
        source: 'clinical' as const,
        keys: ['brain_fog', 'hscrp', 'homocysteine', 'uric_acid', 'inflammatory_score'],
        derived: [],
    },
    {
        id: 'recovery',
        chip: 'bg-stone-100 text-stone-600 dark:bg-stone-800 dark:text-stone-300',
        bar: 'border-t-emerald-500',
        short: 'Recovery Score',
        title: 'Recovery score',
        icon: Zap,
        source: 'clinical' as const,
        keys: ['tiredness', 'lactate_pyruvate_ratio', 'dhea_cortisol_ratio', 'recovery_score'],
        derived: [],
    },
    {
        id: 'liver-gut',
        chip: 'bg-stone-100 text-stone-600 dark:bg-stone-800 dark:text-stone-300',
        bar: 'border-t-teal-500',
        short: 'Liver–Gut Axis',
        title: 'Liver–gut axis',
        icon: Leaf,
        source: 'clinical' as const,
        keys: ['constipation', 'ggt', 'liver_gut_score'],
        derived: [],
    },
    {
        id: 'risk',
        chip: 'bg-stone-100 text-stone-600 dark:bg-stone-800 dark:text-stone-300',
        bar: 'border-t-amber-500',
        short: 'Risk Score & Notes',
        title: 'Risk score and notes',
        icon: ShieldAlert,
        source: 'clinical' as const,
        keys: ['lp_a_apob', 'risk_score', 'score_notes'],
        derived: [
            { label: 'Family history, one or more (from the questionnaire)', value: yesNo(props.form.derived.family_history) },
            { label: 'Personal history, one or more (from the questionnaire)', value: yesNo(props.form.derived.personal_history) },
        ],
    },
]);

function fieldsOf(step: { source: 'functional' | 'clinical'; keys: string[] }): IntakeField[] {
    const all = step.source === 'functional' ? props.functional.fields! : props.scoring.fields!;

    return all.filter((item) => step.keys.includes(item.key));
}

const filled = (value: unknown) => value !== undefined && value !== null && value !== '';
const valueOf = (step: { source: 'functional' | 'clinical' }, key: string) => data[step.source][key];

const progress = computed(() =>
    steps.value.map((step) => {
        const fields = fieldsOf(step);
        const done = fields.filter((item) => filled(valueOf(step, item.key))).length;

        return { id: step.id, done, total: fields.length, complete: done === fields.length };
    }),
);

const totals = computed(() => {
    const done = progress.value.reduce((sum, item) => sum + item.done, 0);
    const total = progress.value.reduce((sum, item) => sum + item.total, 0);

    return { done, total, percent: Math.round((done / total) * 100) };
});

const currentStep = computed(() => progress.value.find((item) => !item.complete)?.id);
const stepProgress = (id: string) => progress.value.find((item) => item.id === id)!;

// Every section starts closed; clicking a step or its header toggles it.
const openSteps = ref<string[]>([]);
const isOpen = (id: string) => openSteps.value.includes(id);

function toggle(id: string): void {
    openSteps.value = isOpen(id)
        ? openSteps.value.filter((item) => item !== id)
        : [...openSteps.value, id];
}

// "Height (cm)" becomes a label and a unit shown inside the input.
function parts(item: IntakeField): { label: string; unit: string | null } {
    const match = item.label.match(/^(.*?)\s*\(([^()]+)\)$/);

    return match ? { label: match[1], unit: match[2] } : { label: item.label, unit: null };
}

const isScore = (item: IntakeField) => /_score$/.test(item.key);

function pick(step: { source: 'functional' | 'clinical' }, item: IntakeField, value: string): void {
    data[step.source][item.key] = data[step.source][item.key] === value ? undefined : value;
}

// Read-only display for the patient.
const readOnlyBlocks = computed(() =>
    steps.value.filter((step) => step.source === 'clinical'),
);

function show(item: IntakeField): string {
    const value = props.form.clinical[item.key];

    return item.type === 'select'
        ? (item.options?.find((option) => option.value === value)?.label ?? String(value))
        : String(value);
}

const SCORE_KEYS: Record<string, string> = {
    metabolic_score: 'Metabolic score',
    inflammatory_score: 'Inflammatory score',
    recovery_score: 'Recovery score',
    liver_gut_score: 'Liver–gut axis score',
    risk_score: 'Risk score',
};

const scoreCards = computed(() =>
    Object.entries(SCORE_KEYS)
        .filter(([key]) => props.form.clinical[key] !== undefined && props.form.clinical[key] !== '' && Number.isFinite(Number(props.form.clinical[key])))
        .map(([key, label]) => ({ key, label, value: Number(props.form.clinical[key]) })),
);

// Everything the clinician recorded other than the five scores shown as cards.
const otherFields = (block: { source: 'functional' | 'clinical'; keys: string[] }) =>
    fieldsOf(block).filter((item) => props.form.clinical[item.key] !== undefined && !(item.key in SCORE_KEYS && scoreCards.value.some((card) => card.key === item.key)));

const errors = () => data.errors as Record<string, string | undefined>;
</script>

<template>
    <form
        v-if="editable"
        class="space-y-5"
        @submit.prevent="submit"
    >
        <div class="flex flex-wrap items-start justify-between gap-2">
            <div>
                <h2 class="text-lg font-semibold">
                    Functional assessment and scoring
                </h2>
                <p class="text-sm text-muted-foreground">
                    BMI, waist-to-height ratio and blood pressure update as you
                    type. Everything saved here is also added to the
                    measurement history below.
                </p>
            </div>
        </div>

        <div class="grid gap-5 lg:grid-cols-[13rem_1fr]">
            <aside class="space-y-3 lg:sticky lg:top-4 lg:self-start">
                <div class="space-y-4 rounded-lg border p-4 text-sm">
                    <div>
                        <div class="text-xs text-muted-foreground">BMI</div>
                        <div class="text-xl font-semibold tabular-nums">
                            {{ derived.bmi ?? '—' }}
                            <span v-if="derived.bmi" class="text-xs font-normal text-muted-foreground">kg/m²</span>
                        </div>
                        <span v-if="derived.bmiStatus" class="rounded-full px-2 py-0.5 text-xs" :class="tones[derived.bmiStatus.tone]">{{ derived.bmiStatus.text }}</span>
                    </div>
                    <div>
                        <div class="text-xs text-muted-foreground">Waist-to-height ratio</div>
                        <div class="text-xl font-semibold tabular-nums">{{ derived.waistToHeight ?? '—' }}</div>
                        <span v-if="derived.ratioStatus" class="rounded-full px-2 py-0.5 text-xs" :class="tones[derived.ratioStatus.tone]">{{ derived.ratioStatus.text }}</span>
                    </div>
                    <div>
                        <div class="text-xs text-muted-foreground">Blood pressure</div>
                        <div class="text-xl font-semibold tabular-nums">
                            {{ derived.bloodPressure ?? '—' }}
                            <span v-if="derived.bloodPressure" class="text-xs font-normal text-muted-foreground">mmHg</span>
                        </div>
                        <span v-if="derived.bpStatus" class="rounded-full px-2 py-0.5 text-xs" :class="tones[derived.bpStatus.tone]">{{ derived.bpStatus.text }}</span>
                    </div>
                </div>
            </aside>

            <div class="space-y-5">
                <div class="space-y-3 rounded-lg border p-4">
                    <ol class="flex items-start justify-between gap-1 overflow-x-auto">
                        <li
                            v-for="(step, index) in steps"
                            :key="step.id"
                            class="flex min-w-16 flex-1 flex-col items-center gap-1 text-center"
                        >
                            <button
                                type="button"
                                class="flex size-8 items-center justify-center rounded-full border text-sm font-medium focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                                :class="
                                    stepProgress(step.id).complete
                                        ? 'border-transparent bg-gradient-to-br from-[#f2b594] to-[#d98862] text-white shadow-sm'
                                        : currentStep === step.id
                                          ? 'border-[#d98862] text-[#c2714a] dark:text-[#f2b594]'
                                          : 'text-muted-foreground'
                                "
                                :aria-label="`Toggle ${step.short}`"
                                :aria-expanded="isOpen(step.id)"
                                @click="toggle(step.id)"
                            >
                                <Check v-if="stepProgress(step.id).complete" class="size-4" />
                                <template v-else>{{ index + 1 }}</template>
                            </button>
                            <span class="text-xs" :class="currentStep === step.id ? 'font-medium text-[#c2714a] dark:text-[#f2b594]' : 'text-muted-foreground'">{{ step.short }}</span>
                        </li>
                    </ol>
                    <div class="flex items-center gap-3 text-xs text-muted-foreground">
                        <div class="h-1.5 flex-1 overflow-hidden rounded-full bg-muted">
                            <div class="h-full rounded-full bg-gradient-to-r from-[#f2b594] to-[#d98862] transition-all" :style="{ width: `${totals.percent}%` }" />
                        </div>
                        <span class="whitespace-nowrap">{{ totals.percent }}% complete · {{ totals.done }} of {{ totals.total }} fields filled</span>
                    </div>
                </div>

                <section
                    v-for="step in steps"
                    :id="`assess-${step.id}`"
                    :key="step.id"
                    class="scroll-mt-4 space-y-3 rounded-lg border p-4"
                >
                    <button
                        type="button"
                        class="flex w-full items-center justify-between gap-2 text-left focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                        :aria-expanded="isOpen(step.id)"
                        @click="toggle(step.id)"
                    >
                        <h3 class="flex items-center gap-2 text-sm font-semibold tracking-wide uppercase">
                            <span class="flex size-7 items-center justify-center rounded-md" :class="step.chip">
                                <component :is="step.icon" class="size-4" />
                            </span>
                            {{ step.title }}
                        </h3>
                        <span
                            class="ml-auto rounded-full px-2 py-0.5 text-xs"
                            :class="stepProgress(step.id).done > 0 ? 'bg-[#fbeee6] font-medium text-[#8a4a2b] dark:bg-[#d98862]/15 dark:text-[#f2b594]' : 'bg-muted text-muted-foreground'"
                        >
                            {{ stepProgress(step.id).done }}/{{ stepProgress(step.id).total }} filled
                        </span>
                        <ChevronDown class="size-4 shrink-0 text-muted-foreground transition-transform" :class="{ 'rotate-180': isOpen(step.id) }" />
                    </button>

                    <div v-show="isOpen(step.id)" class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                        <div v-for="item in step.derived" :key="item.label" class="grid gap-1.5 text-sm">
                            <span class="text-muted-foreground">{{ item.label }}</span>
                            <span class="rounded-md border bg-muted/50 px-3 py-2 tabular-nums">{{ item.value ?? '—' }}</span>
                        </div>

                        <div
                            v-for="item in fieldsOf(step)"
                            :key="item.key"
                            class="grid content-start gap-1.5"
                            :class="{
                                'sm:col-span-2 lg:col-span-3': item.type === 'textarea',
                                'sm:col-span-2': item.type === 'select',
                            }"
                        >
                            <Label :for="`${step.source}-${item.key}`" :class="isScore(item) ? 'font-semibold text-teal-800 dark:text-teal-300' : ''">{{ parts(item).label }}</Label>

                            <div v-if="item.type === 'select'" class="flex overflow-hidden rounded-md border text-sm" role="group" :aria-label="parts(item).label">
                                <button
                                    v-for="option in item.options"
                                    :key="option.value"
                                    type="button"
                                    class="flex min-w-0 flex-1 items-center justify-center gap-1.5 border-r px-1.5 py-1.5 text-xs sm:text-sm last:border-r-0 focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                                    :class="valueOf(step, item.key) === option.value ? (severity[option.value]?.on ?? 'bg-primary text-primary-foreground') : 'hover:bg-muted'"
                                    :aria-pressed="valueOf(step, item.key) === option.value"
                                    @click="pick(step, item, option.value)"
                                >
                                    <span
                                        v-if="valueOf(step, item.key) !== option.value"
                                        class="size-2 rounded-full"
                                        :class="severity[option.value]?.dot"
                                    />
                                    {{ option.label }}
                                </button>
                            </div>

                            <div v-else class="relative">
                                <IntakeQuestion
                                    v-model="data[step.source][item.key]"
                                    :field="item"
                                    :id="`${step.source}-${item.key}`"
                                    :class="[parts(item).unit ? 'pr-16' : '', isScore(item) ? 'border-teal-400 bg-teal-50 font-semibold text-teal-900 ring-1 ring-teal-200 dark:border-teal-700 dark:bg-teal-950/40 dark:text-teal-100 dark:ring-teal-900' : '']"
                                />
                                <span
                                    v-if="parts(item).unit"
                                    class="pointer-events-none absolute inset-y-0 right-3 flex items-center text-xs text-muted-foreground"
                                >
                                    {{ parts(item).unit }}
                                </span>
                            </div>

                            <InputError :message="errors()[`${step.source}.${item.key}`]" />
                        </div>
                    </div>
                </section>
            </div>
        </div>

        <div class="sticky bottom-0 flex flex-wrap items-center justify-end gap-2 border-t bg-background py-3">
            <Button type="button" variant="ghost" @click="clearForm">Clear form</Button>
            <Button type="button" variant="outline" @click="resetToSaved">Discard changes</Button>
            <Button type="submit" :disabled="data.processing">Save assessment</Button>
        </div>
    </form>

    <section v-else class="space-y-4 rounded-xl border bg-card p-5 shadow-xs">
        <div class="flex items-start gap-3">
            <span class="flex size-9 shrink-0 items-center justify-center rounded-lg bg-[#fbeee6] text-[#d98862] dark:bg-[#d98862]/15">
                <Activity class="size-[18px]" aria-hidden="true" />
            </span>
            <div>
                <h3 class="leading-tight font-semibold">Functional assessment and scoring</h3>
                <p class="mt-0.5 text-xs text-muted-foreground">Your clinician's scores, out of 100</p>
            </div>
        </div>

        <p v-if="Object.keys(form.clinical).length === 0" class="text-sm text-muted-foreground">
            Your clinician has not added your scores yet.
        </p>

        <div v-if="scoreCards.length" class="grid gap-3 sm:grid-cols-2 lg:grid-cols-5">
            <div v-for="card in scoreCards" :key="card.key" class="rounded-lg border bg-muted/30 p-3">
                <div class="text-xs text-muted-foreground">{{ card.label }}</div>
                <div class="mt-1 text-2xl leading-none font-semibold tabular-nums">
                    {{ card.value }} <span class="text-xs font-normal text-muted-foreground">/ 100</span>
                </div>
                <div class="mt-2 h-1.5 overflow-hidden rounded-full bg-muted">
                    <div class="h-full rounded-full bg-gradient-to-r from-[#f2b594] to-[#d98862]" :style="{ width: `${Math.min(100, Math.max(0, card.value))}%` }" />
                </div>
            </div>
        </div>

        <template v-for="block in readOnlyBlocks" :key="block.title">
            <dl v-if="otherFields(block).length" class="grid gap-2.5 sm:grid-cols-2 lg:grid-cols-3">
                <div v-for="item in otherFields(block)" :key="item.key" class="rounded-lg border bg-muted/30 px-3 py-2.5" :class="item.type === 'textarea' && 'sm:col-span-2 lg:col-span-3'">
                    <dt class="text-xs text-muted-foreground">{{ item.label }}</dt>
                    <dd class="mt-0.5 text-sm font-semibold whitespace-pre-line">{{ show(item) }}</dd>
                </div>
            </dl>
        </template>
    </section>
</template>
