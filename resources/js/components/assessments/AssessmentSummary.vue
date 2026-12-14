<script setup lang="ts">
import { ChevronDown } from '@lucide/vue';
import { computed } from 'vue';
import { Badge } from '@/components/ui/badge';
import type { AssessmentEntry } from '@/types';

const props = defineProps<{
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

const months = ['January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December'];

// "1 Dec 2026, 08:00" -> "December 2026".
function monthOf(entry: AssessmentEntry): string {
    const match = entry.recorded_at.match(/^\d+\s+(\w+)\s+(\d{4})/);
    const full = match ? months.find((name) => name.startsWith(match[1])) : undefined;

    return match && full ? `${full} ${match[2]}` : entry.year;
}

// Entries arrive newest first; keep that order, grouped under their month.
const historyMonths = computed(() => {
    const groups = new Map<string, AssessmentEntry[]>();

    for (const entry of props.history) {
        const month = monthOf(entry);
        groups.set(month, [...(groups.get(month) ?? []), entry]);
    }

    return [...groups.entries()];
});
</script>

<template>
    <div class="space-y-8">
        <section v-if="history.length" class="space-y-4">
            <details class="group space-y-4">
                <summary class="flex cursor-pointer list-none items-center gap-2 text-base font-medium [&::-webkit-details-marker]:hidden">
                    History
                    <span class="rounded-full bg-muted px-2 py-0.5 text-xs text-muted-foreground">{{ history.length }}</span>
                    <ChevronDown class="size-4 text-muted-foreground transition-transform group-open:rotate-180" />
                </summary>

            <div class="mt-4 space-y-3">
            <details v-for="([month, entries], monthIndex) in historyMonths" :key="month" class="group/month" :open="monthIndex === 0">
                <summary class="flex cursor-pointer list-none items-center gap-2 py-1 text-sm font-semibold text-muted-foreground [&::-webkit-details-marker]:hidden">
                    {{ month }}
                    <span class="rounded-full bg-muted px-2 py-0.5 text-xs font-medium">{{ entries.length }}</span>
                    <ChevronDown class="size-4 transition-transform group-open/month:rotate-180" />
                </summary>
                <div class="mt-2 space-y-2">
                <details
                    v-for="entry in entries"
                    :key="entry.id"
                    class="rounded-lg border"
                    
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
                                {{ group === 'Scores' ? 'Biological Score' : group }}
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
            </details>
            </div>
            <p class="text-xs text-muted-foreground">
                Each time the assessment is saved, a new entry is added with the
                date and time. Earlier entries are never changed.
            </p>
            </details>
        </section>
    </div>
</template>
