<script setup lang="ts">
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { Building2, CalendarDays, Clock, EyeOff, FileText, FlaskConical, StickyNote, Tag, UploadCloud, X } from '@lucide/vue';
import { computed, ref, watch } from 'vue';
import InputError from '@/components/InputError.vue';
import ResultRowsEditor from '@/components/labs/ResultRowsEditor.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { emptyResultRow } from '@/lib/labs';
import { create, index, store } from '@/routes/labs';
import { index as requisitionsIndex } from '@/routes/lab-requisitions';
import type {
    BiomarkerGroup,
    LabRequisitionRow,
    PatientOption,
    ResultRow,
} from '@/types';

const props = defineProps<{
    patient: PatientOption | null;
    patientOptions: PatientOption[];
    // The requisition the report answers, when entering against one.
    requisition: LabRequisitionRow | null;
    // A partner lab's open requisitions, to choose from.
    requisitions: LabRequisitionRow[];
    // Partner labs can only report against their own requisitions.
    requiresRequisition: boolean;
    catalog: BiomarkerGroup[];
    timezone: string;
    now: { date: string; time: string };
}>();

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Lab results', href: index() }],
    },
});

const MIN_SEARCH = 2;

const selected = ref<PatientOption | null>(props.patient);
const search = ref('');

const form = useForm<{
    patient_id: number | null;
    lab_requisition_id: number | null;
    collected_date: string;
    collected_time: string;
    lab_name: string;
    notes: string;
    // The lab's original report, sent as multipart form data when present.
    attachment: File | null;
    results: ResultRow[];
}>({
    patient_id: props.patient?.id ?? null,
    lab_requisition_id: props.requisition?.id ?? null,
    collected_date: props.now.date,
    collected_time: '08:00',
    lab_name: '',
    notes: '',
    attachment: null,
    results: [emptyResultRow()],
});

let timer: ReturnType<typeof setTimeout> | undefined;

// Each search is a partial reload of the matching patients only, recorded
// in the audit log like any other patient search.
watch(search, (term) => {
    clearTimeout(timer);

    if (term.trim().length < MIN_SEARCH) {
        return;
    }

    timer = setTimeout(() => {
        router.reload({
            only: ['patientOptions'],
            data: { patient_search: term.trim() },
        });
    }, 300);
});

function choose(patient: PatientOption | null): void {
    selected.value = patient;
    form.patient_id = patient?.id ?? null;
    search.value = '';
}

const MAX_PDF_BYTES = 10 * 1024 * 1024;
const attachmentError = ref<string | null>(null);

const fileInput = ref<HTMLInputElement | null>(null);
const dragging = ref(false);

function chooseAttachment(event: Event): void {
    setAttachment((event.target as HTMLInputElement).files?.[0] ?? null);
}

function dropAttachment(event: DragEvent): void {
    dragging.value = false;
    setAttachment(event.dataTransfer?.files?.[0] ?? null);
}

function clearAttachment(): void {
    setAttachment(null);

    if (fileInput.value) {
        fileInput.value.value = '';
    }
}

const sizeLabel = (bytes: number) =>
    bytes >= 1024 * 1024 ? `${(bytes / (1024 * 1024)).toFixed(1)} MB` : `${Math.max(1, Math.round(bytes / 1024))} KB`;

const initials = (name: string) =>
    name
        .split(/\s+/)
        .filter(Boolean)
        .slice(0, 2)
        .map((part) => part[0].toUpperCase())
        .join('');

const cancelHref = computed(() => (props.requiresRequisition ? requisitionsIndex() : index()));

function setAttachment(file: File | null): void {
    if (file && file.type !== 'application/pdf' && !file.name.toLowerCase().endsWith('.pdf')) {
        attachmentError.value = 'Choose a PDF file.';
        form.attachment = null;

        return;
    }

    // Checked here for a quick answer; the server checks again.
    attachmentError.value =
        file && file.size > MAX_PDF_BYTES
            ? 'The PDF must be 10 MB or smaller.'
            : null;
    form.attachment = file;
}

function submit(): void {
    form.post(store().url, { preserveScroll: true });
}

const errors = (): Record<string, string | undefined> =>
    form.errors as Record<string, string | undefined>;
</script>

