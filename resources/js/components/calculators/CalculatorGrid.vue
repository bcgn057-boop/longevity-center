<script setup lang="ts">
import { Activity, Droplets, Gauge, Magnet, Microscope, Percent, Ruler, TrendingUp } from '@lucide/vue';
import { computed, reactive, ref, watch } from 'vue';
import type { Component } from 'vue';
import { calculators, format } from '@/lib/calculators';
import type { Calculator, Sex, Values } from '@/lib/calculators';

// A value taken from the patient's latest lab report, to start the field with.
export type Prefill = Record<string, { value: string; unit: string; date: string }>;

const props = defineProps<{ prefill?: Prefill }>();

const icons: Record<string, Component> = {
    homa: Activity,
    ldl: Droplets,
    freet: TrendingUp,
    fai: Percent,
    iron: Magnet,
    nlr: Microscope,
    whr: Ruler,
    cortisol: Gauge,
};

const sex = ref<Sex>('women');

// A number input's v-model turns into a number once typed in, so allow both.
type Entry = { value: string | number; unit: number; from: string | null };

const entries = reactive<Record<string, Entry>>({});
const choices = reactive<Record<string, string>>({});

for (const calculator of calculators) {
    choices[calculator.key] = calculator.choice?.options[0] ?? '';

    for (const field of calculator.fields) {
        entries[`${calculator.key}.${field.key}`] = { value: '', unit: 0, from: null };
    }
}

// Start fields from the patient's latest labs, but never over what was typed.
watch(
    () => props.prefill,
    (prefill) => {
        if (!prefill) {
            return;
        }

        for (const calculator of calculators) {
            for (const field of calculator.fields) {
                const entry = entries[`${calculator.key}.${field.key}`];
                const found = field.code ? prefill[field.code] : undefined;
                const unit = found ? field.units.findIndex((item) => item.label === found.unit) : -1;

                if (found && unit >= 0 && String(entry.value ?? '') === '') {
                    entry.value = found.value;
                    entry.unit = unit;
                    entry.from = found.date;
                }
            }
        }
    },
    { immediate: true },
);

function values(calculator: Calculator): Values {
    return Object.fromEntries(
        calculator.fields.map((field) => {
            const entry = entries[`${calculator.key}.${field.key}`];
            const text = String(entry.value ?? '').trim();
            const number = text === '' ? null : Number(text);

            return [field.key, number === null || !Number.isFinite(number) ? null : number * field.units[entry.unit].factor];
        }),
    );
}

const results = computed(() =>
    Object.fromEntries(calculators.map((calculator) => [calculator.key, calculator.compute(values(calculator), choices[calculator.key], sex.value)])),
);
</script>

<template>
    <div class="space-y-4">
        <div class="flex flex-wrap items-end justify-between gap-3">
            <div>
                <h2 class="text-xl font-semibold tracking-tight">Clinical calculators</h2>
                <p class="text-sm text-muted-foreground">Type in values to calculate. Results are not saved and do not replace clinical judgement.</p>
            </div>
            <label class="flex flex-col gap-1 text-xs text-muted-foreground">
                Reference ranges for
                <select v-model="sex" class="h-9 rounded-md border border-input bg-transparent px-3 text-sm text-foreground shadow-xs">
                    <option value="women">Women</option>
                    <option value="men">Men</option>
                </select>
            </label>
        </div>

        <div class="grid gap-4 md:grid-cols-2 xl:grid-cols-4">
            <article v-for="calculator in calculators" :key="calculator.key" class="flex h-full flex-col gap-3 rounded-xl border bg-card p-4 shadow-xs">
                <div>
                    <h3 class="flex items-center gap-2 text-sm font-semibold">
                        <span class="flex size-7 items-center justify-center rounded-full bg-[#fbeee6] text-[#d98862] dark:bg-[#d98862]/15">
                            <component :is="icons[calculator.key]" class="size-3.5" aria-hidden="true" />
                        </span>
                        {{ calculator.title }}
                    </h3>
                    <p class="mt-1.5 text-xs text-muted-foreground xl:min-h-12">{{ calculator.blurb }}</p>
                </div>

                <div class="grid flex-1 grid-cols-2 content-start gap-x-2 gap-y-2">
                    <div v-for="field in calculator.fields" :key="field.key" class="min-w-0">
                        <label :for="`${calculator.key}-${field.key}`" class="mb-1 block text-xs leading-tight">{{ field.label }}</label>
                        <div class="flex">
                            <input
                                :id="`${calculator.key}-${field.key}`"
                                v-model="entries[`${calculator.key}.${field.key}`].value"
                                type="number"
                                inputmode="decimal"
                                step="any"
                                min="0"
                                class="h-8 w-full min-w-0 rounded-l-md border border-input bg-transparent px-2 text-right text-sm tabular-nums shadow-xs outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50"
                                @input="entries[`${calculator.key}.${field.key}`].from = null"
                            />
                            <select
                                v-if="field.units.length > 1"
                                v-model.number="entries[`${calculator.key}.${field.key}`].unit"
                                :aria-label="`${field.label} unit`"
                                class="h-8 shrink-0 rounded-r-md border border-l-0 border-input bg-muted/40 px-1 text-xs"
                            >
                                <option v-for="(unit, index) in field.units" :key="unit.label" :value="index">{{ unit.label }}</option>
                            </select>
                            <span v-else class="flex h-8 shrink-0 items-center rounded-r-md border border-l-0 border-input bg-muted/40 px-2 text-xs text-muted-foreground">{{ field.units[0].label }}</span>
                        </div>
                        <p v-if="entries[`${calculator.key}.${field.key}`].from" class="mt-0.5 text-[10px] text-[#8a4a2b] dark:text-[#f2b594]">From lab, {{ entries[`${calculator.key}.${field.key}`].from }}</p>
                        <p v-else-if="field.hint" class="mt-0.5 text-[10px] leading-tight text-muted-foreground">{{ field.hint }}</p>
                    </div>

                    <div v-if="calculator.choice" class="min-w-0">
                        <label :for="`${calculator.key}-choice`" class="mb-1 block text-xs leading-tight">{{ calculator.choice.label }}</label>
                        <select :id="`${calculator.key}-choice`" v-model="choices[calculator.key]" class="h-8 w-full rounded-md border border-input bg-transparent px-2 text-sm shadow-xs">
                            <option v-for="option in calculator.choice.options" :key="option" :value="option">{{ option }}</option>
                        </select>
                    </div>
                </div>

                <dl class="mt-auto space-y-1.5 rounded-lg border border-[#f2d3c1] bg-[#fbeee6]/70 p-3 text-xs text-[#8a4a2b] dark:border-[#5a3a28] dark:bg-[#3a2418]/40 dark:text-[#f2b594]" aria-live="polite">
                    <div v-for="output in results[calculator.key]" :key="output.label">
                        <div class="flex items-baseline justify-between gap-2">
                            <dt>{{ output.label }}</dt>
                            <dd class="font-semibold tabular-nums">{{ format(output) }}</dd>
                        </div>
                        <p v-if="output.note" class="text-[10px] opacity-80">{{ output.note }}</p>
                    </div>
                </dl>

                <p class="text-[10px] text-muted-foreground">
                    Formula:
                    <a :href="calculator.formula.href" target="_blank" rel="noopener noreferrer" class="underline underline-offset-2">{{ calculator.formula.label }}</a>
                </p>
            </article>
        </div>
    </div>
</template>
