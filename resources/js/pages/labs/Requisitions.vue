<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';
import { Clock, Download, FlaskConical, Search, UserRound } from '@lucide/vue';
import { computed, ref } from 'vue';
import { Button } from '@/components/ui/button';
import { cancel, index } from '@/routes/lab-requisitions';
import { create as enterReport, index as labsIndex, show as showReport } from '@/routes/labs';
import type { LabRequisitionRow } from '@/types';

const props = defineProps<{
    requisitions: LabRequisitionRow[];
    filters: { status: string };
    statuses: { value: string; label: string }[];
    // Set for partner lab users: the lab whose requisitions these are.
    labPartner: string | null;
    can: { enterResults: boolean; cancel: boolean };
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Lab results', href: labsIndex() },
            { title: 'Requisitions', href: index() },
        ],
    },
});

const cancelForm = useForm({});

function cancelRequisition(requisition: LabRequisitionRow): void {
    cancelForm.post(cancel(requisition.id).url, { preserveScroll: true });
}

const tab = ref<'all' | 'ordered' | 'reported' | 'cancelled'>('all');
const query = ref('');
const lab = ref('');

const labs = computed(() => [...new Set(props.requisitions.map((item) => item.lab_partner.name))].sort());
const count = (status: string) => (status === 'all' ? props.requisitions.length : props.requisitions.filter((item) => item.status === status).length);

const tabs = computed(() => [
    { key: 'all' as const, label: 'All' },
    ...props.statuses.map((item) => ({ key: item.value as 'ordered' | 'reported' | 'cancelled', label: item.label })),
]);

const visible = computed(() => {
    const needle = query.value.trim().toLowerCase();

    return props.requisitions.filter(
        (item) =>
            (tab.value === 'all' || item.status === tab.value) &&
            (!lab.value || item.lab_partner.name === lab.value) &&
            (!needle ||
                [item.lab_partner.name, item.patient.full_name, item.patient.medical_record_number, item.ordered_by ?? '', ...item.tests]
                    .join(' ')
                    .toLowerCase()
                    .includes(needle)),
    );
});

// One group per lab, busiest first.
const groups = computed(() => {
    const map = new Map<string, LabRequisitionRow[]>();

    for (const item of visible.value) {
        map.set(item.lab_partner.name, [...(map.get(item.lab_partner.name) ?? []), item]);
    }

    return [...map.entries()].sort((a, b) => b[1].length - a[1].length || a[0].localeCompare(b[0]));
});

// Each lab opens when its heading is clicked; searching opens them all.
const openLabs = ref<string[]>([]);
const isOpen = (name: string) => query.value.trim() !== '' || openLabs.value.includes(name);
const toggleLab = (name: string) =>
    (openLabs.value = openLabs.value.includes(name) ? openLabs.value.filter((item) => item !== name) : [...openLabs.value, name]);

const initials = (name: string) =>
    name
        .split(/\s+/)
        .filter(Boolean)
        .slice(0, 2)
        .map((part) => part[0].toUpperCase())
        .join('');

const pill: Record<string, string> = {
    ordered: 'bg-[#fbeee6] text-[#8a4a2b] dark:bg-[#d98862]/15 dark:text-[#f2b594]',
    reported: 'bg-emerald-100 text-emerald-800 dark:bg-emerald-950 dark:text-emerald-300',
    cancelled: 'bg-muted text-muted-foreground',
};

const dot: Record<string, string> = { ordered: 'bg-[#d98862]', reported: 'bg-emerald-500', cancelled: 'bg-stone-400' };

function exportCsv(): void {
    const quote = (value: string) => `"${value.replace(/"/g, '""')}"`;
    const rows = [
        ['Ordered', 'Lab', 'Tests', 'Patient', 'MRN', 'Ordered by', 'Status'],
        ...visible.value.map((item) => [
            item.ordered_at ?? '',
            item.lab_partner.name,
            item.tests.join('; '),
            item.patient.full_name,
            item.patient.medical_record_number,
            item.ordered_by ?? '',
            item.status_label,
        ]),
    ];
    const link = document.createElement('a');

    link.href = URL.createObjectURL(new Blob([rows.map((row) => row.map(quote).join(',')).join('\n')], { type: 'text/csv' }));
    link.download = 'lab-requisitions.csv';
    link.click();
    URL.revokeObjectURL(link.href);
}
</script>

