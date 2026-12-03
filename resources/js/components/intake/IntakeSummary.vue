<script setup lang="ts">
import {
    Activity,
    Baby,
    CircleHelp,
    Cigarette,
    HeartPulse,
    Pill,
    Scissors,
    ShieldCheck,
    Stethoscope,
    UserRound,
    Users,
    Zap,
} from '@lucide/vue';
import { computed } from 'vue';
import type { IntakeAnswers, IntakeField, IntakeSection } from '@/types';

// A read-only view of the answers: a card per section, showing what was given,
// with the sections left blank listed together at the end.
const props = defineProps<{
    schema: Record<string, IntakeSection>;
    answers: Record<string, IntakeAnswers>;
}>();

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
    functional: Activity,
};

const iconOf = (key: string) => icons[key] ?? HeartPulse;

function display(field: IntakeField, value: unknown): string {
    if (value === undefined || value === null || value === '') {
        return '—';
    }

    if (field.type === 'boolean') {
        return value ? 'Yes' : 'No';
    }

    if (field.type === 'select') {
        return field.options?.find((option) => option.value === value)?.label ?? String(value);
    }

    return String(value);
}

function given(key: string): boolean {
    const answer = props.answers[key];

    return Array.isArray(answer) ? answer.length > 0 : Object.keys(answer ?? {}).length > 0;
}

type Card = {
    key: string;
    section: IntakeSection;
    count: string | null;
    tiles: { label: string; value: string; wide: boolean }[];
    rows: { title: string; pills: { label: string; value: string }[] }[];
    chips: string[];
    notes: { label: string; value: string }[];
};

const cards = computed<Card[]>(() =>
    Object.entries(props.schema)
        .filter(([key]) => given(key))
        .map(([key, section]) => {
            const answer = props.answers[key];
            const card: Card = { key, section, count: null, tiles: [], rows: [], chips: [], notes: [] };

            if (section.shape === 'fields') {
                card.tiles = (section.fields ?? [])
                    .filter((field) => answer?.[field.key] !== undefined && answer[field.key] !== '')
                    .map((field) => ({
                        label: field.label,
                        value: display(field, answer[field.key]),
                        wide: field.type === 'textarea',
                    }));
            } else if (section.shape === 'checklist') {
                const extras = (section.columns ?? []).filter((column) => column.key !== 'present');

                for (const item of section.items ?? []) {
                    if (!answer?.[item.key]?.present) {
                        continue;
                    }

                    const pills = extras
                        .filter((column) => answer[item.key][column.key] !== undefined && answer[item.key][column.key] !== '')
                        .map((column) => ({ label: column.label, value: display(column, answer[item.key][column.key]) }));

                    if (pills.length) {
                        card.rows.push({ title: item.label, pills });
                    } else {
                        card.chips.push(item.label);
                    }
                }

                card.notes = (section.extra ?? [])
                    .filter((field) => answer?.[field.key])
                    .map((field) => ({ label: field.label, value: String(answer[field.key]) }));

                const total = card.rows.length + card.chips.length;
                card.count =
                    key === 'conditions' ? `${total} Active` : key === 'surgeries' ? `${total} ${total === 1 ? 'Procedure' : 'Procedures'}` : `${total} ${total === 1 ? 'Condition' : 'Conditions'}`;
            } else {
                const columns = section.columns ?? [];
                const [first, ...rest] = columns;

                card.rows = (answer as IntakeAnswers[]).map((row) => ({
                    title: display(first, row[first.key]),
                    pills: rest
                        .filter((column) => row[column.key] !== undefined && row[column.key] !== '')
                        .map((column) => ({ label: column.label, value: display(column, row[column.key]) })),
                }));
                card.count = String(card.rows.length);
            }

            return card;
        })
        // Cards with nothing to show count as unanswered.
        .filter((card) => card.tiles.length || card.rows.length || card.chips.length || card.notes.length),
);

const blank = computed(() => Object.entries(props.schema).filter(([key]) => !cards.value.some((card) => card.key === key)));
</script>

