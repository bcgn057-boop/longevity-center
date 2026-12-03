<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';
import { Download, FileText, FlaskConical, Info } from '@lucide/vue';
import { computed, ref } from 'vue';
import InputError from '@/components/InputError.vue';
import CorrectResultDialog from '@/components/labs/CorrectResultDialog.vue';
import FlagBadge from '@/components/labs/FlagBadge.vue';
import ResultRowsEditor from '@/components/labs/ResultRowsEditor.vue';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import { emptyResultRow } from '@/lib/labs';
import { index, release } from '@/routes/labs';
import { store as storeResults } from '@/routes/labs/results';
import { show as showPatient } from '@/routes/patients';
import type { BiomarkerGroup, LabReport, ResultRow } from '@/types';

const props = defineProps<{
    report: LabReport;
    catalog: BiomarkerGroup[];
    can: {
        addResults: boolean;
        correct: boolean;
        release: boolean;
        viewPatient: boolean;
    };
}>();

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Lab results', href: index() }],
    },
});

const openHistory = ref<number | null>(null);

const addForm = useForm<{ results: ResultRow[] }>({
    results: [emptyResultRow()],
});
const releaseForm = useForm({});

const existing = props.report.groups.flatMap((group) =>
    group.results.map((result) => result.biomarker.id),
);

function addResults(): void {
    addForm.post(storeResults(props.report.id).url, {
        preserveScroll: true,
        onSuccess: () => addForm.reset(),
    });
}

function formatSize(bytes: number): string {
    return bytes >= 1024 * 1024
        ? `${(bytes / (1024 * 1024)).toFixed(1)} MB`
        : `${Math.max(1, Math.round(bytes / 1024))} KB`;
}

const initials = computed(() =>
    props.report.patient.full_name
        .split(/\s+/)
        .filter(Boolean)
        .slice(0, 2)
        .map((part) => part[0].toUpperCase())
        .join(''),
);

const outsideRange = (flag: string | null) => flag === 'low' || flag === 'high';
const outsideCount = (results: { flag: string | null }[]) => results.filter((item) => outsideRange(item.flag)).length;

// A bar with the lab's range in green and the result marked on it.
type ResultItem = { value: string; reference_low: string | null; reference_high: string | null; flag: string | null };

function meter(result: ResultItem): { low: number; high: number; marker: number; ends: [number, number] } | null {
    const value = Number(result.value);
    const low = result.reference_low === null ? null : Number(result.reference_low);
    const high = result.reference_high === null ? null : Number(result.reference_high);

    if (!Number.isFinite(value) || (low === null && high === null)) {
        return null;
    }

    const from = low ?? Math.min(0, value);
    const to = high ?? (Math.max(value, from) * 1.5 || 1);
    const span = Math.max(to - from, Math.abs(to) * 0.1, 1e-6);
    const min = Math.min(value, from) - span * 0.5;
    const max = Math.max(value, to) + span * 0.5;
    const pct = (n: number) => Math.min(100, Math.max(0, ((n - min) / (max - min)) * 100));

    return { low: pct(from), high: pct(to), marker: pct(value), ends: [from, to] };
}

function submitRelease(): void {
    releaseForm.post(release(props.report.id).url, { preserveScroll: true });
}
</script>

