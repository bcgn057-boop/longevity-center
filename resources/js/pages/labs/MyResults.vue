<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { ArrowDown, ArrowRight, ChevronDown, Download, FlaskConical, Search, TriangleAlert } from '@lucide/vue';
import { computed, nextTick, ref, watch } from 'vue';
import FlagBadge from '@/components/labs/FlagBadge.vue';
import BadgeStatusPill from '@/components/ui/intelly/BadgeStatusPill.vue';
import RangeBar from '@/components/labs/RangeBar.vue';
import TrendChart from '@/components/labs/TrendChart.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { index, show } from '@/routes/my-results';
import type {
    LabHistory as LabHistoryData,
    PatientReportSummary,
    TrendGroup,
} from '@/types';

const props = defineProps<{
    linked: boolean;
    groups: TrendGroup[];
    reports: PatientReportSummary[];
    // Null when the account is not linked to a patient record.
    history: LabHistoryData | null;
}>();

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'My results', href: index() }],
    },
});

const open = ref<number | null>(null);

const markers = computed(() => props.groups.flatMap((group) => group.markers));
const outside = computed(
    () =>
        markers.value.filter(
            (marker) =>
                marker.latest.flag === 'low' || marker.latest.flag === 'high',
        ).length,
);

const categoryTones = ['yellow', 'pink', 'lime', 'blue'] as const;
const toneAt = (index: number) => categoryTones[index % categoryTones.length];

// "Worth discussing" doubles as a quick filter for the results below.
type Mode = 'all' | 'outside';
const mode = ref<Mode>('all');
const view = ref<'table' | 'trends'>('table');
const query = ref('');
const lab = ref<string | null>(null);
const resultsEl = ref<HTMLElement | null>(null);
const labsEl = ref<HTMLElement | null>(null);

const isOutside = (flag: string | null | undefined) => flag === 'low' || flag === 'high';
const matchesQuery = (name: string) => name.toLowerCase().includes(query.value.trim().toLowerCase());

// Side-by-side table: the chosen lab's reports (or all), filtered by search and mode.
const columns = computed(() => {
    const all = props.history?.comparison.columns ?? [];

    return all.map((column, index) => ({ column, index })).filter(({ column }) => lab.value === null || column.source === lab.value);
});

const tableGroups = computed(() =>
    (props.history?.comparison.groups ?? [])
        .map((group) => ({
            ...group,
            rows: group.rows
                .map((row) => ({ ...row, cells: columns.value.map(({ index }) => row.cells[index] ?? null) }))
                .filter((row) => {
                    const present = row.cells.filter((cell) => cell !== null);

                    return (
                        matchesQuery(row.biomarker) &&
                        present.length > 0 &&
                        (mode.value === 'all' || present.some((cell) => isOutside(cell!.flag)))
                    );
                }),
        }))
        .filter((group) => group.rows.length),
);

// Trend cards: each biomarker's latest value, with its history on a click.
const visibleGroups = computed(() =>
    props.groups
        .map((group) => ({
            ...group,
            markers: group.markers.filter(
                (marker) =>
                    matchesQuery(marker.name) &&
                    (mode.value === 'all' || isOutside(marker.latest.flag)),
            ),
        }))
        .filter((group) => group.markers.length),
);

// Every out-of-range result from every report and lab, together (not just the
// recent reports shown as columns).
const outOfRange = computed(() =>
    (props.history?.timeline ?? [])
        .filter((entry) => lab.value === null || entry.source === lab.value)
        .flatMap((entry) =>
            entry.details
                .filter((detail) => isOutside(detail.flag) && matchesQuery(detail.biomarker))
                .map((detail) => ({ ...detail, reportId: entry.id, date: entry.date, date_label: entry.date_label, source: entry.source })),
        )
        .sort((a, b) => a.biomarker.localeCompare(b.biomarker) || b.date.localeCompare(a.date)),
);

function rangeText(low: string | number | null, high: string | number | null): string {
    const clean = (value: string | number | null) => (value === null ? '…' : String(Number(value)));

    return low === null && high === null ? '—' : `${clean(low)}–${clean(high)}`;
}

