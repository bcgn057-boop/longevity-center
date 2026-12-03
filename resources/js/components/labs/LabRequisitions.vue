<script setup lang="ts">
import { Link, useForm } from '@inertiajs/vue3';
import { Clock, Search } from '@lucide/vue';
import { computed, ref, watch } from 'vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { cancel } from '@/routes/lab-requisitions';
import { show as showReport } from '@/routes/labs';
import { store } from '@/routes/patients/lab-requisitions';
import type { LabPartnerOption, LabRequisitionRow } from '@/types';

const props = defineProps<{
    patientId: number;
    requisitions: LabRequisitionRow[];
    labPartners: LabPartnerOption[];
    canOrder: boolean;
    // Which part to show: the list, the order form, or both.
    show?: 'list' | 'order' | 'both';
}>();

const selectClass =
    'h-9 w-full rounded-md border border-input bg-transparent px-3 text-sm shadow-xs dark:bg-input/30';
const textareaClass =
    'w-full min-w-0 rounded-md border border-input bg-transparent px-3 py-2 text-base shadow-xs outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50 md:text-sm dark:bg-input/30';

const form = useForm<{
    lab_partner_id: string;
    tests: string[];
    instructions: string;
}>({ lab_partner_id: '', tests: [], instructions: '' });

const partner = computed(() =>
    props.labPartners.find((p) => p.id.toString() === form.lab_partner_id),
);

// Tests belong to one lab: changing lab clears the choice.
watch(
    () => form.lab_partner_id,
    () => {
        form.tests = [];
    },
);

const cancelForm = useForm({});

const tab = ref<'all' | 'ordered' | 'reported' | 'cancelled'>('all');
const query = ref('');

const tabs = [
    { key: 'all' as const, label: 'All' },
    { key: 'ordered' as const, label: 'Ordered' },
    { key: 'reported' as const, label: 'Reported' },
    { key: 'cancelled' as const, label: 'Cancelled' },
];
const count = (status: string) => (status === 'all' ? props.requisitions.length : props.requisitions.filter((item) => item.status === status).length);

const visible = computed(() => {
    const needle = query.value.trim().toLowerCase();

    return props.requisitions.filter(
        (item) =>
            (tab.value === 'all' || item.status === tab.value) &&
            (!needle || [item.lab_partner.name, item.ordered_by ?? '', item.instructions ?? '', ...item.tests].join(' ').toLowerCase().includes(needle)),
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

function submit(): void {
    form.post(store(props.patientId).url, {
        preserveScroll: true,
        onSuccess: () => form.reset(),
    });
}
</script>

<template>
    <section class="space-y-4">
        <div>
            <h2 class="text-base font-medium">
                {{ show === 'order' ? 'Order tests' : 'Lab requisitions' }}
            </h2>
            <p class="text-sm text-muted-foreground">
                Tests ordered for this patient, grouped by lab. Each partner lab
                only sees the requisitions sent to it, and the patient on them.
            </p>
        </div>

        <template v-if="(show ?? 'both') !== 'order'">
            <p v-if="requisitions.length === 0" class="rounded-lg border border-dashed p-8 text-center text-sm text-muted-foreground">
                No requisitions yet.
            </p>

            <template v-else>
                <div class="relative">
                    <Search class="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground" />
                    <input
                        v-model="query"
                        type="search"
                        placeholder="Search by lab, test or doctor…"
                        aria-label="Search requisitions"
                        class="h-9 w-full rounded-md border border-input bg-transparent pr-3 pl-9 text-sm shadow-xs outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50"
                    />
                </div>

                <div class="inline-flex flex-wrap gap-1 rounded-lg bg-muted/60 p-1 text-sm" role="tablist" aria-label="Status">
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

                <p v-if="groups.length === 0" class="rounded-lg border border-dashed p-6 text-center text-sm text-muted-foreground">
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
                    <h3 class="flex items-center gap-2 text-base font-semibold">
                    {{ name }}
                    <span class="rounded-full bg-muted px-2 py-0.5 text-xs font-medium text-muted-foreground">{{ items.length }}</span>
                </h3>

                    <article v-for="item in items" :key="item.id" class="flex flex-wrap items-center gap-3 rounded-xl border bg-card px-4 py-3 shadow-xs">
                        <span class="flex size-10 shrink-0 items-center justify-center rounded-lg bg-[#fbeee6] text-sm font-semibold text-[#8a4a2b] dark:bg-[#d98862]/15 dark:text-[#f2b594]">
                            {{ initials(name) }}
                        </span>

                        <div class="min-w-0 flex-1 text-sm">
                            <div class="font-medium">{{ item.tests.join(', ') }}</div>
                            <div v-if="item.instructions" class="text-muted-foreground">{{ item.instructions }}</div>
                            <div class="mt-0.5 flex items-center gap-1 text-xs text-muted-foreground">
                                <Clock class="size-3.5" /> Ordered {{ item.ordered_at }}<template v-if="item.ordered_by"> · {{ item.ordered_by }}</template>
                            </div>
                        </div>

                        <span class="inline-flex items-center gap-1.5 rounded-full px-2.5 py-1 text-xs font-medium" :class="pill[item.status]">
                            <span class="size-1.5 rounded-full" :class="dot[item.status]" /> {{ item.status_label }}
                        </span>

                        <div class="flex items-center gap-2">
                            <Button v-if="item.status === 'reported' && item.report_id" size="sm" variant="outline" as-child>
                                <Link :href="showReport(item.report_id)">View report</Link>
                            </Button>
                            <Button
                                v-if="canOrder && item.status === 'ordered'"
                                size="sm"
                                variant="outline"
                                class="text-red-600 hover:text-red-700"
                                :disabled="cancelForm.processing"
                                @click="cancelForm.post(cancel(item.id).url, { preserveScroll: true })"
                            >
                                Cancel
                            </Button>
                        </div>
                    </article>
                </section>
            </template>
        </template>

        <form
            v-if="canOrder && (show ?? 'both') !== 'list'"
            class="space-y-3 rounded-lg border p-4"
            @submit.prevent="submit"
        >
            <h3 class="text-sm font-medium">Order tests</h3>
            <div class="grid gap-2">
                <Label for="requisition-lab">Lab partner</Label>
                <select
                    id="requisition-lab"
                    v-model="form.lab_partner_id"
                    required
                    :class="selectClass"
                >
                    <option value="" disabled>Choose a lab…</option>
                    <option
                        v-for="option in labPartners"
                        :key="option.id"
                        :value="option.id.toString()"
                    >
                        {{ option.name }}
                    </option>
                </select>
                <InputError :message="form.errors.lab_partner_id" />
            </div>
            <fieldset v-if="partner" class="grid gap-2">
                <legend class="mb-1 text-sm font-medium">Tests</legend>
                <label
                    v-for="test in partner.tests"
                    :key="test.code"
                    class="flex items-center gap-2 text-sm"
                >
                    <input
                        v-model="form.tests"
                        type="checkbox"
                        :value="test.code"
                        class="size-4 accent-primary"
                    />
                    {{ test.label }}
                </label>
                <InputError :message="form.errors.tests" />
            </fieldset>
            <div class="grid gap-2">
                <Label for="requisition-instructions">
                    Instructions for the lab (optional)
                </Label>
                <textarea
                    id="requisition-instructions"
                    v-model="form.instructions"
                    rows="2"
                    maxlength="1000"
                    :class="textareaClass"
                />
                <InputError :message="form.errors.instructions" />
            </div>
            <Button type="submit" :disabled="form.processing || !partner">
                Order tests
            </Button>
        </form>
    </section>
</template>
