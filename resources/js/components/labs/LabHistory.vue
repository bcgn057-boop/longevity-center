<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import type { InertiaLinkProps } from '@inertiajs/vue3';
import { ArrowDown, ArrowRight, ChevronDown, Download, FlaskConical, Search, TriangleAlert } from '@lucide/vue';
import { computed, nextTick, ref, watch } from 'vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import type { LabHistory } from '@/types';

// Every report for one patient, from every lab: the labs they came from, and
// each biomarker side by side across reports. Same design as the patient's
// own My results page.
const props = defineProps<{
    history: LabHistory;
    // Where a report's own page is, for the viewer.
    reportHref: (id: number) => InertiaLinkProps['href'];
    // Staff also see reports still under review.
    showStatus?: boolean;
}>();

type Mode = 'all' | 'outside';
const mode = ref<Mode>('all');
const query = ref('');
const lab = ref<string | null>(null);
const labsEl = ref<HTMLElement | null>(null);
const resultsEl = ref<HTMLElement | null>(null);

const isOutside = (flag: string | null | undefined) => flag === 'low' || flag === 'high';
const matchesQuery = (name: string) => name.toLowerCase().includes(query.value.trim().toLowerCase());

// Stat cards: each biomarker's latest result (the timeline is newest first).
const latest = computed(() => {
    const seen = new Map<string, { flag: string | null }>();

    for (const entry of props.history.timeline) {
        for (const detail of entry.details) {
            if (!seen.has(detail.biomarker)) {
                seen.set(detail.biomarker, { flag: detail.flag });
            }
        }
    }

    return [...seen.values()];
});
const tracked = computed(() => latest.value.length);
const outsideCount = computed(() => latest.value.filter((item) => isOutside(item.flag)).length);

const columns = computed(() =>
    props.history.comparison.columns
        .map((column, index) => ({ column, index }))
        .filter(({ column }) => lab.value === null || column.source === lab.value),
);

const tableGroups = computed(() =>
    props.history.comparison.groups
        .map((group) => ({
            ...group,
            rows: group.rows
                .map((row) => ({ ...row, cells: columns.value.map(({ index }) => row.cells[index] ?? null) }))
                .filter((row) => {
                    const present = row.cells.filter((cell) => cell !== null);

                    return matchesQuery(row.biomarker) && present.length > 0 && (mode.value === 'all' || present.some((cell) => isOutside(cell!.flag)));
                }),
        }))
        .filter((group) => group.rows.length),
);

// Every out-of-range result from every report, together.
const outOfRange = computed(() =>
    props.history.timeline
        .filter((entry) => lab.value === null || entry.source === lab.value)
        .flatMap((entry) =>
            entry.details
                .filter((detail) => isOutside(detail.flag) && matchesQuery(detail.biomarker))
                .map((detail) => ({ ...detail, reportId: entry.id, date: entry.date, date_label: entry.date_label, source: entry.source })),
        )
        .sort((a, b) => a.biomarker.localeCompare(b.biomarker) || b.date.localeCompare(a.date)),
);

const clean = (value: string | number | null) => (value === null ? '…' : String(Number(value)));
const rangeText = (low: string | number | null, high: string | number | null) => (low === null && high === null ? '—' : `${clean(low)}–${clean(high)}`);

function limit(cell: { flag: string | null; reference_low: string | number | null; reference_high: string | number | null }): string {
    const value = cell.flag === 'high' ? cell.reference_high : cell.reference_low;

    return value === null ? '' : ` (${clean(value)})`;
}

