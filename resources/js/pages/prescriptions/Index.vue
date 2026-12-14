<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { Plus, Search } from '@lucide/vue';
import { computed, ref } from 'vue';
import NewPrescriptionForm from '@/components/prescriptions/NewPrescriptionForm.vue';
import PrescriptionCard from '@/components/prescriptions/PrescriptionCard.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { index as patientsIndex, show as showPatient } from '@/routes/patients';
import { show as patientView } from '@/routes/patients/protocols';
import type { PrescriptionOptions, StaffPrescription } from '@/types';

const props = defineProps<{
    patient: {
        id: number;
        full_name: string;
        medical_record_number: string | null;
    };
    prescriptions: StaffPrescription[];
    options: PrescriptionOptions;
    today: string;
    can: { manage: boolean };
}>();

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Patients', href: patientsIndex() }],
    },
});

// The list can be narrowed to one status and searched by title or item.
const filters = [
    { key: 'all', label: 'All' },
    { key: 'active', label: 'Active' },
    { key: 'completed', label: 'Completed' },
    { key: 'discontinued', label: 'Archived' },
] as const;

const filter = ref<(typeof filters)[number]['key']>('all');
const search = ref('');

const shown = computed(() => {
    const term = search.value.trim().toLowerCase();

    return props.prescriptions.filter(
        (prescription) =>
            (filter.value === 'all' || prescription.status === filter.value) &&
            (term === '' ||
                prescription.title.toLowerCase().includes(term) ||
                prescription.items.some((item) => item.name.toLowerCase().includes(term))),
    );
});

// Open the builder straight away when there is nothing to show yet.
const creating = ref(props.can.manage && props.prescriptions.length === 0);
</script>

<template>
    <Head :title="`Protocols: ${patient.full_name}`" />

    <div class="flex h-full max-w-6xl flex-1 flex-col gap-6 p-4">
        <div class="flex flex-wrap items-start justify-between gap-4">
            <div>
                <h1 class="text-xl font-semibold">Patient Protocols</h1>
                <p class="text-sm">
                    <Link
                        :href="showPatient(patient.id)"
                        class="font-medium underline-offset-4 hover:underline"
                    >
                        {{ patient.full_name }}
                    </Link>
                    <span class="ml-2 font-mono text-xs text-muted-foreground">
                        {{ patient.medical_record_number }}
                    </span>
                </p>
                <p
                    v-if="!can.manage"
                    class="mt-1 text-sm text-muted-foreground"
                >
                    Only doctors can create or change protocols.
                </p>
            </div>
            <div class="flex flex-wrap items-center gap-2">
                <div class="relative">
                    <Search class="pointer-events-none absolute top-1/2 left-2.5 size-4 -translate-y-1/2 text-muted-foreground" aria-hidden="true" />
                    <Input v-model="search" type="search" placeholder="Search" aria-label="Search protocols" class="h-9 w-44 pl-8" />
                </div>
                <div class="flex rounded-md border p-0.5" role="group" aria-label="Filter by status">
                    <button
                        v-for="option in filters"
                        :key="option.key"
                        type="button"
                        class="rounded px-2.5 py-1 text-sm transition-colors"
                        :class="filter === option.key ? 'bg-muted font-medium text-foreground' : 'text-muted-foreground hover:text-foreground'"
                        :aria-pressed="filter === option.key"
                        @click="filter = option.key"
                    >
                        {{ option.label }}
                    </button>
                </div>
                <Button variant="outline" as-child>
                    <Link :href="patientView(patient.id)">Patient's view</Link>
                </Button>
                <Button v-if="can.manage && !creating" @click="creating = true">
                    <Plus class="size-4" /> New protocol
                </Button>
            </div>
        </div>

        <NewPrescriptionForm
            v-if="can.manage && creating"
            :patient-id="patient.id"
            :options="options"
            :today="today"
            @done="creating = false"
        />

        <p
            v-if="prescriptions.length === 0 && !creating"
            class="text-sm text-muted-foreground"
        >
            No protocols yet.
        </p>

        <p
            v-if="prescriptions.length > 0 && shown.length === 0"
            class="text-sm text-muted-foreground"
        >
            No protocols match.
        </p>

        <PrescriptionCard
            v-for="prescription in shown"
            :key="prescription.id"
            :prescription="prescription"
            :options="options"
            :can-manage="can.manage"
        />

        <p class="text-xs text-muted-foreground">
            Adherence is what the patient ticked off in the portal. Days are
            counted in the clinic's timezone.
        </p>
    </div>
</template>
