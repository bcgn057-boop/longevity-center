<script setup lang="ts">
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import InputError from '@/components/InputError.vue';
import ConsentCard from '@/components/ConsentCard.vue';
import LabRequisitions from '@/components/labs/LabRequisitions.vue';
import CareReminders from '@/components/patients/CareReminders.vue';
import AssessmentTab from '@/components/patients/AssessmentTab.vue';
import BodyMapTab from '@/components/patients/BodyMapTab.vue';
import CalculatorGrid from '@/components/calculators/CalculatorGrid.vue';
import type { Prefill } from '@/components/calculators/CalculatorGrid.vue';
import GoalsTab from '@/components/patients/GoalsTab.vue';
import IntakeTab from '@/components/patients/IntakeTab.vue';
import type { IntakeTabData } from '@/components/patients/IntakeTab.vue';
import PatientDetails from '@/components/patients/PatientDetails.vue';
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
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { create as bookAppointment } from '@/routes/appointments';
import {
    create as createLabReport,
    show as showLabReport,
} from '@/routes/labs';
import { destroy, edit, index } from '@/routes/patients';
import { labHistory } from '@/routes/patients';
import { index as prescriptionsIndex } from '@/routes/patients/prescriptions';
import {
    destroy as unlinkAccount,
    store as linkAccount,
} from '@/routes/patients/account';
import {
    destroy as withdrawConsent,
    store as recordConsent,
} from '@/routes/patients/consent';
import type {
    CareReminderItem,
    BodyMetric,
    ConsentChannel,
    Goal,
    LabPartnerOption,
    LabReportSummary,
    LabRequisitionRow,
    Patient,
} from '@/types';

const props = defineProps<{
    patient: Patient;
    consent: ConsentChannel[] | null;
    careReminders: CareReminderItem[] | null;
    labReports: LabReportSummary[] | null;
    labRequisitions: LabRequisitionRow[] | null;
    labPartners: LabPartnerOption[];
    tab: string;
    // Null without access; absent until the tab is first opened.
    intake?: IntakeTabData | null;
    // Null unless the viewer may manage the patient's goals.
    goals: Goal[] | null;
    // Loaded when the Body map tab opens. Null unless the viewer may see assessments.
    bodyMap?: BodyMetric[] | null;
    // Latest lab values for the calculators; null without lab access, absent until the tab opens.
    calculatorInputs?: Prefill | null;
    can: {
        useCalculators: boolean;
        update: boolean;
        archive: boolean;
        linkAccount: boolean;
        viewMedical: boolean;
        bookAppointment: boolean;
        manageConsent: boolean;
        manageCareReminders: boolean;
        addLabReport: boolean;
        viewPrescriptions: boolean;
        orderLabTests: boolean;
        viewAssessments: boolean;
        manageIntake: boolean;
    };
}>();

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Patients', href: index() }],
    },
});

const linkForm = useForm({ email: '' });
const unlinkForm = useForm({});
const archiveForm = useForm({});

function submitLink(): void {
    linkForm.post(linkAccount(props.patient.id).url, {
        preserveScroll: true,
        onSuccess: () => linkForm.reset(),
    });
}

function submitUnlink(): void {
    unlinkForm.delete(unlinkAccount(props.patient.id).url, {
        preserveScroll: true,
    });
}

function submitArchive(): void {
    archiveForm.delete(destroy(props.patient.id).url);
}

const tabs = computed(() =>
    [
        { key: 'overview', label: 'Overview', shown: true },
        {
            key: 'intake',
            label: 'Intake form',
            shown: props.can.viewAssessments,
        },
        {
            key: 'assessment',
            label: 'Assessments',
            shown: props.can.viewAssessments,
        },
        {
            key: 'goals',
            label: 'Goals',
            shown: props.goals !== null,
        },
        {
            key: 'body-map',
            label: 'Body map',
            shown: props.can.viewAssessments,
        },
        {
            key: 'order-tests',
            label: 'Order tests',
            shown: props.can.orderLabTests,
        },
        {
            key: 'lab-requisitions',
            label: 'Lab requisitions',
            shown: props.labRequisitions !== null,
        },
        {
            key: 'lab-reports',
            label: 'Lab reports',
            shown: props.labReports !== null,
        },
        {
            key: 'care-reminders',
            label: 'Care reminders',
            shown:
                props.can.manageCareReminders && props.careReminders !== null,
        },
    ].filter((tab) => tab.shown),
);