function exportCsv(): void {
    const quote = (value: string) => `"${value.replaceAll('"', '""')}"`;
    const lines =
        mode.value === 'outside'
            ? [
                  ['Biomarker', 'Result', 'Lab range', 'Flag', 'Lab', 'Date'].map(quote).join(','),
                  ...outOfRange.value.map((item) =>
                      [item.biomarker, `${item.value} ${item.unit}`, rangeText(item.reference_low, item.reference_high), item.flag_label ?? '', item.source, item.date_label]
                          .map(quote)
                          .join(','),
                  ),
              ]
            : [
                  ['Biomarker', ...columns.value.map(({ column }) => `${column.date_label} (${column.source})`)].map(quote).join(','),
                  ...tableGroups.value.flatMap((group) =>
                      group.rows.map((row) =>
                          [row.biomarker, ...row.cells.map((cell) => (cell ? `${cell.value} ${cell.unit}${isOutside(cell.flag) ? ` - ${cell.flag_label}` : ''}` : ''))]
                              .map(quote)
                              .join(','),
                      ),
                  ),
              ];
    const url = URL.createObjectURL(new Blob([lines.join('\n')], { type: 'text/csv;charset=utf-8' }));
    const link = document.createElement('a');

    link.href = url;
    link.download = 'lab-history.csv';
    link.click();
    URL.revokeObjectURL(url);
}

// The chosen lab's reports stay folded until the header is clicked.
const selectedOpen = ref(false);
watch(lab, () => (selectedOpen.value = false));

const selectedReports = computed(() => props.history.timeline.filter((entry) => entry.source === lab.value));

async function pickOutside(): Promise<void> {
    mode.value = mode.value === 'outside' ? 'all' : 'outside';

    if (mode.value === 'outside') {
        // Every lab's out-of-range results, not just the chosen lab's.
        lab.value = null;
        query.value = '';
        await nextTick();
        resultsEl.value?.scrollIntoView({ behavior: 'smooth', block: 'start' });
    }
}

async function showLabs(): Promise<void> {
    await nextTick();
    labsEl.value?.scrollIntoView({ behavior: 'smooth', block: 'start' });
}

const flagPill = (flag: string | null) =>
    flag === 'high'
        ? 'bg-amber-100 text-amber-900 dark:bg-amber-500/20 dark:text-amber-200'
        : 'bg-rose-100 text-rose-800 dark:bg-rose-500/20 dark:text-rose-200';
</script>

