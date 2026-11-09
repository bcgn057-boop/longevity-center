<script setup lang="ts">
import { ChevronRight, Paperclip } from '@lucide/vue';
import { index as requisitionsIndex } from '@/routes/lab-requisitions';
import { Head, Link, router } from '@inertiajs/vue3';
import { ref } from 'vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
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

function apply(): void {
    router.get(
        index().url,
        { status: status.value },
        { preserveState: true, preserveScroll: true },
    );
}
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

        <form
            :action="index().url"
            method="get"
            class="flex flex-wrap items-end gap-3"
            @submit.prevent="apply"
        >
            <div class="grid gap-1.5">
                <Label for="status">Status</Label>
                <select
                    id="status"
                    v-model="status"
                    name="status"
                    class="h-9 rounded-md border border-input bg-transparent px-3 text-sm shadow-xs dark:bg-input/30"
                >
                    <option value="all">All reports</option>
                    <option
                        v-for="option in statuses"
                        :key="option.value"
                        :value="option.value"
                    >
                        {{ option.label }}
                    </option>
                </select>
            </div>
            <Button type="submit">Show</Button>
        </form>

        <p
            v-if="patients.data.length === 0"
            class="rounded-xl border px-4 py-6 text-center text-sm text-muted-foreground"
        >
            No reports here.
        </p>

        <details
            v-for="group in patients.data"
            :key="group.patient.id"
            class="group rounded-xl border border-sidebar-border/70"
            :open="patients.data.length === 1"
        >
            <summary
                class="flex cursor-pointer list-none items-center gap-3 px-4 py-3 hover:bg-muted/30"
            >
                <ChevronRight
                    class="size-4 shrink-0 text-muted-foreground transition-transform group-open:rotate-90"
                    aria-hidden="true"
                />
                <span class="font-medium">{{ group.patient.full_name }}</span>
                <span class="font-mono text-xs text-muted-foreground">
                    {{ group.patient.medical_record_number }}
                </span>
                <span class="ml-auto flex items-center gap-2 text-xs">
                    <Badge variant="outline">
                        {{ group.reports.length }}
                        {{ group.reports.length === 1 ? 'report' : 'reports' }}
                    </Badge>
                    <span class="hidden text-muted-foreground sm:inline">
                        Latest {{ group.reports[0]?.collected }}
                    </span>
                </span>
            </summary>

            <div class="overflow-x-auto border-t">
                <table class="w-full text-left text-sm">
                    <thead class="border-b bg-muted/50">
                        <tr>
                            <th class="px-3 py-2 font-medium">Collected</th>
                            <th class="px-3 py-2 font-medium">Lab</th>
                            <th class="px-3 py-2 font-medium">Results</th>
                            <th class="px-3 py-2 font-medium">Status</th>
                            <th class="px-3 py-2 font-medium">Entered by</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="report in group.reports"
                            :key="report.id"
                            class="border-b last:border-0 hover:bg-muted/30"
                        >
                            <td class="px-3 py-2">
                                <Link
                                    :href="show(report.id)"
                                    class="font-medium underline-offset-4 hover:underline"
                                >
                                    {{ report.collected }}
                                </Link>
                            </td>
                            <td class="px-3 py-2">
                                {{ report.source }}
                                <Paperclip
                                    v-if="report.has_attachment"
                                    class="ml-1 inline size-3.5 text-muted-foreground"
                                    aria-label="PDF attached"
                                />
                            </td>
                            <td class="px-3 py-2">{{ report.results_count }}</td>
                            <td class="px-3 py-2">
                                <Badge
                                    :variant="
                                        report.status === 'released'
                                            ? 'secondary'
                                            : 'default'
                                    "
                                >
                                    {{ report.status_label }}
                                </Badge>
                            </td>
                            <td class="px-3 py-2">
                                {{ report.entered_by ?? '—' }}
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </details>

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
    </div>
</template>
