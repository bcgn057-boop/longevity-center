<script setup lang="ts">
import { computed } from 'vue';
import { Badge } from '@/components/ui/badge';
import type { AssessmentEntry, LatestMeasurement } from '@/types';

const props = defineProps<{
    latest: LatestMeasurement[];
    history: AssessmentEntry[];
}>();

const groupOrder = ['Body measurements', 'Strength and mobility', 'Scores'];

function byGroup<T extends { group: string }>(items: T[]): [string, T[]][] {
    const groups = new Map<string, T[]>();

    for (const item of items) {
        groups.set(item.group, [...(groups.get(item.group) ?? []), item]);
    }

    return [...groups.entries()].sort(
        ([a], [b]) => groupOrder.indexOf(a) - groupOrder.indexOf(b),
    );
}

// A colour per group, so the latest values read at a glance.
const groupTone: Record<string, string> = {
    'Body measurements': 'bg-accent-blue-soft text-accent-blue-ink',
    'Strength and mobility': 'bg-accent-lime-soft text-accent-lime-ink',
    Scores: 'bg-accent-pink-soft text-accent-pink-ink',
};
const groupDot: Record<string, string> = {
    'Body measurements': 'bg-accent-blue',
    'Strength and mobility': 'bg-accent-lime',
    Scores: 'bg-accent-pink',
};

const latestGroups = computed(() => byGroup(props.latest));

// Entries arrive newest first; keep that order, grouped under their year.
const historyYears = computed(() => {
    const years = new Map<string, AssessmentEntry[]>();

    for (const entry of props.history) {
        years.set(entry.year, [...(years.get(entry.year) ?? []), entry]);
    }

    return [...years.entries()];
});
</script>

<template>
    <div class="space-y-8">
        <section class="space-y-4">
            <h2 class="text-base font-medium">Latest values</h2>
            <p v-if="latest.length === 0" class="text-sm text-muted-foreground">
                Nothing recorded yet.
            </p>
            <div v-for="[group, items] in latestGroups" :key="group">
                <h3
                    class="mb-2 flex items-center gap-2 text-xs font-semibold tracking-wide text-muted-foreground uppercase"
                >
                    <span
                        class="size-2 rounded-pill"
                        :class="groupDot[group]"
                    />
                    {{ group }}
                </h3>
                <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                    <div
                        v-for="item in items"
                        :key="item.field"
                        class="rounded-card p-3 shadow-soft"
                        :class="groupTone[group]"
                    >
                        <div class="text-xs opacity-70">
                            {{ item.label }}
                        </div>
                        <div class="text-2xl font-semibold tabular-nums">
                            {{ item.value }}
                            <span class="text-sm font-normal opacity-70">{{
                                item.unit
                            }}</span>
                        </div>
                        <div class="text-xs opacity-70">
                            {{ item.date }}
                        </div>
                    </div>
                </div>
            </div>
        </section>

        <section v-if="history.length" class="space-y-4">
            <h2 class="text-base font-medium">History</h2>

            <div v-for="[year, entries] in historyYears" :key="year" class="space-y-2">
                <h3 class="text-sm font-semibold text-muted-foreground">
                    {{ year }}
                </h3>
                <details
                    v-for="(entry, index) in entries"
                    :key="entry.id"
                    class="rounded-lg border"
                    :open="year === historyYears[0][0] && index === 0"
                >
                    <summary
                        class="flex cursor-pointer flex-wrap items-center gap-x-3 gap-y-1 px-4 py-3 text-sm"
                    >
                        <span class="font-medium">{{ entry.recorded_at }}</span>
                        <Badge variant="outline">{{ entry.kind_label }}</Badge>
                        <span class="text-xs text-muted-foreground">
                            {{
                                entry.via === 'portal'
                                    ? 'Entered by the patient'
                                    : 'Recorded at the clinic'
                            }}<template v-if="entry.recorded_by">
                                · {{ entry.recorded_by }}</template
                            >
                        </span>
                    </summary>
                    <div class="space-y-3 border-t px-4 py-3 text-sm">
                        <div
                            v-for="[group, values] in byGroup(entry.values)"
                            :key="group"
                        >
                            <div
                                class="mb-1 text-xs font-semibold tracking-wide text-muted-foreground uppercase"
                            >
                                {{ group }}
                            </div>
                            <dl
                                class="grid gap-x-6 gap-y-1 sm:grid-cols-2 lg:grid-cols-3"
                            >
                                <div
                                    v-for="value in values"
                                    :key="value.label"
                                    class="flex justify-between gap-2 border-b border-dashed py-1"
                                >
                                    <dt class="text-muted-foreground">
                                        {{ value.label }}
                                    </dt>
                                    <dd class="font-medium tabular-nums">
                                        {{ value.value }} {{ value.unit }}
                                    </dd>
                                </div>
                                <div
                                    v-if="group === 'Body measurements' && entry.bmi"
                                    class="flex justify-between gap-2 border-b border-dashed py-1"
                                >
                                    <dt class="text-muted-foreground">BMI</dt>
                                    <dd class="font-medium tabular-nums">
                                        {{ entry.bmi }}
                                    </dd>
                                </div>
                            </dl>
                        </div>
                        <p v-if="entry.notes" class="text-muted-foreground">
                            <span class="font-medium text-foreground">Notes:</span>
                            {{ entry.notes }}
                        </p>
                    </div>
                </details>
            </div>
            <p class="text-xs text-muted-foreground">
                Each time the assessment is saved, a new entry is added with the
                date and time. Earlier entries are never changed.
            </p>
        </section>
    </div>
</template>