<template>
    <Head title="Lab report" />

    <div class="flex h-full max-w-6xl flex-1 flex-col gap-6 p-4">
        <div class="flex flex-wrap items-start justify-between gap-2">
            <h1 class="text-2xl font-semibold tracking-tight">Lab report: {{ report.collected }}</h1>

            <Dialog v-if="can.release">
                <DialogTrigger as-child>
                    <Button>Release to patient</Button>
                </DialogTrigger>
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>Release this report?</DialogTitle>
                        <DialogDescription>
                            The patient will be able to see these results. After
                            release, results can only be corrected by a doctor
                            or practitioner, and every correction is kept in the
                            history.
                        </DialogDescription>
                    </DialogHeader>
                    <InputError :message="(releaseForm.errors as Record<string, string>).release" />
                    <DialogFooter class="gap-2">
                        <DialogClose as-child>
                            <Button variant="secondary">Not yet</Button>
                        </DialogClose>
                        <Button :disabled="releaseForm.processing" @click="submitRelease">Release</Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>
        </div>

        <div class="grid gap-5 rounded-xl border bg-card p-5 shadow-xs lg:grid-cols-[1fr_1fr_auto] lg:items-center">
            <div class="flex items-center gap-4">
                <span class="flex size-14 shrink-0 items-center justify-center rounded-full bg-[#fbeee6] text-lg font-semibold text-[#8a4a2b] dark:bg-[#d98862]/15 dark:text-[#f2b594]">
                    {{ initials }}
                </span>
                <div>
                    <Link
                        v-if="can.viewPatient"
                        :href="showPatient(report.patient.id)"
                        class="text-lg font-semibold underline-offset-4 hover:underline"
                    >
                        {{ report.patient.full_name }}
                    </Link>
                    <div v-else class="text-lg font-semibold">{{ report.patient.full_name }}</div>
                    <div class="font-mono text-sm text-muted-foreground">{{ report.patient.medical_record_number }}</div>
                </div>
            </div>

            <div class="space-y-2 lg:border-l lg:pl-5">
                <div class="flex items-center gap-3">
                    <span class="flex size-9 items-center justify-center rounded-lg bg-[#fbeee6] text-[#d98862] dark:bg-[#d98862]/15">
                        <FlaskConical class="size-5" />
                    </span>
                    <div>
                        <div class="font-semibold">{{ report.lab_name ?? report.source }}</div>
                        <div class="text-sm text-muted-foreground">Entered by {{ report.entered_by ?? '—' }}</div>
                    </div>
                </div>
                <div class="flex flex-wrap items-center gap-x-3 gap-y-1 text-sm">
                    <span
                        class="inline-flex items-center gap-1.5 rounded-full px-2.5 py-1 text-xs font-medium"
                        :class="report.status === 'released' ? 'bg-emerald-100 text-emerald-800 dark:bg-emerald-950 dark:text-emerald-300' : 'bg-[#fbeee6] text-[#8a4a2b] dark:bg-[#d98862]/15 dark:text-[#f2b594]'"
                    >
                        <span class="size-1.5 rounded-full" :class="report.status === 'released' ? 'bg-emerald-500' : 'bg-[#d98862]'" />
                        {{ report.status_label }}
                    </span>
                    <span v-if="report.reviewed_by" class="text-muted-foreground">
                        Released by {{ report.reviewed_by }} on {{ report.reviewed_at }}
                    </span>
                </div>
            </div>

            <a
                v-if="report.attachment"
                :href="report.attachment.url"
                download
                class="flex items-center gap-3 rounded-lg border p-3 text-sm hover:bg-accent focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
            >
                <span class="flex size-10 items-center justify-center rounded-md bg-[#fbeee6] text-[#d98862] dark:bg-[#d98862]/15">
                    <FileText class="size-5" aria-hidden="true" />
                </span>
                <span class="min-w-0">
                    <span class="block font-medium">Download report</span>
                    <span class="block max-w-52 truncate text-xs text-muted-foreground">
                        {{ report.attachment.name }} · {{ formatSize(report.attachment.size) }}
                    </span>
                </span>
                <Download class="ml-2 size-4 text-muted-foreground" aria-hidden="true" />
            </a>
        </div>

        <p v-if="report.notes" class="rounded-lg border bg-muted/30 px-4 py-3 text-sm whitespace-pre-line">
            <span class="text-muted-foreground">Notes:</span> {{ report.notes }}
        </p>

        <p
            v-if="report.groups.length === 0"
            class="text-sm text-muted-foreground"
        >
            No results yet.
        </p>

        <section
            v-for="group in report.groups"
            :key="group.category"
            class="space-y-4 rounded-xl border bg-card p-5 shadow-xs"
        >
            <div class="flex flex-wrap items-center justify-between gap-2">
                <h2 class="flex items-center gap-2 text-lg font-semibold">
                    <span class="flex size-8 items-center justify-center rounded-lg bg-[#fbeee6] text-[#d98862] dark:bg-[#d98862]/15">
                        <FlaskConical class="size-4" />
                    </span>
                    {{ group.label }}
                </h2>
                <span class="rounded-full bg-[#fbeee6] px-3 py-1 text-xs font-medium text-[#8a4a2b] dark:bg-[#d98862]/15 dark:text-[#f2b594]">
                    {{ group.results.length }} {{ group.results.length === 1 ? 'biomarker' : 'biomarkers' }} tested ·
                    {{ outsideCount(group.results) }} outside range
                </span>
            </div>

            <div class="overflow-x-auto rounded-lg border">
                <table class="w-full min-w-[48rem] text-left text-sm">
                    <thead class="border-b bg-muted/40">
                        <tr>
                            <th class="px-4 py-3 font-medium">Biomarker</th>
                            <th class="px-4 py-3 font-medium">Result</th>
                            <th class="px-4 py-3 font-medium">Lab reference range</th>
                            <th class="px-4 py-3 font-medium">Flag</th>
                            <th class="px-4 py-3 font-medium">Reference meter</th>
                            <th class="px-4 py-3 font-medium">Comment / actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <template v-for="result in group.results" :key="result.id">
                            <tr class="border-b align-middle last:border-0">
                                <td class="px-4 py-3">
                                    <div class="font-medium">{{ result.biomarker.name }}</div>
                                    <span class="mt-1 inline-block rounded-full border px-2 py-0.5 text-[11px] text-muted-foreground">{{ group.label }}</span>
                                </td>
                                <td class="px-4 py-3 text-base font-semibold whitespace-nowrap">
                                    {{ result.value }}
                                    <span class="text-sm font-normal text-muted-foreground">{{ result.unit }}</span>
                                </td>
                                <td class="px-4 py-3 whitespace-nowrap text-muted-foreground">
                                    {{ result.range ? `${result.range} ${result.unit}` : '—' }}
                                </td>
                                <td class="px-4 py-3">
                                    <FlagBadge :flag="result.flag" :label="result.flag_label" />
                                </td>
                                <td class="px-4 py-3">
                                    <div v-if="meter(result)" class="w-36 pt-5" :title="`${result.value} ${result.unit}`">
                                        <div class="relative h-2 rounded-full bg-muted">
                                            <div
                                                class="absolute inset-y-0 rounded-full bg-emerald-400/80"
                                                :style="{ left: `${meter(result)!.low}%`, width: `${meter(result)!.high - meter(result)!.low}%` }"
                                            />
                                            <div
                                                class="absolute top-1/2 -translate-x-1/2 -translate-y-1/2"
                                                :style="{ left: `${meter(result)!.marker}%` }"
                                            >
                                                <span
                                                    class="absolute bottom-3 left-1/2 -translate-x-1/2 rounded px-1.5 py-0.5 text-[11px] font-semibold text-white"
                                                    :class="outsideRange(result.flag) ? 'bg-[#d98862]' : 'bg-emerald-600'"
                                                >
                                                    {{ result.value }}
                                                </span>
                                                <span class="block size-3.5 rounded-full border-2 border-white shadow" :class="outsideRange(result.flag) ? 'bg-[#d98862]' : 'bg-emerald-600'" />
                                            </div>
                                        </div>
                                    </div>
                                    <span v-else class="text-xs text-muted-foreground">—</span>
                                </td>
                                <td class="px-4 py-3">
                                    <div v-if="result.comment" class="mb-1 text-muted-foreground">{{ result.comment }}</div>
                                    <div class="flex flex-wrap items-center gap-1">
                                        <CorrectResultDialog v-if="can.correct" :result="result" />
                                        <Button
                                            v-if="result.history.length"
                                            variant="ghost"
                                            size="sm"
                                            @click="openHistory = openHistory === result.id ? null : result.id"
                                        >
                                            History ({{ result.history.length }})
                                        </Button>
                                    </div>
                                </td>
                            </tr>
                            <tr v-if="openHistory === result.id" class="border-b bg-muted/30">
                                <td colspan="6" class="px-4 py-3">
                                    <ul class="space-y-1 text-xs">
                                        <li>
                                            <span class="font-medium">Current:</span>
                                            {{ result.value }} {{ result.unit }}, entered by
                                            {{ result.entered_by ?? '—' }} on {{ result.entered_at }}. Reason:
                                            {{ result.correction_reason }}
                                        </li>
                                        <li v-for="version in result.history" :key="version.id">
                                            <span class="text-muted-foreground line-through">{{ version.value }} {{ version.unit }}</span>
                                            entered by {{ version.entered_by ?? '—' }} on {{ version.entered_at }}
                                            <span v-if="version.correction_reason">(reason: {{ version.correction_reason }})</span>
                                        </li>
                                    </ul>
                                </td>
                            </tr>
                        </template>
                    </tbody>
                </table>
            </div>
        </section>

        <section v-if="can.addResults" class="space-y-3">
            <h2 class="text-base font-medium">Add results</h2>
            <p class="text-sm text-muted-foreground">
                Enter values exactly as the lab reported them, e.g. 5.4 or &lt;0.5. Units are never converted.
            </p>
            <ResultRowsEditor
                v-model="addForm.results"
                :catalog="catalog"
                :errors="addForm.errors as Record<string, string | undefined>"
                :exclude="existing"
            />
            <Button :disabled="addForm.processing" @click="addResults">
                Add results
            </Button>
        </section>

        <p class="flex items-start gap-2 rounded-lg border bg-muted/30 px-4 py-3 text-sm text-muted-foreground">
            <Info class="mt-0.5 size-4 shrink-0" aria-hidden="true" />
            Flags compare each value with the range printed on the lab's report.
            They are not a clinical interpretation.
        </p>
    </div>
</template>