function limit(cell: { flag: string | null; reference_low: string | number | null; reference_high: string | number | null }): string {
    const value = cell.flag === 'high' ? cell.reference_high : cell.reference_low;

    return value === null ? '' : ` (${value})`;
}

function exportCsv(): void {
    const quote = (value: string) => `"${value.replaceAll('"', '""')}"`;
    const lines = mode.value === 'outside'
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
    link.download = 'my-results.csv';
    link.click();
    URL.revokeObjectURL(url);
}

// The chosen lab's reports stay folded until the header is clicked.
const selectedOpen = ref(false);
watch(lab, () => (selectedOpen.value = false));

const selectedReports = computed(() => props.reports.filter((report) => report.source === lab.value));

async function pick(next: Exclude<Mode, 'all'>): Promise<void> {
    mode.value = mode.value === next ? 'all' : next;

    if (mode.value === 'all') {
        return;
    }

    // Every lab's out-of-range results, not just the chosen lab's.
    lab.value = null;
    query.value = '';
    await nextTick();
    resultsEl.value?.scrollIntoView({ behavior: 'smooth', block: 'start' });
}

// "See all reports" jumps to the labs, where each lab's reports open on a click.
async function showReports(): Promise<void> {
    await nextTick();
    labsEl.value?.scrollIntoView({ behavior: 'smooth', block: 'start' });
}

const flagText = { low: 'Below range', high: 'Above range', normal: 'In range' };
</script>