<template>
    <div class="space-y-5">
        <div class="gap-5 lg:columns-2">
            <section
                v-for="card in cards"
                :key="card.key"
                class="mb-5 break-inside-avoid rounded-xl border bg-card p-5 shadow-xs"
            >
                <div class="mb-4 flex items-start gap-3">
                    <span class="flex size-9 shrink-0 items-center justify-center rounded-lg bg-[#fbeee6] text-[#d98862] dark:bg-[#d98862]/15">
                        <component :is="iconOf(card.key)" class="size-[18px]" aria-hidden="true" />
                    </span>
                    <div class="min-w-0 flex-1">
                        <h3 class="leading-tight font-semibold">{{ card.section.title }}</h3>
                        <p v-if="card.section.description" class="mt-0.5 text-xs text-muted-foreground">{{ card.section.description }}</p>
                    </div>
                    <span
                        v-if="card.count"
                        class="shrink-0 rounded-full bg-[#fbeee6] px-2.5 py-0.5 text-xs font-medium text-[#8a4a2b] dark:bg-[#d98862]/15 dark:text-[#f2b594]"
                    >
                        {{ card.count }}
                    </span>
                </div>

                <dl v-if="card.tiles.length" class="grid gap-2.5 sm:grid-cols-2">
                    <div
                        v-for="tile in card.tiles"
                        :key="tile.label"
                        class="rounded-lg border bg-muted/30 px-3 py-2.5"
                        :class="tile.wide && 'sm:col-span-2'"
                    >
                        <dt class="text-xs text-muted-foreground">{{ tile.label }}</dt>
                        <dd class="mt-0.5 text-sm font-semibold break-words whitespace-pre-line">{{ tile.value }}</dd>
                    </div>
                </dl>

                <ul v-if="card.rows.length" class="space-y-2.5">
                    <li v-for="(row, index) in card.rows" :key="`${row.title}-${index}`" class="rounded-lg border bg-muted/30 px-3.5 py-3">
                        <div class="flex items-center gap-2 text-sm font-semibold">
                            <span class="size-2 rounded-full bg-[#d98862]" aria-hidden="true" /> {{ row.title }}
                        </div>
                        <div v-if="row.pills.length" class="mt-2 flex flex-wrap gap-1.5">
                            <span
                                v-for="pill in row.pills"
                                :key="pill.label"
                                class="rounded-md border bg-background px-2 py-0.5 text-xs text-muted-foreground"
                            >
                                {{ pill.label }}: <span class="font-semibold text-foreground">{{ pill.value }}</span>
                            </span>
                        </div>
                    </li>
                </ul>

                <div v-if="card.chips.length" class="flex flex-wrap gap-2" :class="card.rows.length && 'mt-3'">
                    <span v-for="chip in card.chips" :key="chip" class="rounded-lg border bg-muted/30 px-3 py-1.5 text-sm font-medium">
                        {{ chip }}
                    </span>
                </div>

                <dl v-if="card.notes.length" class="mt-3 space-y-2">
                    <div v-for="note in card.notes" :key="note.label" class="rounded-lg border bg-muted/30 px-3 py-2.5">
                        <dt class="text-xs text-muted-foreground">{{ note.label }}</dt>
                        <dd class="mt-0.5 text-sm font-semibold whitespace-pre-line">{{ note.value }}</dd>
                    </div>
                </dl>
            </section>

            <section v-if="blank.length" class="mb-5 break-inside-avoid rounded-xl border border-dashed p-5">
                <h3 class="mb-3 text-xs font-semibold tracking-wide text-muted-foreground uppercase">
                    Unanswered sections ({{ blank.length }})
                </h3>
                <ul class="grid gap-2 sm:grid-cols-2">
                    <li v-for="[key, section] in blank" :key="key" class="flex items-center gap-2.5 rounded-lg border border-dashed px-3 py-2.5 text-sm">
                        <span class="flex size-7 shrink-0 items-center justify-center rounded-md bg-muted text-muted-foreground">
                            <component :is="iconOf(String(key))" class="size-3.5" aria-hidden="true" />
                        </span>
                        <span class="min-w-0 flex-1 leading-tight">
                            {{ section.title }}
                            <span class="block text-xs text-muted-foreground">Not answered</span>
                        </span>
                    </li>
                </ul>
            </section>
        </div>
    </div>
</template>
