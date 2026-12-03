<script setup lang="ts">
import { Building2, Check, Search, ChevronDown, ChevronRight, Clock, Copy, Paperclip, ShieldCheck, Stethoscope } from '@lucide/vue';
import { index as requisitionsIndex } from '@/routes/lab-requisitions';
import { Head, Link, router } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import { Button } from '@/components/ui/button';
import { create, index, show } from '@/routes/labs';
import type {
    LabReportSummary,
    Paginated,
    PatientOption,
    SelectOption,
} from '@/types';

const props = defineProps<{
    patients: Paginated<{
        patient: PatientOption;
        reports: LabReportSummary[];
    }>;
    total_reports: number;
    filters: { status: string };
    statuses: SelectOption[];
}>();

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Lab results', href: index() }],
    },
});

const status = ref(props.filters.status);

// Lab partner and search filters, applied to the patients on this page.
const lab = ref('');
const query = ref('');

const labs = computed(() => [...new Set(props.patients.data.flatMap((group) => group.reports.map((report) => report.source)))].sort());

const visiblePatients = computed(() => {
    const needle = query.value.trim().toLowerCase();

    return props.patients.data
        .map((group) => ({ ...group, reports: group.reports.filter((report) => !lab.value || report.source === lab.value) }))
        .filter(
            (group) =>
                group.reports.length > 0 &&
                (!needle ||
                    `${group.patient.full_name} ${group.patient.medical_record_number ?? ''}`.toLowerCase().includes(needle) ||
                    group.reports.some((report) => `${report.source} ${report.entered_by ?? ''}`.toLowerCase().includes(needle))),
        );
});

function choose(value: string): void {
    status.value = value;
    apply();
}

function apply(): void {
    router.get(
        index().url,
        { status: status.value },
        { preserveState: true, preserveScroll: true },
    );
}

// A patient's reports grouped by the lab they came from, newest first.
function byLab<T extends { source: string }>(reports: T[]): [string, T[]][] {
    const labs = new Map<string, T[]>();

    for (const report of reports) {
        labs.set(report.source, [...(labs.get(report.source) ?? []), report]);
    }

    return [...labs.entries()];
}

const initials = (name: string) =>
    name
        .split(/\s+/)
        .filter(Boolean)
        .slice(0, 2)
        .map((part) => part[0].toUpperCase())
        .join('');

const copied = ref<string | null>(null);

async function copy(mrn: string | null): Promise<void> {
    if (!mrn) {
        return;
    }

    await navigator.clipboard?.writeText(mrn);
    copied.value = mrn;
    setTimeout(() => (copied.value = null), 1500);
}

const open = (id: number) => router.visit(show(id).url);
const byDoctor = (name: string | null) => !!name && /^dr\.?\s/i.test(name);
</script>