<template>
    <div class="space-y-8">
        <div class="relative w-full sm:ml-auto sm:w-72">
            <Search class="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground" />
            <Input v-model="query" type="search" class="pl-9" placeholder="Search biomarkers…" aria-label="Search biomarkers" />
        </div>

        <div class="grid gap-4 sm:grid-cols-2">
            <button
                type="button"
                class="relative overflow-hidden rounded-2xl border border-[#f2d3c1] bg-gradient-to-br from-[#fbeee6] to-white p-5 text-left transition hover:-translate-y-0.5 focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none motion-reduce:transition-none dark:from-[#3a2418] dark:to-background"
                @click="showLabs"
            >
                <div class="flex items-start justify-between gap-2">
                    <h3 class="flex items-center gap-1.5 text-lg font-semibold text-[#5c321d] dark:text-[#f2b594]">
                        Biomarkers tracked <ArrowRight class="size-4" aria-hidden="true" />
                    </h3>
                    <span class="rounded-full bg-[#f2d3c1]/70 px-2.5 py-0.5 text-xs font-medium text-[#8a4a2b] dark:bg-[#d98862]/20 dark:text-[#f2b594]">
                        Across {{ history.timeline.length }} {{ history.timeline.length === 1 ? 'report' : 'reports' }}
                    </span>
                </div>
                <div class="mt-3 text-4xl leading-none font-semibold text-[#5c321d] dark:text-[#f2b594]">{{ tracked }}</div>
                <div class="mt-1.5 text-xs font-medium tracking-wide text-[#8a4a2b]/80 uppercase dark:text-[#f2b594]/80">
                    Across {{ history.timeline.length }} {{ history.timeline.length === 1 ? 'report' : 'reports' }}
                </div>
                <p class="mt-3 flex items-center gap-1 text-xs text-[#8a4a2b] dark:text-[#f2b594]">See all labs <ArrowDown class="size-3" aria-hidden="true" /></p>
            </button>

            <button
                type="button"
                class="relative overflow-hidden rounded-2xl border border-[#efbf9f] bg-gradient-to-br from-[#f9dcc8] to-[#fdf1e9] p-5 text-left transition hover:-translate-y-0.5 focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none motion-reduce:transition-none dark:from-[#4a2c1c] dark:to-[#2a1a12]"
                :class="mode === 'outside' && 'ring-2 ring-[#d98862]'"
                :aria-pressed="mode === 'outside'"
                @click="pickOutside"
            >
                <TriangleAlert class="pointer-events-none absolute -right-3 -bottom-3 size-24 text-[#d98862]/20" aria-hidden="true" />
                <div class="relative flex items-start justify-between gap-2">
                    <h3 class="text-lg font-semibold text-[#5c321d] dark:text-[#f2b594]">Outside the lab range</h3>
                    <span class="rounded-full bg-[#d98862] px-2.5 py-0.5 text-xs font-medium text-white">Latest results</span>
                </div>
                <div class="relative mt-3 text-4xl leading-none font-semibold text-[#5c321d] dark:text-[#f2b594]">{{ outsideCount }}</div>
                <div class="relative mt-1.5 text-xs font-medium tracking-wide text-[#8a4a2b]/80 uppercase dark:text-[#f2b594]/80">
                    Outside the lab range
                </div>
                <p class="relative mt-3 text-xs text-[#8a4a2b] dark:text-[#f2b594]">
                    {{ mode === 'outside' ? 'Click to show all ↑' : 'Click to filter table ↓' }}
                </p>
            </button>
        </div>

        <div ref="labsEl" class="scroll-mt-4 space-y-8 rounded-2xl border border-[#f2d3c1] bg-[#fbeee6]/60 p-6 dark:border-[#5a3a28] dark:bg-[#3a2418]/30">
            <section class="space-y-3">
                <div>
                    <h2 class="text-lg font-semibold">All labs together</h2>
                    <p class="text-sm text-muted-foreground">
                        Every report from every lab, including those still under review. Choose a lab to see only its reports.
                    </p>
                </div>
                <div class="flex flex-wrap gap-3">
                    <button
                        v-for="source in history.sources"
                        :key="source.name"
                        type="button"
                        class="flex items-center gap-3 rounded-xl border bg-background px-4 py-3 text-left text-sm shadow-xs transition-colors hover:bg-muted/40 focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                        :class="lab === source.name && 'border-[#d98862] bg-[#fbeee6] dark:bg-[#d98862]/15'"
                        :aria-pressed="lab === source.name"
                        @click="lab = lab === source.name ? null : source.name"
                    >
                        <span class="flex size-9 shrink-0 items-center justify-center rounded-lg bg-stone-100 text-stone-600 dark:bg-stone-800 dark:text-stone-300">
                            <FlaskConical class="size-4" aria-hidden="true" />
                        </span>
                        <span>
                            <span class="block font-semibold">{{ source.name }}</span>
                            <span class="block text-xs text-muted-foreground">
                                {{ source.reports }} {{ source.reports === 1 ? 'report' : 'reports' }} · Latest {{ source.latest }}
                            </span>
                        </span>
                    </button>
                </div>

                <div v-if="lab" class="overflow-hidden rounded-xl border bg-background shadow-xs">
                    <button
                        type="button"
                        class="flex w-full items-center gap-2 px-4 py-2.5 text-left text-sm font-semibold focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                        :class="selectedOpen && 'border-b'"
                        :aria-expanded="selectedOpen"
                        @click="selectedOpen = !selectedOpen"
                    >
                        <FlaskConical class="size-4 text-[#d98862]" aria-hidden="true" />
                        {{ lab }} reports
                        <span class="rounded-full bg-[#fbeee6] px-2.5 py-0.5 text-xs font-medium text-[#8a4a2b] dark:bg-[#d98862]/15 dark:text-[#f2b594]">
                            {{ selectedReports.length }}
                        </span>
                        <ChevronDown class="ml-auto size-4 text-muted-foreground transition-transform" :class="{ 'rotate-180': selectedOpen }" aria-hidden="true" />
                    </button>
                    <ul v-show="selectedOpen" class="divide-y text-sm">
                        <li v-for="entry in selectedReports" :key="entry.id" class="flex flex-wrap items-center justify-between gap-3 px-4 py-2.5">
                            <div class="min-w-0">
                                <div class="flex flex-wrap items-center gap-x-2">
                                    <span class="font-medium">{{ entry.date_label }}</span>
                                    <span
                                        v-if="showStatus && entry.status !== 'released'"
                                        class="rounded-full bg-[#fbeee6] px-2 py-0.5 text-xs font-medium text-[#8a4a2b] dark:bg-[#d98862]/15 dark:text-[#f2b594]"
                                    >
                                        {{ entry.status_label }}
                                    </span>
                                </div>
                                <div class="text-xs text-muted-foreground">
                                    <span v-if="entry.tests.length">{{ entry.tests.join(', ') }} · </span>
                                    {{ entry.results }} {{ entry.results === 1 ? 'result' : 'results' }}
                                    <span v-if="entry.flagged">· {{ entry.flagged }} outside the lab's range</span>
                                </div>
                            </div>
                            <Button variant="outline" size="sm" as-child>
                                <Link :href="reportHref(entry.id)">View report</Link>
                            </Button>
                        </li>
                    </ul>
                </div>
            </section>

            <section ref="resultsEl" class="scroll-mt-4 space-y-3">
                <div>
                    <h2 class="text-lg font-semibold">Side-by-side timeline</h2>
                    <p class="text-sm text-muted-foreground">
                        Each value is shown as its lab reported it, in that lab's unit, and flagged against that lab's own range.
                    </p>
                </div>

                <div class="flex flex-wrap items-center justify-end gap-4 text-sm">
                    <label class="flex cursor-pointer items-center gap-2">
                        <input
                            type="checkbox"
                            class="size-4 accent-[#d98862]"
                            :checked="mode === 'outside'"
                            @change="mode = mode === 'outside' ? 'all' : 'outside'"
                        />
                        Show out-of-range only
                    </label>
                    <Button type="button" variant="outline" size="sm" @click="exportCsv">
                        <Download class="size-3.5" /> Export CSV
                    </Button>
                </div>

                <template v-if="mode === 'outside'">
                    <p class="text-sm text-muted-foreground">Every result outside its lab's range, from all reports together.</p>
                    <p v-if="outOfRange.length === 0" class="rounded-xl border bg-background p-6 text-center text-sm text-muted-foreground">
                        No out-of-range results{{ query || lab ? ' match these filters' : '' }}.
                    </p>
                    <div v-else class="overflow-x-auto rounded-xl border bg-background">
                        <table class="w-full text-left text-sm">
                            <thead class="border-b bg-muted/40">
                                <tr>
                                    <th scope="col" class="px-3 py-2 font-medium">Biomarker</th>
                                    <th scope="col" class="px-3 py-2 font-medium">Result</th>
                                    <th scope="col" class="px-3 py-2 font-medium">Lab range</th>
                                    <th scope="col" class="px-3 py-2 font-medium">Flag</th>
                                    <th scope="col" class="px-3 py-2 font-medium">Lab</th>
                                    <th scope="col" class="px-3 py-2 font-medium">Date</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr v-for="(item, index) in outOfRange" :key="`${item.reportId}-${index}`" class="border-b last:border-0">
                                    <th scope="row" class="px-3 py-2 font-normal">{{ item.biomarker }}</th>
                                    <td class="px-3 py-2 whitespace-nowrap">
                                        <span class="font-medium tabular-nums">{{ item.value }}</span>
                                        <span class="ml-1 text-xs text-muted-foreground">{{ item.unit }}</span>
                                    </td>
                                    <td class="px-3 py-2 whitespace-nowrap text-muted-foreground tabular-nums">{{ rangeText(item.reference_low, item.reference_high) }}</td>
                                    <td class="px-3 py-2">
                                        <span class="inline-flex rounded-md px-1.5 py-0.5 text-[11px] font-medium" :class="flagPill(item.flag)">
                                            {{ item.flag === 'high' ? '▲' : '▼' }} {{ item.flag_label }}
                                        </span>
                                    </td>
                                    <td class="px-3 py-2 whitespace-nowrap">{{ item.source }}</td>
                                    <td class="px-3 py-2 whitespace-nowrap">
                                        <Link :href="reportHref(item.reportId)" class="underline-offset-4 hover:underline">{{ item.date_label }}</Link>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </template>

                <template v-else>
                    <p v-if="tableGroups.length === 0" class="rounded-xl border bg-background p-6 text-center text-sm text-muted-foreground">
                        No results match{{ query || lab ? ' these filters' : '' }}.
                    </p>
                    <div v-else class="overflow-x-auto rounded-xl border bg-background">
                        <table class="w-full text-left text-sm">
                            <thead class="border-b bg-muted/40">
                                <tr>
                                    <th scope="col" class="sticky left-0 min-w-48 bg-muted px-3 py-2 font-medium">Biomarker</th>
                                    <th v-for="{ column } in columns" :key="column.id" scope="col" class="min-w-36 px-3 py-2 align-bottom font-medium">
                                        <Link :href="reportHref(column.id)" class="underline-offset-4 hover:underline">{{ column.date_label }}</Link>
                                        <div class="text-xs font-normal text-muted-foreground">{{ column.source }}</div>
                                        <span
                                            v-if="showStatus && column.status !== 'released'"
                                            class="mt-1 inline-block rounded-full bg-[#fbeee6] px-2 py-0.5 text-[11px] font-medium text-[#8a4a2b] dark:bg-[#d98862]/15 dark:text-[#f2b594]"
                                        >
                                            Under review
                                        </span>
                                    </th>
                                </tr>
                            </thead>
                            <tbody v-for="group in tableGroups" :key="group.category">
                                <tr class="bg-muted/30">
                                    <th scope="rowgroup" :colspan="columns.length + 1" class="px-3 py-1.5 text-xs font-medium tracking-wide text-muted-foreground uppercase">
                                        {{ group.label }}
                                    </th>
                                </tr>
                                <tr v-for="row in group.rows" :key="row.biomarker" class="border-b last:border-0">
                                    <th scope="row" class="sticky left-0 bg-background px-3 py-2 font-normal">{{ row.biomarker }}</th>
                                    <td v-for="(cell, index) in row.cells" :key="index" class="px-3 py-2 whitespace-nowrap">
                                        <template v-if="cell">
                                            <span class="font-medium tabular-nums">{{ cell.value }}</span>
                                            <span class="ml-1 text-xs text-muted-foreground">{{ cell.unit }}</span>
                                            <span
                                                v-if="isOutside(cell.flag)"
                                                class="ml-1.5 inline-flex rounded-md px-1.5 py-0.5 text-[11px] font-medium"
                                                :class="flagPill(cell.flag)"
                                                :title="`${cell.flag_label} (against the lab's printed range)`"
                                            >
                                                {{ cell.flag === 'high' ? '▲' : '▼' }} {{ cell.flag_label }}{{ limit(cell) }}
                                            </span>
                                        </template>
                                        <span v-else class="text-muted-foreground">–</span>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                    <p v-if="history.comparison.hidden" class="text-xs text-muted-foreground">
                        The {{ history.comparison.hidden }} oldest reports aren't shown as columns. Choose their lab above to open them.
                    </p>
                </template>
            </section>
        </div>
    </div>
</template>