<template>
    <Head title="Enter lab report" />

    <form
        class="flex h-full max-w-6xl flex-1 flex-col gap-6 p-4"
        @submit.prevent="submit"
    >
        <div class="flex flex-wrap items-center justify-between gap-2">
            <h1 class="text-2xl font-semibold tracking-tight">Enter lab report</h1>
            <div class="flex gap-2">
                <Button type="button" variant="outline" as-child>
                    <Link :href="cancelHref">Cancel</Link>
                </Button>
                <Button type="submit" :disabled="form.processing || (requiresRequisition && !requisition)">
                    Save &amp; send for review
                </Button>
            </div>
        </div>

        <section v-if="requisition" class="grid gap-4 rounded-xl border bg-card p-5 shadow-xs sm:grid-cols-2">
            <div class="space-y-3">
                <span class="inline-flex items-center gap-1.5 rounded-full bg-[#fbeee6] px-3 py-1 text-xs font-medium text-[#8a4a2b] dark:bg-[#d98862]/15 dark:text-[#f2b594]">
                    <Tag class="size-3.5" /> Requisition #{{ requisition.id }} · {{ requisition.lab_partner.name }}
                </span>
                <div class="flex items-center gap-3">
                    <span class="flex size-11 items-center justify-center rounded-full bg-muted text-sm font-semibold">
                        {{ initials(requisition.patient.full_name) }}
                    </span>
                    <div>
                        <div class="font-semibold">{{ requisition.patient.full_name }}</div>
                        <div class="font-mono text-xs text-muted-foreground">{{ requisition.patient.medical_record_number }}</div>
                    </div>
                </div>
            </div>
            <div class="flex items-center gap-3 sm:justify-self-start">
                <span class="flex size-11 items-center justify-center rounded-lg bg-[#fbeee6] text-[#d98862] dark:bg-[#d98862]/15">
                    <FlaskConical class="size-5" />
                </span>
                <div>
                    <div class="font-semibold">{{ requisition.tests.join(', ') }}</div>
                    <div v-if="requisition.instructions" class="text-sm text-muted-foreground">{{ requisition.instructions }}</div>
                </div>
            </div>
            <InputError :message="form.errors.lab_requisition_id ?? form.errors.patient_id" />
        </section>

        <section v-else-if="requiresRequisition" class="space-y-2">
            <h2 class="text-sm font-medium">Choose a requisition</h2>
            <p
                v-if="requisitions.length === 0"
                class="text-sm text-muted-foreground"
            >
                Your lab has no open requisitions.
            </p>
            <ul v-else class="divide-y rounded-lg border text-sm">
                <li v-for="option in requisitions" :key="option.id">
                    <Link
                        :href="create({ query: { requisition: option.id } })"
                        class="flex flex-wrap justify-between gap-2 px-4 py-2 hover:bg-muted/50"
                    >
                        <span>
                            <span class="font-medium">{{
                                option.patient.full_name
                            }}</span>
                            · {{ option.tests.join(', ') }}
                        </span>
                        <span class="text-muted-foreground">
                            Ordered {{ option.ordered_at }}
                        </span>
                    </Link>
                </li>
            </ul>
            <InputError :message="form.errors.lab_requisition_id" />
            <Link
                :href="requisitionsIndex()"
                class="text-sm underline underline-offset-4"
            >
                All requisitions
            </Link>
        </section>

        <section v-else class="space-y-2">
            <Label for="patient-search">Patient</Label>
            <div v-if="selected" class="flex items-center gap-3 text-sm">
                <span class="font-medium">{{ selected.full_name }}</span>
                <span class="font-mono text-xs text-muted-foreground">
                    {{ selected.medical_record_number }}
                </span>
                <Button
                    type="button"
                    variant="outline"
                    size="sm"
                    @click="choose(null)"
                >
                    Change
                </Button>
            </div>
            <div v-else class="grid gap-2">
                <Input
                    id="patient-search"
                    v-model="search"
                    placeholder="Name or record number"
                    maxlength="100"
                    autocomplete="off"
                    class="w-80"
                />
                <ul
                    v-if="search.trim().length >= MIN_SEARCH"
                    class="w-80 divide-y rounded-md border text-sm"
                >
                    <li
                        v-if="patientOptions.length === 0"
                        class="px-3 py-2 text-muted-foreground"
                    >
                        No matching patients.
                    </li>
                    <li v-for="option in patientOptions" :key="option.id">
                        <button
                            type="button"
                            class="flex w-full justify-between px-3 py-2 text-left hover:bg-muted/50"
                            @click="choose(option)"
                        >
                            <span>{{ option.full_name }}</span>
                            <span
                                class="font-mono text-xs text-muted-foreground"
                            >
                                {{ option.medical_record_number }}
                            </span>
                        </button>
                    </li>
                </ul>
            </div>
            <InputError :message="form.errors.patient_id" />
        </section>

        <section class="grid gap-4 sm:grid-cols-3">
            <div class="grid gap-2">
                <Label for="collected_date">Collected on</Label>
                <div class="relative">
                    <CalendarDays class="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground" />
                    <Input id="collected_date" v-model="form.collected_date" type="date" :max="now.date" required class="pl-9" />
                </div>
                <InputError :message="form.errors.collected_date" />
            </div>
            <div class="grid gap-2">
                <Label for="collected_time">At ({{ timezone }})</Label>
                <div class="relative">
                    <Clock class="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground" />
                    <Input id="collected_time" v-model="form.collected_time" type="time" required class="pl-9" />
                </div>
                <InputError :message="form.errors.collected_time" />
            </div>
            <div class="grid gap-2">
                <Label for="lab_name">Lab (optional)</Label>
                <div class="relative">
                    <Building2 class="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground" />
                    <Input id="lab_name" v-model="form.lab_name" maxlength="120" placeholder="Enter lab name (e.g. Biocogniz)" class="pl-9" />
                </div>
                <InputError :message="form.errors.lab_name" />
            </div>
            <div class="grid gap-2 sm:col-span-3">
                <Label for="notes">Notes (optional)</Label>
                <div class="relative">
                    <StickyNote class="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground" />
                    <Input id="notes" v-model="form.notes" maxlength="2000" placeholder="e.g. Patient was not fasting" class="pl-9" />
                </div>
                <InputError :message="form.errors.notes" />
            </div>
            <div class="grid gap-2 sm:col-span-3">
                <Label for="attachment">Original report (PDF, optional)</Label>
                <input
                    id="attachment"
                    ref="fileInput"
                    type="file"
                    accept=".pdf,application/pdf"
                    class="sr-only"
                    aria-describedby="attachment-help"
                    @change="chooseAttachment"
                />
                <div
                    class="flex items-center gap-4 rounded-xl border-2 border-dashed p-4 transition-colors"
                    :class="dragging ? 'border-[#d98862] bg-[#fbeee6]/60' : 'border-border'"
                    @dragover.prevent="dragging = true"
                    @dragleave="dragging = false"
                    @drop.prevent="dropAttachment"
                >
                    <span class="flex size-11 shrink-0 items-center justify-center rounded-lg bg-[#fbeee6] text-[#d98862] dark:bg-[#d98862]/15">
                        <FileText v-if="form.attachment" class="size-5" />
                        <UploadCloud v-else class="size-5" />
                    </span>
                    <div v-if="form.attachment" class="min-w-0 flex-1 text-sm">
                        <div class="truncate font-medium">{{ form.attachment.name }}</div>
                        <div class="text-xs text-muted-foreground">{{ sizeLabel(form.attachment.size) }}</div>
                    </div>
                    <div v-else class="flex-1 text-sm">
                        <div>
                            Drag &amp; drop PDF here, or
                            <button type="button" class="font-medium text-[#8a4a2b] underline underline-offset-4 dark:text-[#f2b594]" @click="fileInput?.click()">browse files</button>
                        </div>
                        <p id="attachment-help" class="text-xs text-muted-foreground">
                            Up to 10 MB · Stored encrypted and only available to lab staff, doctors and practitioners.
                        </p>
                    </div>
                    <Button v-if="form.attachment" type="button" variant="ghost" size="sm" aria-label="Remove file" @click="clearAttachment">
                        <X class="size-4" />
                    </Button>
                </div>
                <InputError :message="attachmentError ?? form.errors.attachment" />
            </div>
        </section>

        <section class="space-y-3">
            <div>
                <h2 class="text-lg font-semibold">Results</h2>
                <p class="text-sm text-muted-foreground">
                    Enter values exactly as the lab reported them, e.g. 5.4 or &lt;0.5. Units are never converted.
                </p>
            </div>
            <ResultRowsEditor v-model="form.results" :catalog="catalog" :errors="errors()" />
        </section>

        <div class="sticky bottom-0 -mx-4 mt-auto flex flex-wrap items-center justify-between gap-3 border-t bg-background px-4 py-3">
            <span class="flex items-center gap-2 rounded-md bg-muted/60 px-3 py-1.5 text-xs text-muted-foreground">
                <EyeOff class="size-4" /> The patient sees nothing until a doctor or practitioner releases the report.
            </span>
            <div class="flex gap-2">
                <Button type="button" variant="outline" as-child>
                    <Link :href="cancelHref">Cancel</Link>
                </Button>
                <Button type="submit" :disabled="form.processing || (requiresRequisition && !requisition)">
                    Save and send for review
                </Button>
            </div>
        </div>
    </form>
</template>