<template>
    <Head title="Lab results" />

    <div class="flex h-full flex-1 flex-col gap-4 p-4">
        <div class="flex flex-wrap items-center justify-between gap-4">
            <div>
                <h1 class="text-xl font-semibold">Lab results</h1>
                <p class="text-sm text-muted-foreground">
                    {{ total_reports }} reports across {{ patients.total }} patients.
                    Open a patient to see all their reports. Patients only see
                    a report once a doctor or practitioner releases it.
                </p>
            </div>
            <div class="flex gap-2">
                <Button variant="outline" as-child>
                    <Link :href="requisitionsIndex()">Requisitions</Link>
                </Button>
                <Button as-child>
                    <Link :href="create()">Enter lab report</Link>
                </Button>
            </div>
        </div>

        <div class="space-y-4">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div class="relative w-full sm:w-80">
                    <Search class="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground" />
                    <input
                        v-model="query"
                        type="search"
                        placeholder="Search patient name, MRN, lab or entered by…"
                        aria-label="Search lab results"
                        class="h-9 w-full rounded-md border border-input bg-background pr-3 pl-9 text-sm shadow-xs outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50"
                    />
                </div>
                <div v-if="labs.length" class="flex flex-wrap items-center gap-2 text-sm">
                    <span class="text-[11px] font-medium tracking-wider text-muted-foreground uppercase">Lab partner:</span>
                    <button
                        v-for="name in ['', ...labs]"
                        :key="name || 'all'"
                        type="button"
                        class="rounded-md border px-3 py-1 text-sm transition-colors focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                        :class="lab === name ? 'border-[#d98862] bg-[#d98862] font-medium text-white' : 'bg-background hover:bg-muted'"
                        :aria-pressed="lab === name"
                        @click="lab = name"
                    >
                        {{ name || 'All labs' }}
                    </button>
                </div>
            </div>

            <div class="flex flex-wrap items-center gap-2">
                <div class="inline-flex flex-wrap gap-1 rounded-lg bg-muted/60 p-1 text-sm" role="tablist" aria-label="Report status">
                    <button
                        v-for="option in [{ value: 'all', label: 'All reports' }, ...statuses]"
                        :key="option.value"
                        type="button"
                        role="tab"
                        :aria-selected="status === option.value"
                        class="rounded-md px-3 py-1.5 transition-colors focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                        :class="status === option.value ? 'bg-background font-medium shadow-sm' : 'text-muted-foreground hover:text-foreground'"
                        @click="choose(option.value)"
                    >
                        {{ option.label }}
                    </button>
                </div>
            </div>

            <p
                v-if="visiblePatients.length === 0"
                class="rounded-xl border px-4 py-6 text-center text-sm text-muted-foreground"
            >
                No reports here.
            </p>

            <div v-for="group in visiblePatients" :key="group.patient.id" class="rounded-2xl border border-[#f2d3c1] bg-[#fbeee6]/60 p-4 dark:border-[#5a3a28] dark:bg-[#3a2418]/30">
            <details
                class="group overflow-hidden rounded-xl border border-sidebar-border/70 bg-card shadow-xs"
                :open="visiblePatients.length === 1"
            >
                <summary class="flex cursor-pointer list-none flex-wrap items-center gap-3 px-5 py-3.5 hover:bg-muted/30">
                    <span class="flex size-7 items-center justify-center rounded-md border text-muted-foreground">
                        <ChevronDown class="size-4 transition-transform group-open:rotate-180" aria-hidden="true" />
                    </span>
                    <span class="flex size-9 shrink-0 items-center justify-center rounded-full border border-[#f2d3c1] bg-[#fbeee6] text-xs font-semibold text-[#8a4a2b] dark:border-[#5a3a28] dark:bg-[#d98862]/15 dark:text-[#f2b594]">
                        {{ initials(group.patient.full_name) }}
                    </span>
                    <span class="text-base font-semibold">{{ group.patient.full_name }}</span>
                    <button
                        type="button"
                        class="inline-flex items-center gap-1.5 rounded-md border bg-muted/40 px-2 py-0.5 font-mono text-xs text-muted-foreground hover:bg-muted focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                        :title="copied === group.patient.medical_record_number ? 'Copied' : 'Copy record number'"
                        @click.prevent.stop="copy(group.patient.medical_record_number)"
                    >
                        {{ group.patient.medical_record_number }}
                        <Check v-if="copied === group.patient.medical_record_number" class="size-3 text-emerald-600" aria-hidden="true" />
                        <Copy v-else class="size-3" aria-hidden="true" />
                    </button>
                    <span class="ml-auto flex items-center gap-3 text-xs">
                        <span class="rounded-full border px-2.5 py-0.5 font-medium">
                            {{ group.reports.length }} {{ group.reports.length === 1 ? 'report' : 'reports' }}
                        </span>
                        <span class="hidden text-muted-foreground sm:inline">
                            Latest <span class="text-foreground">{{ group.reports[0]?.collected }}</span>
                        </span>
                    </span>
                </summary>

                <div class="overflow-x-auto border-t">
                    <table class="w-full text-left text-sm">
                        <thead class="border-b bg-muted/40 text-[11px] tracking-wider text-muted-foreground uppercase">
                            <tr>
                                <th class="px-5 py-2.5 font-medium">Collected</th>
                                <th class="px-3 py-2.5 font-medium">Lab</th>
                                <th class="px-3 py-2.5 font-medium">Results</th>
                                <th class="px-3 py-2.5 font-medium">Status</th>
                                <th class="px-3 py-2.5 font-medium">Entered by</th>
                                <th class="w-8 px-3 py-2.5"><span class="sr-only">Open</span></th>
                            </tr>
                        </thead>
                        <tbody v-for="[labName, labReports] in byLab(group.reports)" :key="labName">
                            <tr class="border-y border-[#f2d3c1] bg-[#fbeee6] dark:border-[#5a3a28] dark:bg-[#d98862]/15">
                                <th scope="rowgroup" colspan="6" class="px-5 py-2 text-sm font-semibold text-[#8a4a2b] dark:text-[#f2b594]">
                                    <span class="inline-flex items-center gap-2 border-l-4 border-[#d98862] pl-2.5">
                                        {{ labName }}
                                        <span class="rounded-full bg-white/70 px-2 py-0.5 text-xs font-medium dark:bg-black/20">{{ labReports.length }}</span>
                                    </span>
                                </th>
                            </tr>
                            <tr
                                v-for="report in labReports"
                                :key="report.id"
                                class="group/row cursor-pointer border-b last:border-0 hover:bg-muted/30"
                                @click="open(report.id)"
                            >
                                <td class="px-5 py-3">
                                    <Link :href="show(report.id)" class="underline-offset-4 hover:underline" @click.stop>
                                        {{ report.collected }}
                                    </Link>
                                </td>
                                <td class="px-3 py-3">
                                    <span class="inline-flex items-center gap-2">
                                        {{ report.source }}
                                        <span
                                            v-if="report.has_attachment"
                                            class="inline-flex items-center gap-1 rounded-md border bg-muted/40 px-1.5 py-0.5 text-[10px] font-medium text-muted-foreground"
                                            aria-label="PDF attached"
                                        >
                                            <Paperclip class="size-3" aria-hidden="true" /> PDF
                                        </span>
                                    </span>
                                </td>
                                <td class="px-3 py-3">
                                    <span class="inline-flex min-w-6 justify-center rounded-md bg-muted px-1.5 py-0.5 text-xs font-medium tabular-nums">
                                        {{ report.results_count }}
                                    </span>
                                </td>
                                <td class="px-3 py-3">
                                    <span
                                        class="inline-flex items-center gap-1.5 rounded-full border px-2.5 py-0.5 text-xs font-medium"
                                        :class="report.status === 'released'
                                            ? 'border-emerald-200 bg-emerald-50 text-emerald-700 dark:border-emerald-900 dark:bg-emerald-950 dark:text-emerald-300'
                                            : 'border-[#f2d3c1] bg-[#fbeee6] text-[#8a4a2b] dark:border-[#5a3a28] dark:bg-[#d98862]/15 dark:text-[#f2b594]'"
                                    >
                                        <Clock v-if="report.status !== 'released'" class="size-3" aria-hidden="true" />
                                        <span v-else class="size-1.5 rounded-full bg-emerald-500" />
                                        {{ report.status_label }}
                                    </span>
                                </td>
                                <td class="px-3 py-3">
                                    <span
                                        v-if="report.entered_by"
                                        class="inline-flex items-center gap-1.5 rounded-md border px-2 py-0.5 text-xs font-medium"
                                        :class="byDoctor(report.entered_by)
                                            ? 'border-sky-200 bg-sky-50 text-sky-700 dark:border-sky-900 dark:bg-sky-950 dark:text-sky-300'
                                            : 'bg-muted/40 text-muted-foreground'"
                                    >
                                        <Stethoscope v-if="byDoctor(report.entered_by)" class="size-3" aria-hidden="true" />
                                        <Building2 v-else class="size-3" aria-hidden="true" />
                                        {{ report.entered_by }}
                                    </span>
                                    <span v-else class="text-muted-foreground">—</span>
                                </td>
                                <td class="px-3 py-3 text-muted-foreground">
                                    <ChevronRight class="size-4 transition-transform group-hover/row:translate-x-0.5" aria-hidden="true" />
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </details>
            </div>

            <div v-if="patients.last_page > 1" class="flex justify-end gap-2">
                <Button
                    v-if="patients.prev_page_url"
                    variant="outline"
                    size="sm"
                    as-child
                >
                    <Link :href="patients.prev_page_url" preserve-scroll
                        >Previous</Link
                    >
                </Button>
                <Button
                    v-if="patients.next_page_url"
                    variant="outline"
                    size="sm"
                    as-child
                >
                    <Link :href="patients.next_page_url" preserve-scroll>Next</Link>
                </Button>
            </div>

            <p class="flex items-center gap-2 text-xs text-muted-foreground">
                <ShieldCheck class="size-3.5" aria-hidden="true" />
                Click any report row or attachment badge to inspect structured biomarkers and the original lab PDFs.
            </p>
        </div>
    </div>
</template>
