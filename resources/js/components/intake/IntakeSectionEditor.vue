<script setup lang="ts">
import {
    Baby,
    ChevronDown,
    Cigarette,
    HeartPulse,
    Pill,
    Plus,
    Scissors,
    ShieldCheck,
    Stethoscope,
    UserRound,
    Users,
    Zap,
    X,
} from '@lucide/vue';
import InputError from '@/components/InputError.vue';
import IntakeQuestion from '@/components/intake/IntakeQuestion.vue';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import type { IntakeAnswers, IntakeSection } from '@/types';

// Edits one section of the questionnaire in place, whatever its shape.
const props = defineProps<{
    sectionKey: string;
    section: IntakeSection;
    errors: Record<string, string | undefined>;
    open: boolean;
    done: number;
    total: number;
}>();

defineEmits<{ toggle: [] }>();

// One icon per questionnaire section, in the same soft chip as the assessment.
const icons: Record<string, unknown> = {
    demographics: UserRound,
    conditions: Stethoscope,
    surgeries: Scissors,
    medications: Pill,
    substances: Cigarette,
    lifestyle: Zap,
    family_history: Users,
    vaccinations: ShieldCheck,
    womens_health: Baby,
};
const icon = icons[props.sectionKey] ?? HeartPulse;

const answer = defineModel<any>({ required: true });

function item(key: string): IntakeAnswers {
    answer.value[key] ??= {};

    return answer.value[key];
}

function addRow(): void {
    if ((answer.value as unknown[]).length < (props.section.max_rows ?? 40)) {
        (answer.value as IntakeAnswers[]).push({});
    }
}

function sectionErrors(): string[] {
    return Object.entries(props.errors)
        .filter(([key]) => key.startsWith(`${props.sectionKey}.`))
        .map(([, message]) => message as string);
}
</script>

<template>
    <section :id="`intake-${sectionKey}`" class="scroll-mt-4 space-y-4 rounded-lg border p-4">
        <button
            type="button"
            class="flex w-full items-center justify-between gap-2 text-left focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
            :aria-expanded="open"
            @click="$emit('toggle')"
        >
            <h3 class="flex items-center gap-2 text-base font-medium">
                <span class="flex size-7 shrink-0 items-center justify-center rounded-md bg-stone-100 text-stone-600 dark:bg-stone-800 dark:text-stone-300">
                    <component :is="icon" class="size-4" />
                </span>
                {{ section.title }}
            </h3>
            <span
                class="ml-auto rounded-full px-2 py-0.5 text-xs"
                :class="done > 0 ? 'bg-[#fbeee6] font-medium text-[#8a4a2b] dark:bg-[#d98862]/15 dark:text-[#f2b594]' : 'bg-muted text-muted-foreground'"
            >
                {{ done }}/{{ total }} filled
            </span>
            <ChevronDown class="size-4 shrink-0 text-muted-foreground transition-transform" :class="{ 'rotate-180': open }" />
        </button>

        <div v-show="open" class="space-y-4">
        <p v-if="section.description" class="text-sm text-muted-foreground">
            {{ section.description }}
        </p>

        <div
            v-if="section.shape === 'fields'"
            class="grid gap-4 sm:grid-cols-2"
        >
            <div
                v-for="field in section.fields"
                :key="field.key"
                class="grid gap-1.5"
                :class="{
                    'sm:col-span-2': field.type === 'textarea',
                    'flex items-center gap-2': field.type === 'boolean',
                }"
            >
                <Label :for="`${sectionKey}-${field.key}`">{{
                    field.label
                }}</Label>
                <IntakeQuestion
                    v-model="answer[field.key]"
                    :field="field"
                    :id="`${sectionKey}-${field.key}`"
                />
            </div>
        </div>

        <div v-else-if="section.shape === 'checklist'" class="overflow-x-auto">
            <table class="w-full min-w-[40rem] text-left text-sm">
                <thead class="border-b">
                    <tr>
                        <th class="py-2 pr-3 font-medium"></th>
                        <th
                            v-for="column in section.columns"
                            :key="column.key"
                            class="px-2 py-2 font-medium"
                        >
                            {{ column.label }}
                        </th>
                    </tr>
                </thead>
                <tbody>
                    <tr
                        v-for="row in section.items"
                        :key="row.key"
                        class="border-b align-middle last:border-0"
                    >
                        <th scope="row" class="py-2 pr-3 font-normal">
                            {{ row.label }}
                        </th>
                        <td
                            v-for="column in section.columns"
                            :key="column.key"
                            class="px-2 py-1.5"
                        >
                            <IntakeQuestion
                                v-model="item(row.key)[column.key]"
                                :field="column"
                                :id="`${sectionKey}-${row.key}-${column.key}`"
                                :label="`${row.label}: ${column.label}`"
                            />
                        </td>
                    </tr>
                </tbody>
            </table>
            <div
                v-for="field in section.extra ?? []"
                :key="field.key"
                class="mt-4 grid gap-1.5"
            >
                <Label :for="`${sectionKey}-${field.key}`">{{
                    field.label
                }}</Label>
                <IntakeQuestion
                    v-model="answer[field.key]"
                    :field="field"
                    :id="`${sectionKey}-${field.key}`"
                />
            </div>
        </div>

        <div v-else class="space-y-3">
            <div class="overflow-x-auto">
                <table class="w-full min-w-[44rem] text-left text-sm">
                    <thead class="border-b">
                        <tr>
                            <th
                                v-for="column in section.columns"
                                :key="column.key"
                                class="px-2 py-2 font-medium"
                            >
                                {{ column.label }}
                            </th>
                            <th class="w-10"></th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-if="answer.length === 0">
                            <td
                                :colspan="(section.columns?.length ?? 0) + 1"
                                class="px-2 py-3 text-muted-foreground"
                            >
                                Nothing added.
                            </td>
                        </tr>
                        <tr
                            v-for="(row, index) in answer"
                            :key="index"
                            class="border-b last:border-0"
                        >
                            <td
                                v-for="column in section.columns"
                                :key="column.key"
                                class="px-2 py-1.5"
                            >
                                <IntakeQuestion
                                    v-model="row[column.key]"
                                    :field="column"
                                    :id="`${sectionKey}-${index}-${column.key}`"
                                    :label="`Row ${Number(index) + 1}: ${column.label}`"
                                />
                            </td>
                            <td class="px-1">
                                <Button
                                    type="button"
                                    variant="ghost"
                                    size="icon"
                                    :aria-label="`Remove row ${Number(index) + 1}`"
                                    @click="answer.splice(index, 1)"
                                >
                                    <X class="size-4" />
                                </Button>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <Button type="button" variant="outline" size="sm" @click="addRow">
                <Plus class="size-4" /> Add a row
            </Button>
        </div>

        </div>

        <InputError
            v-for="message in sectionErrors()"
            :key="message"
            :message="message"
        />
    </section>
</template>