const initialTab = props.tab === 'calculators' ? 'body-map' : props.tab;
const active = ref(
    tabs.value.some((tab) => tab.key === initialTab) ? initialTab : 'overview',
);

// The intake tab loads (and is audited) the first time it opens; the other
// tabs switch in the browser. The URL keeps the tab for sharing.
function selectTab(key: string): void {
    active.value = key;

    if (
        (key === 'intake' || key === 'assessment') &&
        props.intake === undefined
    ) {
        router.reload({ only: ['intake'], data: { tab: key } });

        return;
    }

    // The body map and the calculators beside it load together, in one request.
    if (key === 'body-map') {
        const missing = [
            ...(props.bodyMap === undefined ? ['bodyMap'] : []),
            ...(props.can.useCalculators && props.calculatorInputs === undefined ? ['calculatorInputs'] : []),
        ];

        if (missing.length > 0) {
            router.reload({ only: missing, data: { tab: key } });

            return;
        }
    }

    const url = new URL(window.location.href);
    url.searchParams.set('tab', key);
    window.history.replaceState(window.history.state, '', url);
}
</script>

<template>
    <Head :title="patient.full_name" />

    <div class="flex h-full flex-1 flex-col gap-8 p-4" :class="active === 'body-map' ? 'max-w-7xl' : active === 'overview' ? 'max-w-6xl' : 'max-w-5xl'">
        <div class="flex flex-wrap items-start justify-between gap-4">
            <div>
                <h1 class="text-xl font-semibold">{{ patient.full_name }}</h1>
                <p class="font-mono text-sm text-muted-foreground">
                    {{ patient.medical_record_number }}
                </p>
                <p
                    v-if="!can.viewMedical"
                    class="mt-1 text-sm text-muted-foreground"
                >
                    Medical information is only visible to doctors and
                    practitioners.
                </p>
            </div>

            <div class="flex gap-2">
                <Button v-if="can.bookAppointment" as-child>
                    <Link
                        :href="
                            bookAppointment({
                                query: { patient_id: patient.id },
                            })
                        "
                    >
                        Book appointment
                    </Link>
                </Button>
                <Button v-if="can.viewPrescriptions" as-child>
                    <Link :href="prescriptionsIndex(patient.id)">
                        Protocols
                    </Link>
                </Button>
                <Button v-if="can.update" variant="outline" as-child>
                    <Link :href="edit(patient.id)">Edit</Link>
                </Button>

                <Dialog v-if="can.archive">
                    <DialogTrigger as-child>
                        <Button variant="destructive">Archive</Button>
                    </DialogTrigger>
                    <DialogContent>
                        <DialogHeader>
                            <DialogTitle>
                                Archive {{ patient.full_name }}?
                            </DialogTitle>
                            <DialogDescription>
                                The record is hidden from patient lists but kept
                                permanently, as medical records must be
                                retained.
                            </DialogDescription>
                        </DialogHeader>
                        <DialogFooter class="gap-2">
                            <DialogClose as-child>
                                <Button variant="secondary">Cancel</Button>
                            </DialogClose>
                            <Button
                                variant="destructive"
                                :disabled="archiveForm.processing"
                                @click="submitArchive"
                            >
                                Archive patient
                            </Button>
                        </DialogFooter>
                    </DialogContent>
                </Dialog>
            </div>
        </div>

        <nav
            class="-mb-4 flex gap-1 overflow-x-auto border-b"
            role="tablist"
            aria-label="Patient record"
        >
            <button
                v-for="tab in tabs"
                :id="`tab-${tab.key}`"
                :key="tab.key"
                type="button"
                role="tab"
                :aria-selected="active === tab.key"
                :aria-controls="`panel-${tab.key}`"
                class="-mb-px border-b-2 px-3 py-2 text-sm whitespace-nowrap transition-colors focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                :class="
                    active === tab.key
                        ? 'border-primary font-medium text-foreground'
                        : 'border-transparent text-muted-foreground hover:text-foreground'
                "
                @click="selectTab(tab.key)"
            >
                {{ tab.label }}
            </button>
        </nav>

        <div
            v-show="active === 'overview'"
            id="panel-overview"
            role="tabpanel"
            aria-labelledby="tab-overview"
            class="space-y-8"
        >
            <div class="grid items-start gap-6 lg:grid-cols-[minmax(0,1.15fr)_minmax(0,1fr)]">
                <PatientDetails :patient="patient" :can-update="can.update" />

                <section
                    v-if="can.manageConsent && consent && consent.length"
                    class="space-y-4"
                >
                    <div>
                        <h2 class="flex items-center gap-2 text-base font-semibold">
                            Reminder consent
                            <span class="rounded-md border bg-muted/50 px-2 py-0.5 text-[11px] font-medium text-muted-foreground">Compliance</span>
                        </h2>
                        <p class="mt-1 text-xs text-muted-foreground">
                            In-app reminders need no consent. Email and WhatsApp are
                            only used once the patient agrees.
                        </p>
                    </div>
                    <ConsentCard
                        v-for="channel in consent"
                        :key="channel.channel"
                        :consent="channel"
                        :grant-url="
                            recordConsent({
                                patient: patient.id,
                                channel: channel.channel,
                            }).url
                        "
                        :withdraw-url="
                            withdrawConsent({
                                patient: patient.id,
                                channel: channel.channel,
                            }).url
                        "
                        field="confirmed"
                        intro="Read this to the patient and record their answer:"
                        checkbox-label="The patient has agreed to this wording."
                    />
                </section>
            </div>
        </div>

        <div
            v-if="labReports"
            v-show="active === 'lab-reports'"
            id="panel-lab-reports"
            role="tabpanel"
            aria-labelledby="tab-lab-reports"
        >
            <section class="space-y-3">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <h2 class="text-base font-medium">Lab reports</h2>
                    <Button
                        v-if="can.orderLabTests && labReports.length"
                        variant="outline"
                        size="sm"
                        as-child
                    >
                        <Link :href="labHistory(patient.id)">
                            All labs side by side
                        </Link>
                    </Button>
                    <Button
                        v-if="can.addLabReport"
                        variant="outline"
                        size="sm"
                        as-child
                    >
                        <Link
                            :href="
                                createLabReport({
                                    query: { patient_id: patient.id },
                                })
                            "
                        >
                            Add lab report
                        </Link>
                    </Button>
                </div>
                <p
                    v-if="labReports.length === 0"
                    class="text-sm text-muted-foreground"
                >
                    No lab reports yet.
                </p>
                <ul v-else class="divide-y rounded-lg border text-sm">
                    <li
                        v-for="report in labReports"
                        :key="report.id"
                        class="flex flex-wrap items-center justify-between gap-3 px-4 py-2"
                    >
                        <Link
                            :href="showLabReport(report.id)"
                            class="font-medium underline-offset-4 hover:underline"
                        >
                            {{ report.collected }}
                        </Link>
                        <span class="text-muted-foreground">
                            {{ report.source }} ·
                            {{ report.results_count }} results ·
                            {{ report.status_label }}
                        </span>
                    </li>
                </ul>
            </section>
        </div>

        <div
            v-if="labRequisitions"
            v-show="active === 'lab-requisitions'"
            id="panel-lab-requisitions"
            role="tabpanel"
            aria-labelledby="tab-lab-requisitions"
        >
            <LabRequisitions
                :patient-id="patient.id"
                :requisitions="labRequisitions"
                :lab-partners="labPartners"
                :can-order="can.orderLabTests"
                show="list"
            />
        </div>

        <div
            v-if="can.orderLabTests && labRequisitions"
            v-show="active === 'order-tests'"
            id="panel-order-tests"
            role="tabpanel"
            aria-labelledby="tab-order-tests"
        >
            <LabRequisitions
                :patient-id="patient.id"
                :requisitions="labRequisitions"
                :lab-partners="labPartners"
                :can-order="can.orderLabTests"
                show="order"
            />
        </div>

        <div
            v-if="can.manageCareReminders && careReminders"
            v-show="active === 'care-reminders'"
            id="panel-care-reminders"
            role="tabpanel"
            aria-labelledby="tab-care-reminders"
        >
            <CareReminders
                :patient-id="patient.id"
                :reminders="careReminders"
                :has-account="patient.account !== null"
            />
        </div>

        <div
            v-if="can.viewAssessments"
            v-show="active === 'intake'"
            id="panel-intake"
            role="tabpanel"
            aria-labelledby="tab-intake"
        >
            <IntakeTab
                v-if="intake"
                :patient="patient"
                :data="intake"
                :can-manage-intake="can.manageIntake"
            />
            <p v-else class="text-sm text-muted-foreground">Loading…</p>
        </div>

        <div
            v-if="can.viewAssessments"
            v-show="active === 'assessment'"
            id="panel-assessment"
            role="tabpanel"
            aria-labelledby="tab-assessment"
        >
            <AssessmentTab v-if="intake" :data="intake" :can-manage="can.manageIntake" />
            <p v-else class="text-sm text-muted-foreground">Loading…</p>
        </div>

        <div
            v-if="can.viewAssessments"
            v-show="active === 'body-map'"
            id="panel-body-map"
            role="tabpanel"
            aria-labelledby="tab-body-map"
        >
            <BodyMapTab
                v-if="bodyMap"
                :metrics="bodyMap"
                :can-edit="can.manageIntake"
                ideal-toggle
                :edit-ideal-for="can.manageIntake ? patient.id : undefined"
                @edit="selectTab('assessment')"
            >
                <template #after-scores>
                    <section v-if="can.useCalculators">
                        <CalculatorGrid
                            compact
                            collapsible
                            embedded
                            :sex="patient.sex === 'female' ? 'women' : patient.sex === 'male' ? 'men' : undefined"
                            :prefill="calculatorInputs ?? undefined"
                        />
                    </section>
                </template>
            </BodyMapTab>
            <p v-else class="text-sm text-muted-foreground">Loading…</p>
        </div>

        <div
            v-if="goals !== null"
            v-show="active === 'goals'"
            id="panel-goals"
            role="tabpanel"
            aria-labelledby="tab-goals"
        >
            <GoalsTab :patient-id="patient.id" :goals="goals" />
        </div>

        <div v-show="active === 'overview'" class="space-y-8">
            <section v-if="can.linkAccount" class="space-y-3">
                <h2 class="text-base font-medium">Patient portal account</h2>

                <div
                    v-if="patient.account"
                    class="flex flex-wrap items-center justify-between gap-3 rounded-lg border p-3 text-sm"
                >
                    <div>
                        Linked to
                        <span class="font-medium">{{
                            patient.account.name
                        }}</span>
                        ({{ patient.account.email }})
                    </div>
                    <Button
                        variant="outline"
                        size="sm"
                        :disabled="unlinkForm.processing"
                        @click="submitUnlink"
                    >
                        Unlink
                    </Button>
                </div>

                <form
                    v-else
                    class="flex flex-wrap items-end gap-3"
                    @submit.prevent="submitLink"
                >
                    <div class="grid gap-1.5">
                        <Label for="link-email">Account email</Label>
                        <Input
                            id="link-email"
                            v-model="linkForm.email"
                            type="email"
                            required
                            class="w-72"
                        />
                        <InputError :message="linkForm.errors.email" />
                    </div>
                    <Button type="submit" :disabled="linkForm.processing">
                        Link account
                    </Button>
                    <p class="w-full text-xs text-muted-foreground">
                        The account must have the Patient role and a verified
                        email address.
                    </p>
                </form>
            </section>
        </div>
    </div>
</template>