<template>
    <Head title="Lab requisitions" />

    <div class="flex h-full max-w-5xl flex-1 flex-col gap-5 p-4">
        <div class="flex flex-wrap items-start justify-between gap-3">
            <div>
                <h1 class="text-2xl font-semibold tracking-tight">Lab requisitions</h1>
                <p class="mt-1 text-sm text-muted-foreground">
                    <template v-if="labPartner">
                        Tests ordered from {{ labPartner }}. You only see your own lab's requisitions.
                    </template>
                    <template v-else>Tests ordered from partner labs, grouped by lab. Order new tests from a patient's record.</template>
                </p>
            </div>
            <Button type="button" variant="outline" @click="exportCsv"><Download class="size-4" /> Export CSV</Button>
        </div>

        <div class="flex flex-wrap items-center gap-2">
            <div class="relative min-w-56 flex-1">
                <Search class="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground" />
                <input
                    v-model="query"
                    type="search"
                    placeholder="Search by lab, test, patient or doctor…"
                    aria-label="Search requisitions"
                    class="h-9 w-full rounded-md border border-input bg-transparent pr-3 pl-9 text-sm shadow-xs outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50"
                />
            </div>
            <select
                v-if="labs.length > 1"
                v-model="lab"
                aria-label="Lab"
                class="h-9 rounded-md border border-input bg-transparent px-3 text-sm shadow-xs"
            >
                <option value="">All labs</option>
                <option v-for="name in labs" :key="name" :value="name">{{ name }}</option>
            </select>
        </div>

        <div class="inline-flex w-fit flex-wrap gap-1 rounded-lg bg-muted/60 p-1 text-sm" role="tablist" aria-label="Status">
            <button
                v-for="item in tabs"
                :key="item.key"
                type="button"
                role="tab"
                :aria-selected="tab === item.key"
                class="rounded-md px-3 py-1.5 transition-colors focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                :class="tab === item.key ? 'bg-background font-medium shadow-sm' : 'text-muted-foreground hover:text-foreground'"
                @click="tab = item.key"
            >
                {{ item.label }} ({{ count(item.key) }})
            </button>
        </div>

        <p v-if="groups.length === 0" class="rounded-lg border border-dashed p-8 text-center text-sm text-muted-foreground">
            No requisitions match.
        </p>

        <div class="flex flex-wrap gap-3">
            <button
                v-for="[name, items] in groups"
                :key="name"
                type="button"
                class="flex items-center gap-3 rounded-xl border bg-card px-4 py-3 text-left text-sm shadow-xs transition-colors hover:bg-muted/40 focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                :class="isOpen(name) && 'border-[#d98862] bg-[#fbeee6] dark:bg-[#d98862]/15'"
                :aria-pressed="isOpen(name)"
                @click="toggleLab(name)"
            >
                <span class="flex size-9 shrink-0 items-center justify-center rounded-lg bg-[#fbeee6] text-xs font-semibold text-[#8a4a2b] dark:bg-[#d98862]/15 dark:text-[#f2b594]">{{ initials(name) }}</span>
                <span>
                    <span class="block font-semibold">{{ name }}</span>
                    <span class="block text-xs text-muted-foreground">{{ items.length }} {{ items.length === 1 ? 'requisition' : 'requisitions' }}</span>
                </span>
            </button>
        </div>

        <section v-for="[name, items] in groups" v-show="isOpen(name)" :key="name" class="space-y-2">
            <h2 class="flex items-center gap-2 text-base font-semibold">
            {{ name }}
            <span class="rounded-full bg-muted px-2 py-0.5 text-xs font-medium text-muted-foreground">{{ items.length }}</span>
        </h2>

            <article v-for="item in items" :key="item.id" class="flex flex-wrap items-center gap-3 rounded-xl border bg-card px-4 py-3 shadow-xs">
                <span class="flex size-10 shrink-0 items-center justify-center rounded-lg bg-[#fbeee6] text-sm font-semibold text-[#8a4a2b] dark:bg-[#d98862]/15 dark:text-[#f2b594]">
                    <FlaskConical v-if="!initials(name)" class="size-5" />
                    <template v-else>{{ initials(name) }}</template>
                </span>

                <div class="min-w-0 flex-1">
                    <div class="font-medium">
                        {{ item.tests.join(', ') }}
                        <span v-if="item.instructions" class="font-normal text-muted-foreground">· {{ item.instructions }}</span>
                    </div>
                    <div class="mt-0.5 flex flex-wrap items-center gap-x-3 gap-y-0.5 text-xs text-muted-foreground">
                        <span class="flex items-center gap-1"><UserRound class="size-3.5" /> {{ item.patient.full_name }} · <span class="font-mono">{{ item.patient.medical_record_number }}</span></span>
                        <span class="flex items-center gap-1"><Clock class="size-3.5" /> Ordered {{ item.ordered_at }}<template v-if="item.ordered_by"> · {{ item.ordered_by }}</template></span>
                    </div>
                </div>

                <span class="inline-flex items-center gap-1.5 rounded-full px-2.5 py-1 text-xs font-medium" :class="pill[item.status]">
                    <span class="size-1.5 rounded-full" :class="dot[item.status]" /> {{ item.status_label }}
                </span>

                <div class="flex items-center gap-2">
                    <Button v-if="item.status === 'reported' && item.report_id && can.enterResults" size="sm" variant="outline" as-child>
                        <Link :href="showReport(item.report_id)">View report</Link>
                    </Button>
                    <Button v-if="can.enterResults && item.status === 'ordered'" size="sm" variant="outline" as-child>
                        <Link :href="enterReport({ query: { requisition: item.id } })">Enter results</Link>
                    </Button>
                    <Button
                        v-if="can.cancel && item.status === 'ordered'"
                        size="sm"
                        variant="outline"
                        class="text-red-600 hover:text-red-700"
                        :disabled="cancelForm.processing"
                        @click="cancelRequisition(item)"
                    >
                        Cancel
                    </Button>
                </div>
            </article>
        </section>

        <p class="text-xs text-muted-foreground">Showing {{ visible.length }} of {{ requisitions.length }} requisitions</p>
    </div>
</template>