<template>
    <Head title="My results" />

    <div class="flex h-full max-w-6xl flex-1 flex-col gap-8 p-4">
        <div class="flex flex-wrap items-start justify-between gap-3">
            <div class="max-w-3xl">
                <h1 class="text-2xl font-semibold tracking-tight">My results</h1>
                <p class="text-sm text-muted-foreground">
                    Results appear here once your clinician has reviewed them. Flags
                    compare each value with the range printed by the lab and are not
                    a diagnosis. Please talk to your clinician about what your
                    results mean for you.
                </p>
            </div>
            <div v-if="markers.length" class="relative w-full sm:w-72">
                <Search class="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground" />
                <Input v-model="query" type="search" class="pl-9" placeholder="Search biomarkers…" aria-label="Search biomarkers" />
            </div>
        </div>

        <p v-if="!linked" class="text-sm text-muted-foreground">
            Your account is not linked to a patient record yet. Please contact
            the clinic.
        </p>

        <p v-else-if="groups.length === 0" class="text-sm text-muted-foreground">
            You have no released results yet.
        </p>

        <div v-if="markers.length" class="grid gap-4 sm:grid-cols-2">
            <button
                type="button"
                class="relative overflow-hidden rounded-2xl border border-[#f2d3c1] bg-gradient-to-br from-[#fbeee6] to-white p-5 text-left transition hover:-translate-y-0.5 focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none motion-reduce:transition-none dark:from-[#3a2418] dark:to-background"
                @click="showReports"
            >
                <div class="flex items-start justify-between gap-2">
                    <h3 class="flex items-center gap-1.5 text-lg font-semibold text-[#5c321d] dark:text-[#f2b594]">
                        Biomarkers tracked <ArrowRight class="size-4" aria-hidden="true" />
                    </h3>
                    <span class="rounded-full bg-[#f2d3c1]/70 px-2.5 py-0.5 text-xs font-medium text-[#8a4a2b] dark:bg-[#d98862]/20 dark:text-[#f2b594]">
                        Across {{ reports.length }} {{ reports.length === 1 ? 'report' : 'reports' }}
                    </span>
                </div>
                <div class="mt-3 text-4xl leading-none font-semibold text-[#5c321d] dark:text-[#f2b594]">{{ markers.length }}</div>
                <div class="mt-1.5 text-xs font-medium tracking-wide text-[#8a4a2b]/80 uppercase dark:text-[#f2b594]/80">
                    Across {{ reports.length }} {{ reports.length === 1 ? 'report' : 'reports' }}
                </div>
                <p class="mt-3 flex items-center gap-1 text-xs text-[#8a4a2b] dark:text-[#f2b594]">See all reports <ArrowDown class="size-3" aria-hidden="true" /></p>
            </button>

            <button
                type="button"
                class="relative overflow-hidden rounded-2xl border border-[#efbf9f] bg-gradient-to-br from-[#f9dcc8] to-[#fdf1e9] p-5 text-left transition hover:-translate-y-0.5 focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none motion-reduce:transition-none dark:from-[#4a2c1c] dark:to-[#2a1a12]"
                :class="mode === 'outside' && 'ring-2 ring-[#d98862]'"
                :aria-pressed="mode === 'outside'"
                @click="pick('outside')"
            >
                <TriangleAlert class="pointer-events-none absolute -right-3 -bottom-3 size-24 text-[#d98862]/20" aria-hidden="true" />
                <div class="relative flex items-start justify-between gap-2">
                    <h3 class="text-lg font-semibold text-[#5c321d] dark:text-[#f2b594]">Worth discussing</h3>
                    <span class="rounded-full bg-[#d98862] px-2.5 py-0.5 text-xs font-medium text-white">Outside lab range</span>
                </div>
                <div class="relative mt-3 text-4xl leading-none font-semibold text-[#5c321d] dark:text-[#f2b594]">{{ outside }}</div>
                <div class="relative mt-1.5 text-xs font-medium tracking-wide text-[#8a4a2b]/80 uppercase dark:text-[#f2b594]/80">
                    Outside the lab range
                </div>
                <p class="relative mt-3 text-xs text-[#8a4a2b] dark:text-[#f2b594]">
                    {{ mode === 'outside' ? 'Click to show all ↑' : 'Click to filter table ↓' }}
                </p>
            </button>
        </div>

        <div ref="labsEl" class="scroll-mt-4 space-y-8 rounded-2xl border border-[#f2d3c1] bg-[#fbeee6]/60 p-6 dark:border-[#5a3a28] dark:bg-[#3a2418]/30">
            <section v-if="history && history.sources.length" class="space-y-3">
                <div>
                    <h2 class="text-lg font-semibold">All your labs together</h2>
                    <p class="text-sm text-muted-foreground">
                        Your released reports from every lab, in one place. Choose a lab to see only its reports.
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
                        <li v-for="report in selectedReports" :key="report.id" class="flex flex-wrap items-center justify-between gap-3 px-4 py-2.5">
                            <span>Collected {{ report.collected }} • Verified</span>
                            <span class="flex gap-2">
                                <Button variant="outline" size="sm" as-child>
                                    <Link :href="show(report.id)">View report</Link>
                                </Button>
                                <Button v-if="report.attachment_url" variant="outline" size="sm" as-child>
                                    <a :href="report.attachment_url">Download PDF</a>
                                </Button>
                            </span>
                        </li>
                    </ul>
                </div>
            </section>

            <section v-if="history && history.comparison.columns.length" ref="resultsEl" class="scroll-mt-4 space-y-3">
                <div>
                    <h2 class="text-lg font-semibold">Side-by-side timeline</h2>
                    <p class="text-sm text-muted-foreground">
                        Each value is shown as its lab reported it, in that lab's unit, and flagged against that lab's own range.
                    </p>
                </div>

                <div class="flex flex-wrap items-center justify-between gap-3">
                    <div class="flex gap-1 rounded-lg bg-muted/60 p-1 text-sm" role="tablist" aria-label="Results view">
                        <button
                            type="button"
                            role="tab"
                            :aria-selected="view === 'table'"
                            class="rounded-md px-3 py-1 focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                            :class="view === 'table' ? 'bg-background font-medium shadow-sm' : 'text-muted-foreground hover:text-foreground'"
                            @click="view = 'table'"
                        >
                            Table view
                        </button>
                        <button
                            type="button"
                            role="tab"
                            :aria-selected="view === 'trends'"
                            class="rounded-md px-3 py-1 focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                            :class="view === 'trends' ? 'bg-background font-medium shadow-sm' : 'text-muted-foreground hover:text-foreground'"
                            @click="view = 'trends'"
                        >
                            Trend graphs
                        </button>
                    </div>
                    <div class="flex flex-wrap items-center gap-4 text-sm">
                        <label class="flex cursor-pointer items-center gap-2">
                            <input
                                type="checkbox"
                                class="size-4 accent-[#d98862]"
                                :checked="mode === 'outside'"
                                @change="mode = mode === 'outside' ? 'all' : 'outside'"
                            />
                            Show out-of-range only
                        </label>
                        <Button v-if="view === 'table'" type="button" variant="outline" size="sm" @click="exportCsv">
                            <Download class="size-3.5" /> Export CSV
                        </Button>
                    </div>
                </div>

                <template v-if="view === 'table' && mode === 'outside'">
                    <p class="text-sm text-muted-foreground">
                        Every result outside its lab's range, from all your labs and reports together.
                    </p>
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
                                        <span
                                            class="inline-flex rounded-md px-1.5 py-0.5 text-[11px] font-medium"
                                            :class="item.flag === 'high'
                                                ? 'bg-amber-100 text-amber-900 dark:bg-amber-500/20 dark:text-amber-200'
                                                : 'bg-rose-100 text-rose-800 dark:bg-rose-500/20 dark:text-rose-200'"
                                        >
                                            {{ item.flag === 'high' ? '▲' : '▼' }} {{ item.flag_label }}
                                        </span>
                                    </td>
                                    <td class="px-3 py-2 whitespace-nowrap">{{ item.source }}</td>
                                    <td class="px-3 py-2 whitespace-nowrap">
                                        <Link :href="show(item.reportId)" class="underline-offset-4 hover:underline">{{ item.date_label }}</Link>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </template>

                <template v-else-if="view === 'table'">
                    <p v-if="tableGroups.length === 0" class="rounded-xl border bg-background p-6 text-center text-sm text-muted-foreground">
                        No results match{{ query || mode !== 'all' || lab ? ' these filters' : '' }}.
                    </p>
                    <div v-else class="overflow-x-auto rounded-xl border bg-background">
                        <table class="w-full text-left text-sm">
                            <thead class="border-b bg-muted/40">
                                <tr>
                                    <th scope="col" class="sticky left-0 min-w-48 bg-muted px-3 py-2 font-medium">Biomarker</th>
                                    <th v-for="{ column } in columns" :key="column.id" scope="col" class="min-w-36 px-3 py-2 align-bottom font-medium">
                                        <Link :href="show(column.id)" class="underline-offset-4 hover:underline">{{ column.date_label }}</Link>
                                        <div class="text-xs font-normal text-muted-foreground">{{ column.source }}</div>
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
                                                :class="cell.flag === 'high'
                                                    ? 'bg-amber-100 text-amber-900 dark:bg-amber-500/20 dark:text-amber-200'
                                                    : 'bg-rose-100 text-rose-800 dark:bg-rose-500/20 dark:text-rose-200'"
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
                        The {{ history.comparison.hidden }} oldest reports are listed under their lab below.
                    </p>
                </template>

                <div v-else class="space-y-8">
                    <p v-if="visibleGroups.length === 0" class="rounded-xl border bg-background p-6 text-center text-sm text-muted-foreground">
                        No results match these filters.
                    </p>
                <section
                    v-for="(group, groupIndex) in visibleGroups"
                    :key="group.category"
                    class="space-y-3"
                >
                    <h2 class="flex items-center gap-2 text-base font-semibold">
                        <BadgeStatusPill :tone="toneAt(groupIndex)">{{
                            group.markers.length
                        }}</BadgeStatusPill>
                        {{ group.label }}
                    </h2>

                    <div class="grid gap-card-gap sm:grid-cols-2 lg:grid-cols-3">
                        <article
                            v-for="marker in group.markers"
                            :key="marker.id"
                            class="rounded-card bg-surface p-card shadow-soft"
                            :class="{ 'sm:col-span-2 lg:col-span-3': open === marker.id }"
                        >
                            <button
                                type="button"
                                class="block w-full space-y-3 text-left focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                                :aria-expanded="open === marker.id"
                                @click="open = open === marker.id ? null : marker.id"
                            >
                                <span class="flex items-start justify-between gap-2">
                                    <span class="font-medium">{{ marker.name }}</span>
                                    <span
                                        v-if="marker.latest.flag"
                                        class="shrink-0 rounded-pill px-2.5 py-0.5 text-xs font-medium"
                                        :class="
                                            marker.latest.flag === 'normal'
                                                ? 'bg-accent-lime-soft text-accent-lime-ink'
                                                : 'bg-accent-yellow-soft text-accent-yellow-ink'
                                        "
                                    >
                                        {{ flagText[marker.latest.flag] }}
                                    </span>
                                </span>
                                <span class="block text-3xl leading-none font-semibold">
                                    {{ marker.latest.value }}
                                    <span class="text-sm font-normal text-ink-muted">{{
                                        marker.latest.unit
                                    }}</span>
                                </span>
                                <RangeBar
                                    :value="marker.latest.number"
                                    :low="marker.latest.reference_low"
                                    :high="marker.latest.reference_high"
                                    :flag="marker.latest.flag"
                                />
                                <span class="block text-xs text-ink-muted">
                                    {{ marker.latest.date_label }}
                                    <template v-if="marker.latest.updated">
                                        · updated
                                    </template>
                                    · {{ open === marker.id ? 'Hide' : 'Show' }} history
                                </span>
                            </button>

                            <div v-if="open === marker.id" class="mt-4 space-y-6">
                                <div
                                    v-for="series in marker.series"
                                    :key="series.unit"
                                    class="space-y-3"
                                >
                                    <p
                                        v-if="marker.series.length > 1"
                                        class="text-xs text-muted-foreground"
                                    >
                                        Results reported in {{ series.unit }}. Results
                                        in other units are shown separately and never
                                        converted.
                                    </p>
                                    <TrendChart
                                        :name="marker.name"
                                        :unit="series.unit"
                                        :points="series.points"
                                    />
                                    <table class="w-full text-left text-sm">
                                        <caption class="sr-only">
                                            {{
                                                marker.name
                                            }}
                                            results in
                                            {{
                                                series.unit
                                            }}
                                        </caption>
                                        <thead class="text-xs text-muted-foreground">
                                            <tr>
                                                <th class="py-1 font-normal">Date</th>
                                                <th class="py-1 font-normal">Result</th>
                                                <th class="py-1 font-normal">
                                                    Lab range
                                                </th>
                                                <th class="py-1 font-normal">Flag</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <tr
                                                v-for="point in [
                                                    ...series.points,
                                                ].reverse()"
                                                :key="point.report_id"
                                                class="border-t"
                                            >
                                                <td class="py-1">
                                                    <Link
                                                        :href="show(point.report_id)"
                                                        class="underline-offset-4 hover:underline"
                                                    >
                                                        {{ point.date_label }}
                                                    </Link>
                                                </td>
                                                <td class="py-1">
                                                    {{ point.value }} {{ point.unit }}
                                                    <span
                                                        v-if="point.updated"
                                                        class="text-xs text-muted-foreground"
                                                    >
                                                        (updated)
                                                    </span>
                                                </td>
                                                <td class="py-1">
                                                    <template
                                                        v-if="
                                                            point.reference_low !==
                                                                null ||
                                                            point.reference_high !==
                                                                null
                                                        "
                                                    >
                                                        {{
                                                            point.reference_low ?? '…'
                                                        }}–{{
                                                            point.reference_high ?? '…'
                                                        }}
                                                    </template>
                                                    <template v-else>—</template>
                                                </td>
                                                <td class="py-1">
                                                    <FlagBadge
                                                        :flag="point.flag"
                                                        :label="point.flag_label"
                                                    />
                                                </td>
                                            </tr>
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                        </article>
                    </div>
                </section>
                </div>
            </section>
        </div>
    </div>
</template>
