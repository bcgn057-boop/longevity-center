<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { ChevronRight } from '@lucide/vue';
import { computed, nextTick, ref } from 'vue';
import FlagBadge from '@/components/labs/FlagBadge.vue';
import LabHistory from '@/components/labs/LabHistory.vue';
import RangeBar from '@/components/labs/RangeBar.vue';
import TrendChart from '@/components/labs/TrendChart.vue';
import BadgeStatusPill from '@/components/ui/intelly/BadgeStatusPill.vue';
import DashboardStatCard from '@/components/ui/intelly/DashboardStatCard.vue';
import { Button } from '@/components/ui/button';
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
const inRange = computed(
    () =>
        markers.value.filter((marker) => marker.latest.flag === 'normal')
            .length,
);

const categoryTones = ['yellow', 'pink', 'lime', 'blue'] as const;
const toneAt = (index: number) => categoryTones[index % categoryTones.length];

// Results stay hidden until a card is clicked; clicking it again hides them.
type Filter = 'outside' | 'in';
const filter = ref<Filter | null>(null);
const resultsEl = ref<HTMLElement | null>(null);
const reportsEl = ref<HTMLElement | null>(null);
const reportsOpen = ref(false);

const isOutside = (flag: string | null) => flag === 'low' || flag === 'high';

const visibleGroups = computed(() =>
    filter.value === null
        ? []
        : props.groups
              .map((group) => ({
                  ...group,
                  markers: group.markers.filter((marker) =>
                      filter.value === 'outside'
                          ? isOutside(marker.latest.flag)
                          : marker.latest.flag === 'normal',
                  ),
              }))
              .filter((group) => group.markers.length),
);

// Reports grouped by the lab they came from, newest lab activity first.
const reportsByLab = computed(() => {
    const labs = new Map<string, PatientReportSummary[]>();

    for (const report of props.reports) {
        labs.set(report.source, [...(labs.get(report.source) ?? []), report]);
    }

    return [...labs.entries()];
});

async function pick(next: Filter): Promise<void> {
    filter.value = filter.value === next ? null : next;

    if (filter.value === null) {
        return;
    }

    await nextTick();
    resultsEl.value?.scrollIntoView({ behavior: 'smooth', block: 'start' });
}

async function showReports(): Promise<void> {
    reportsOpen.value = true;
    await nextTick();
    reportsEl.value?.scrollIntoView({ behavior: 'smooth', block: 'start' });
}

const flagText = { low: 'Below range', high: 'Above range', normal: 'In range' };
</script>

<template>
    <Head title="My results" />

    <div class="flex h-full max-w-5xl flex-1 flex-col gap-8 p-4">
        <div>
            <h1 class="text-xl font-semibold">My results</h1>
            <p class="text-sm text-muted-foreground">
                Results appear here once your clinician has reviewed them. Flags
                compare each value with the range printed by the lab and are not
                a diagnosis. Please talk to your clinician about what your
                results mean for you.
            </p>
        </div>

        <p v-if="!linked" class="text-sm text-muted-foreground">
            Your account is not linked to a patient record yet. Please contact
            the clinic.
        </p>

        <p
            v-else-if="groups.length === 0"
            class="text-sm text-muted-foreground"
        >
            You have no released results yet.
        </p>

        <div v-if="markers.length" class="grid gap-card-gap sm:grid-cols-3">
            <button
                type="button"
                class="rounded-card text-left transition hover:-translate-y-0.5 focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none motion-reduce:transition-none"
                @click="showReports"
            >
                <DashboardStatCard
                    title="Biomarkers tracked"
                    tone="blue"
                    :metric="markers.length"
                    :metric-label="`across ${reports.length} ${reports.length === 1 ? 'report' : 'reports'}`"
                    class="h-full"
                >
                    <p class="text-xs opacity-80">See your reports ↓</p>
                </DashboardStatCard>
            </button>
            <button
                type="button"
                class="rounded-card text-left transition hover:-translate-y-0.5 focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none motion-reduce:transition-none"
                :aria-pressed="filter === 'in'"
                @click="pick('in')"
            >
                <DashboardStatCard
                    title="Within lab range"
                    tone="lime"
                    :metric="inRange"
                    metric-label="latest values"
                    class="h-full"
                    :class="filter === 'in' && 'ring-2 ring-ink'"
                >
                    <p class="text-xs opacity-80">
                        {{ filter === 'in' ? 'Click to hide ↑' : 'Show these ↓' }}
                    </p>
                </DashboardStatCard>
            </button>
            <button
                type="button"
                class="rounded-card text-left transition hover:-translate-y-0.5 focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none motion-reduce:transition-none"
                :aria-pressed="filter === 'outside'"
                @click="pick('outside')"
            >
                <DashboardStatCard
                    title="Worth discussing"
                    tone="yellow"
                    :metric="outside"
                    metric-label="outside the lab range"
                    class="h-full"
                    :class="filter === 'outside' && 'ring-2 ring-ink'"
                >
                    <p class="text-xs opacity-80">
                        {{ filter === 'outside' ? 'Click to hide ↑' : 'Show these ↓' }}
                    </p>
                </DashboardStatCard>
            </button>
        </div>

        <div ref="resultsEl" class="scroll-mt-4 space-y-8">
            <p
                v-if="filter !== null"
                class="flex flex-wrap items-center gap-3 text-sm"
            >
                Showing
                {{
                    filter === 'outside'
                        ? 'results outside the lab range'
                        : 'results within the lab range'
                }}.
                <Button variant="outline" size="sm" @click="filter = null">
                    Hide results
                </Button>
            </p>
            <p
                v-if="filter !== null && visibleGroups.length === 0"
                class="text-sm text-muted-foreground"
            >
                None of your latest results are in this group.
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

        <section
            v-if="history && history.timeline.length"
            class="space-y-4 border-t pt-6"
        >
            <div>
                <h2 class="text-lg font-semibold">All your labs together</h2>
                <p class="text-sm text-muted-foreground">
                    Your released reports from every lab the clinic works with,
                    in one place.
                </p>
            </div>
            <LabHistory :history="history" :report-href="(id) => show(id)" />
        </section>

        <section
            v-if="reports.length"
            id="reports"
            ref="reportsEl"
            class="scroll-mt-4 space-y-3"
        >
            <h2 class="text-base font-semibold">Reports by lab</h2>
            <details
                v-for="[lab, labReports] in reportsByLab"
                :key="lab"
                class="group rounded-card bg-surface shadow-soft"
                :open="reportsOpen || reportsByLab.length === 1"
            >
                <summary
                    class="flex cursor-pointer list-none items-center gap-3 px-card py-3"
                >
                    <ChevronRight
                        class="size-4 shrink-0 text-ink-muted transition-transform group-open:rotate-90"
                        aria-hidden="true"
                    />
                    <span class="font-medium">{{ lab }}</span>
                    <BadgeStatusPill tone="blue" size="sm" class="ml-auto">
                        {{ labReports.length }}
                        {{ labReports.length === 1 ? 'report' : 'reports' }}
                    </BadgeStatusPill>
                </summary>
                <ul class="divide-y border-t text-sm">
                    <li
                        v-for="report in labReports"
                        :key="report.id"
                        class="flex flex-wrap items-center justify-between gap-3 px-card py-2"
                    >
                        <span>Collected {{ report.collected }}</span>
                        <Button variant="outline" size="sm" as-child>
                            <Link :href="show(report.id)">View report</Link>
                        </Button>
                    </li>
                </ul>
            </details>
        </section>
    </div>
</template>
