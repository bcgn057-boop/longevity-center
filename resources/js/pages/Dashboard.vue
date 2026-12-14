<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { ArrowRight, CalendarCheck, Calculator, ListChecks, Users, Building2, CalendarClock, Clock, ChartColumn, FlaskConical, HeartPulse, ShieldCheck, Stethoscope, Sun } from '@lucide/vue';
import { computed, onMounted, ref } from 'vue';
import type { Component } from 'vue';
import MonthlyChart from '@/components/dashboard/MonthlyChart.vue';
import ColumnChart from '@/components/dashboard/ColumnChart.vue';
import CalculatorGrid from '@/components/calculators/CalculatorGrid.vue';
import type { Prefill } from '@/components/calculators/CalculatorGrid.vue';
import BodyMapTab from '@/components/patients/BodyMapTab.vue';
import { dashboardIcons } from '@/components/dashboard/icons';
import { toneFor } from '@/components/dashboard/tones';
import BadgeStatusPill from '@/components/ui/intelly/BadgeStatusPill.vue';
import CalendarWidget from '@/components/ui/intelly/CalendarWidget.vue';
import DashboardStatCard from '@/components/ui/intelly/DashboardStatCard.vue';
import type { Tone as CardTone } from '@/components/ui/intelly/tones';
import IntellyDashboardLayout from '@/layouts/IntellyDashboardLayout.vue';
import { dashboard } from '@/routes';
import { index as appointmentsIndex } from '@/routes/appointments';
import { index as myAppointments } from '@/routes/my-appointments';
import { index as myProtocols } from '@/routes/my-protocols';
import { update as updateAdherence } from '@/routes/my-protocols/adherence';
import { index as patientsIndex } from '@/routes/patients';
import type { BodyMetric, DashboardAction, DashboardOverview, DashboardSection } from '@/types';

const props = defineProps<{
    greeting: string;
    role: string | null;
    // Y-m-d in the clinic's timezone.
    today: string;
    sections: DashboardSection[];
    actions: DashboardAction[];
    notice: string | null;
    // A clinician's own week, next visit and yearly trends; null for everyone else.
    overview?: DashboardOverview | null;
    // Cards a patient can open in place, and their details, loaded on first open.
    inlinePanels: string[];
    // The patient's own measurements and scores; undefined until loaded, null for staff.
    bodyMap?: BodyMetric[] | null;
    // The patient's released lab values for the calculators; undefined until loaded, null for staff.
    calculatorInputs?: Prefill | null;
    // Sets the calculators' reference ranges; null when not recorded as female or male.
    calculatorSex?: 'women' | 'men' | null;
    protocolDetails?: {
        id: number;
        protocol: string;
        name: string;
        dosage: string | null;
        instructions: string | null;
        frequency_label: string;
        date: string;
        taken: boolean;
        notes: string | null;
    }[];
    appointmentDetails?: {
        id: number;
        date_label: string;
        start: string;
        end: string;
        duration_minutes: number;
        type_label: string;
        doctor: { name: string };
    }[];
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            {
                title: 'Dashboard',
                href: dashboard(),
            },
        ],
    },
});

const salutation = computed(() => {
    const hour = new Date().getHours();

    return hour < 12
        ? 'Good morning'
        : hour < 18
          ? 'Good afternoon'
          : 'Good evening';
});

const todayLabel = computed(() => {
    const [year, month, day] = props.today.split('-').map(Number);

    return new Date(Date.UTC(year, month - 1, day)).toLocaleDateString(
        undefined,
        { weekday: 'long', day: 'numeric', month: 'long', timeZone: 'UTC' },
    );
});

const panelProps = {
    protocol: 'protocolDetails',
    appointments: 'appointmentDetails',
} as const;

// The card whose details are showing; clicking it again hides them.
const openPanel = ref<string | null>(null);
const panelLoading = ref(false);

function togglePanel(key: string): void {
    if (openPanel.value === key) {
        openPanel.value = null;

        return;
    }

    openPanel.value = key;

    const prop = panelProps[key as keyof typeof panelProps];

    if (props[prop] === undefined) {
        panelLoading.value = true;
        router.reload({
            only: [prop],
            onFinish: () => (panelLoading.value = false),
        });
    }
}

// A patient's body map loads once the page is up, so the cards show first.
onMounted(() => {
    if (props.inlinePanels.length > 0 && props.bodyMap === undefined) {
        router.reload({ only: ['bodyMap', 'calculatorInputs'] });
    }
});

const ticking = ref<number | null>(null);

function tick(item: NonNullable<typeof props.protocolDetails>[number]): void {
    if (ticking.value !== null) {
        return;
    }

    ticking.value = item.id;
    router.put(
        updateAdherence(item.id).url,
        { date: item.date, taken: !item.taken, notes: item.notes ?? '' },
        {
            preserveScroll: true,
            // Refresh the card counts along with the ticked item.
            only: ['sections', 'protocolDetails'],
            onFinish: () => (ticking.value = null),
        },
    );
}

// Every card shares the warm peach surface.
const toneAt = (_index: number): CardTone => 'yellow';

// An icon for each section heading.
const sectionIcons: Record<string, Component> = {
    'Your day': Sun,
    'Clinic today': Building2,
    'Your care': HeartPulse,
    'Lab work': FlaskConical,
};
const sectionIcon = (title: string): Component => sectionIcons[title] ?? (title.startsWith('Compliance') ? ShieldCheck : ChartColumn);

const featureIcons: Record<string, Component> = { calculator: Calculator, flask: FlaskConical, shield: ShieldCheck, users: Users };
const sparkIcon = computed(() => dashboardIcons[props.overview?.spark?.icon ?? ''] ?? Users);
const sparkline = computed(() => {
    const points = props.overview?.spark?.points ?? [];
    const max = Math.max(1, ...points.map((point) => point.value));
    const step = 200 / Math.max(1, points.length - 1);
    const line = points.map((point, index) => `${index * step},${46 - (point.value / max) * 40}`);

    return { line: line.join(' '), area: `0,46 ${line.join(' ')} 200,46` };
});
const cardValue = (key: string): number =>
    Number(props.sections.flatMap((section) => section.cards).find((card) => card.key === key)?.value ?? 0);
const plural = (n: number, word: string) => `${n} ${word}${n === 1 ? '' : 's'}`;

// One line summing up the day, from the counts already on the page.
const summary = computed(() => {
    const parts = [`${plural(cardValue('appointments'), 'appointment')} left today`];

    if (cardValue('labs') > 0) {
        parts.push(`${plural(cardValue('labs'), 'lab report')} waiting for review`);
    }

    return `You have ${parts.join(' and ')}.`;
});

const initials = computed(() =>
    props.greeting.replace(/^(dr\.?|mr\.?|ms\.?|mrs\.?)\s+/i, '').split(/\s+/).filter(Boolean).slice(0, 2).map((part) => part[0].toUpperCase()).join(''),
);

// Calendar view state, starting on the clinic's today.
const [todayYear, todayMonth] = props.today.split('-').map(Number);
const viewYear = ref(todayYear);
const viewMonth = ref(todayMonth - 1);
const selectedDate = ref<string | null>(props.today);

function shiftMonth(delta: number) {
    const next = new Date(viewYear.value, viewMonth.value + delta, 1);
    viewYear.value = next.getFullYear();
    viewMonth.value = next.getMonth();
}
</script>

<template>
    <Head title="Dashboard" />

    <IntellyDashboardLayout>
        <template v-if="!overview" #header>
            <h1 class="text-3xl font-semibold tracking-tight">
                {{ salutation }}, {{ greeting }}
            </h1>
            <p class="flex items-center gap-2 text-sm text-ink-muted">
                {{ todayLabel }}
                <BadgeStatusPill v-if="role" tone="blue" size="sm">
                    {{ role }}
                </BadgeStatusPill>
            </p>
        </template>

        <div v-if="overview" class="grid gap-4" :class="overview.spark && 'lg:grid-cols-[minmax(0,2fr)_minmax(0,1fr)]'">
        <section
            class="relative overflow-hidden rounded-2xl bg-gradient-to-br from-[#d98862] to-[#8a4a2b] p-6 text-white shadow-soft sm:p-7"
        >
            <Stethoscope class="pointer-events-none absolute -right-4 -bottom-6 size-40 text-white/15" aria-hidden="true" />
            <div class="relative max-w-md space-y-2">
                <p class="text-xs text-white/80">{{ todayLabel }}</p>
                <h1 class="text-2xl font-semibold tracking-tight">{{ salutation }}, {{ greeting }}!</h1>
                <p class="text-sm text-white/85">{{ overview?.summary ?? summary }}</p>
                <Link
                    :href="overview?.cta.href ?? appointmentsIndex()"
                    class="mt-2 inline-flex items-center gap-1.5 rounded-full bg-white px-4 py-1.5 text-sm font-medium text-[#8a4a2b] transition hover:bg-[#fbeee6] focus-visible:ring-2 focus-visible:ring-white focus-visible:outline-none"
                >
                    {{ overview?.cta.label ?? 'View schedule' }} <ArrowRight class="size-3.5" />
                </Link>
            </div>
        </section>

            <section v-if="overview?.spark" class="flex flex-col gap-1 rounded-2xl border bg-card p-4 shadow-xs">
                <div class="flex items-start justify-between">
                    <span class="flex size-8 items-center justify-center rounded-full bg-[#fbeee6] text-[#d98862] dark:bg-[#d98862]/15"><component :is="sparkIcon" class="size-4" /></span>
                    <span v-if="overview.spark.points" class="text-[11px] text-muted-foreground">{{ overview.spark.caption }}</span>
                </div>
                <div class="text-3xl font-semibold tabular-nums">{{ overview.spark.value }}</div>
                <div class="text-sm text-muted-foreground">{{ overview.spark.label }}</div>
                <svg v-if="overview.spark.points" viewBox="0 0 200 46" preserveAspectRatio="none" class="mt-auto h-10 w-full" aria-hidden="true">
                    <polygon :points="sparkline.area" fill="#fbeee6" />
                    <polyline :points="sparkline.line" fill="none" stroke="#d98862" stroke-width="1.5" vector-effect="non-scaling-stroke" />
                </svg>
                <p v-else class="mt-auto text-xs text-muted-foreground">{{ overview.spark.caption }}</p>
            </section>
        </div>

        <template v-if="overview && overview.kind !== 'patient'">
            <div v-if="overview.charts.length" class="grid gap-4 md:grid-cols-2">
                <section v-for="chart in overview.charts" :key="chart.title" class="rounded-2xl border bg-card p-4 shadow-xs">
                    <div class="flex items-start justify-between gap-2">
                        <div>
                            <h2 class="text-sm font-semibold">{{ chart.title }}</h2>
                            <p class="text-xs text-muted-foreground">{{ chart.caption }}</p>
                        </div>
                        <span class="rounded-full bg-[#fbeee6] px-2.5 py-0.5 text-xs font-medium text-[#d98862]">{{ overview.year }}</span>
                    </div>
                    <MonthlyChart class="mt-2" :kind="chart.kind" :label="chart.title" :values="chart.values" />
                </section>
            </div>

            <div class="grid gap-4 xl:grid-cols-[minmax(0,2fr)_minmax(0,1fr)]">
                <div class="space-y-4">
                    <section v-for="section in sections.filter((item) => item.cards.length)" :key="section.title" class="space-y-2">
                        <h2 class="text-[11px] font-semibold tracking-wide text-muted-foreground uppercase">{{ section.title }}</h2>
                        <div class="grid gap-3" :class="section.cards.length === 4 ? 'sm:grid-cols-2' : 'sm:grid-cols-3'">
                            <component
                                :is="card.href ? Link : 'div'"
                                v-for="card in section.cards"
                                :key="card.key"
                                :href="card.href ?? undefined"
                                class="flex flex-col gap-1 rounded-xl border bg-card p-4 shadow-xs transition hover:-translate-y-0.5 hover:shadow-sm focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                            >
                                <span class="flex size-8 items-center justify-center rounded-full bg-[#fbeee6] text-[#d98862] dark:bg-[#d98862]/15">
                                    <component :is="dashboardIcons[card.key]" v-if="dashboardIcons[card.key]" class="size-4" aria-hidden="true" />
                                </span>
                                <span class="mt-1 text-2xl font-semibold tabular-nums">{{ card.value }}</span>
                                <span class="text-sm font-medium">{{ card.label }}</span>
                                <span class="text-xs text-muted-foreground">{{ card.detail }}</span>
                            </component>
                        </div>
                    </section>
                </div>

                <section class="relative flex flex-col overflow-hidden rounded-2xl border border-[#f2d3c1] bg-[#fbeee6] p-5 text-[#8a4a2b] dark:border-[#5a3a28] dark:bg-[#3a2418]/40 dark:text-[#f2b594]">
                    <component :is="featureIcons[overview.feature.icon] ?? Users" class="pointer-events-none absolute -right-3 -bottom-3 size-28 opacity-15" aria-hidden="true" />
                    <span class="flex size-8 items-center justify-center rounded-full bg-white/70 text-[#d98862]"><component :is="featureIcons[overview.feature.icon] ?? Users" class="size-4" /></span>
                    <h2 class="mt-3 text-base font-semibold">{{ overview.feature.title }}</h2>
                    <p class="mt-1 text-sm opacity-90">{{ overview.feature.text }}</p>
                    <Link :href="overview.feature.href" class="relative mt-auto inline-flex w-fit items-center gap-1.5 rounded-full bg-gradient-to-br from-[#d98862] to-[#8a4a2b] px-4 py-1.5 text-sm font-medium text-white focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none">
                        {{ overview.feature.button }} <ArrowRight class="size-3.5" />
                    </Link>
                </section>
            </div>
        </template>


        <template v-if="overview?.kind === 'patient'">
            <div class="grid gap-4 lg:grid-cols-[minmax(0,2fr)_minmax(0,1fr)]">
                <div class="grid gap-4 sm:grid-cols-2">
                    <button
                        v-for="card in [{ key: 'protocol', title: 'Today\'s protocol', text: 'Tick off what you have taken', icon: ListChecks }, { key: 'appointments', title: 'Upcoming appointments', text: 'Times, therapists and your doctor', icon: CalendarCheck }]"
                        :key="card.key"
                        type="button"
                        :aria-expanded="openPanel === card.key"
                        class="flex h-full flex-col justify-center gap-1 rounded-2xl border border-[#f2d3c1] bg-[#fbeee6] px-4 py-3 text-left text-[#8a4a2b] shadow-xs transition hover:-translate-y-0.5 hover:shadow-sm focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none dark:border-[#5a3a28] dark:bg-[#3a2418]/40 dark:text-[#f2b594]"
                        :class="openPanel === card.key && 'ring-2 ring-[#d98862]'"
                        @click="togglePanel(card.key)"
                    >
                        <span class="flex size-8 items-center justify-center rounded-full bg-white/70 text-[#d98862]"><component :is="card.icon" class="size-4" aria-hidden="true" /></span>
                        <span class="mt-1 text-base font-semibold">{{ card.title }}</span>
                        <span class="text-sm opacity-90">{{ card.text }}</span>
                    </button>
                </div>

                <section class="relative flex flex-col overflow-hidden rounded-2xl border border-[#f2d3c1] bg-[#fbeee6] px-4 py-3 text-[#8a4a2b] dark:border-[#5a3a28] dark:bg-[#3a2418]/40 dark:text-[#f2b594]">
                    <FlaskConical class="pointer-events-none absolute -right-3 -bottom-3 size-20 opacity-15" aria-hidden="true" />
                    <div class="flex items-center gap-2">
                        <span class="flex size-8 items-center justify-center rounded-full bg-white/70 text-[#d98862]"><FlaskConical class="size-4" /></span>
                        <h2 class="text-base font-semibold">{{ overview.feature.title }}</h2>
                    </div>
                    <p class="mt-1.5 text-sm opacity-90">{{ overview.feature.text }}</p>
                    <Link :href="overview.feature.href" class="relative mt-2 inline-flex w-fit items-center gap-1.5 rounded-full bg-gradient-to-br from-[#d98862] to-[#8a4a2b] px-4 py-1 text-sm font-medium text-white focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none">
                        {{ overview.feature.button }} <ArrowRight class="size-3.5" />
                    </Link>
                </section>
            </div>
                <section
                    v-if="openPanel === 'protocol'"
                    class="space-y-3 rounded-card bg-surface p-card shadow-soft"
                >
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <h3 class="text-base font-semibold">Today's protocol</h3>
                        <Link
                            :href="myProtocols()"
                            class="text-sm text-brand-ink underline-offset-4 hover:underline"
                        >
                            Open full protocol
                        </Link>
                    </div>
                    <p v-if="panelLoading && !protocolDetails" class="text-sm text-ink-muted">
                        Loading…
                    </p>
                    <p
                        v-else-if="protocolDetails && protocolDetails.length === 0"
                        class="text-sm text-ink-muted"
                    >
                        Nothing to tick off today.
                    </p>
                    <ul v-else class="divide-y">
                        <li
                            v-for="item in protocolDetails"
                            :key="item.id"
                            class="flex items-start gap-3 py-3"
                        >
                            <input
                                :id="`dash-item-${item.id}`"
                                type="checkbox"
                                class="mt-1 size-4 accent-brand"
                                :checked="item.taken"
                                :disabled="ticking === item.id"
                                @change="tick(item)"
                            />
                            <label :for="`dash-item-${item.id}`" class="min-w-0 flex-1 cursor-pointer">
                                <span
                                    class="block text-sm font-medium"
                                    :class="item.taken && 'text-ink-muted line-through'"
                                >
                                    {{ item.name }}
                                    <span v-if="item.dosage" class="font-normal text-ink-muted">
                                        · {{ item.dosage }}
                                    </span>
                                </span>
                                <span class="block text-xs text-ink-muted">
                                    {{ item.protocol }} · {{ item.frequency_label }}
                                </span>
                                <span v-if="item.instructions" class="block text-xs text-ink-muted">
                                    {{ item.instructions }}
                                </span>
                            </label>
                        </li>
                    </ul>
                </section>

                <section
                    v-if="openPanel === 'appointments'"
                    class="space-y-3 rounded-card bg-surface p-card shadow-soft"
                >
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <h3 class="text-base font-semibold">Upcoming appointments</h3>
                        <Link
                            :href="myAppointments()"
                            class="text-sm text-brand-ink underline-offset-4 hover:underline"
                        >
                            Manage or cancel
                        </Link>
                    </div>
                    <p v-if="panelLoading && !appointmentDetails" class="text-sm text-ink-muted">
                        Loading…
                    </p>
                    <p
                        v-else-if="appointmentDetails && appointmentDetails.length === 0"
                        class="text-sm text-ink-muted"
                    >
                        You have no upcoming appointments.
                    </p>
                    <ul v-else class="divide-y">
                        <li
                            v-for="appointment in appointmentDetails"
                            :key="appointment.id"
                            class="flex flex-wrap items-center justify-between gap-2 py-3 text-sm"
                        >
                            <span class="font-medium">
                                {{ appointment.date_label }}, {{ appointment.start }}–{{ appointment.end }}
                            </span>
                            <span class="text-ink-muted">
                                {{ appointment.type_label }} with {{ appointment.doctor.name }}
                                · {{ appointment.duration_minutes }} min
                            </span>
                        </li>
                    </ul>
                </section>

        </template>

        <p
            v-if="notice"
            class="rounded-card bg-surface px-card py-3 text-sm text-ink-muted shadow-soft"
        >
            {{ notice }}
        </p>

        <section
            v-for="section in sections"
            v-show="!overview"
            :key="section.title"
            class="space-y-3"
            :class="inlinePanels.length === 0 && 'rounded-xl border border-[#f2d3c1] bg-[#fbeee6]/60 p-4 dark:border-[#5a3a28] dark:bg-[#3a2418]/30'"
        >
            <h2 class="flex items-center gap-2 text-sm font-semibold tracking-wide text-ink-muted uppercase">
                <span class="flex size-6 items-center justify-center rounded-md bg-[#fbeee6] text-[#d98862] dark:bg-[#d98862]/15">
                    <component :is="sectionIcon(section.title)" class="size-3.5" aria-hidden="true" />
                </span>
                {{ section.title }}
            </h2>
            <p
                v-if="section.empty"
                class="rounded-card bg-surface px-card py-3 text-sm text-ink-muted shadow-soft"
            >
                {{ section.empty }}
            </p>
            <template v-else>
                <div class="grid auto-rows-fr gap-3 sm:grid-cols-2 xl:grid-cols-3 2xl:grid-cols-4">
                    <component
                        :is="inlinePanels.includes(card.key) ? 'button' : card.href ? Link : 'div'"
                        v-for="(card, index) in section.cards"
                        :key="card.key"
                        :href="inlinePanels.includes(card.key) ? undefined : (card.href ?? undefined)"
                        :type="inlinePanels.includes(card.key) ? 'button' : undefined"
                        :aria-expanded="inlinePanels.includes(card.key) ? openPanel === card.key : undefined"
                        class="group block rounded-card text-left focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                        @click="inlinePanels.includes(card.key) && togglePanel(card.key)"
                    >
                        <DashboardStatCard
                            :title="card.label"
                            :tone="toneAt(index)"
                            :metric="card.value"
                            compact
                            class="h-full transition duration-200 group-hover:-translate-y-0.5 group-hover:shadow-soft-lg motion-reduce:transition-none motion-reduce:group-hover:translate-y-0"
                            :class="openPanel === card.key && 'ring-2 ring-ink'"
                        >
                            <template #action>
                                <component
                                    :is="dashboardIcons[card.key]"
                                    v-if="dashboardIcons[card.key]"
                                    class="size-4 opacity-70"
                                    aria-hidden="true"
                                />
                            </template>
                            <BadgeStatusPill :tone="toneAt(index)" size="sm" class="bg-white/60">
                                {{ card.detail }}
                            </BadgeStatusPill>
                        </DashboardStatCard>
                    </component>
                </div>

                <div
                    v-if="section.charts?.length"
                    class="grid gap-3"
                    :class="section.charts.length >= 3 ? 'md:grid-cols-3' : 'md:grid-cols-2'"
                >
                    <DashboardStatCard
                        v-for="chart in section.charts"
                        :key="chart.key"
                        :title="chart.title"
                        tone="neutral"
                        compact
                    >
                        <template #action>
                            <component
                                :is="dashboardIcons[chart.key]"
                                v-if="dashboardIcons[chart.key]"
                                class="size-5 text-ink-muted"
                                aria-hidden="true"
                            />
                        </template>
                        <p class="mb-2 text-xs text-ink-muted">
                            <span class="font-medium text-ink tabular-nums">{{ chart.total }}</span>
                            {{ chart.unit }} in the last {{ chart.points.length }} days
                        </p>
                        <ColumnChart
                            :chart="chart"
                            :height="section.charts.length >= 3 ? 56 : 80"
                        />
                    </DashboardStatCard>
                </div>
                <p
                    v-if="(section.charts?.length ?? 0) >= 3"
                    class="text-xs text-ink-muted"
                >
                    Each chart has its own scale, so small counts stay visible.
                    Compare the totals, not the bar heights.
                </p>
            </template>
        </section>

        <p v-if="sections.length" class="text-xs text-ink-muted">
            Figures are counts only. Open a card to see the details, which are
            recorded in the audit log.
        </p>

        <template #sidebar>
            <section v-if="overview" class="flex flex-col items-center gap-1 rounded-2xl border bg-card p-5 text-center shadow-xs">
                <span class="flex size-14 items-center justify-center rounded-full bg-gradient-to-br from-[#f2b594] to-[#d98862] text-lg font-semibold text-white ring-4 ring-[#fbeee6]">{{ initials }}</span>
                <p class="mt-1 font-semibold">{{ greeting }}</p>
                <p v-if="role" class="text-xs text-muted-foreground">{{ role }}</p>
                <div class="mt-3 grid w-full grid-cols-3 gap-2 rounded-xl bg-[#fbeee6] p-2 text-[#8a4a2b] dark:bg-[#d98862]/15 dark:text-[#f2b594]">
                    <div v-for="stat in (overview ? overview.stats : [{ label: 'Today', value: cardValue('appointments') }, { label: 'Labs', value: cardValue('labs') }, { label: 'Awaiting', value: cardValue('requisitions') }])" :key="stat.label">
                        <div class="text-base font-semibold tabular-nums">{{ stat.value }}</div>
                        <div class="text-[11px] opacity-80">{{ stat.label }}</div>
                    </div>
                </div>
            </section>

            <section v-if="overview?.schedule" class="rounded-2xl border bg-card p-4 shadow-xs">
                <div class="flex items-center justify-between">
                    <h2 class="text-sm font-semibold">{{ overview.schedule.title }}</h2>
                    <span class="text-[11px] text-muted-foreground">{{ new Date(today + 'T00:00:00').toLocaleDateString(undefined, { month: 'long', year: 'numeric' }) }}</span>
                </div>
                <div class="mt-3 grid grid-cols-7 gap-1 text-center">
                    <div
                        v-for="day in overview.schedule.week"
                        :key="day.date"
                        class="flex flex-col items-center gap-0.5 rounded-lg py-1.5"
                        :class="day.date === today ? 'bg-gradient-to-b from-[#d98862] to-[#8a4a2b] text-white' : ''"
                    >
                        <span class="text-[10px] opacity-70">{{ day.weekday.slice(0, 2) }}</span>
                        <span class="text-sm font-semibold tabular-nums">{{ day.day }}</span>
                        <span class="size-1 rounded-full" :class="day.count > 0 ? (day.date === today ? 'bg-white' : 'bg-[#d98862]') : 'bg-transparent'" />
                    </div>
                </div>
            </section>

            <section v-if="overview?.schedule?.next" class="relative overflow-hidden rounded-2xl bg-gradient-to-br from-[#d98862] to-[#8a4a2b] p-4 text-white shadow-soft">
                <CalendarClock class="pointer-events-none absolute -right-3 -bottom-3 size-20 text-white/15" aria-hidden="true" />
                <p class="text-[10px] font-medium tracking-wider uppercase text-white/75">Upcoming</p>
                <p class="mt-1 text-base font-semibold">{{ overview.schedule.next.type }}</p>
                <p class="mt-1 flex flex-wrap items-center gap-x-3 text-xs text-white/85">
                    <span class="flex items-center gap-1"><CalendarClock class="size-3.5" /> {{ overview.schedule.next.date_label }}</span>
                    <span class="flex items-center gap-1"><Clock class="size-3.5" /> {{ overview.schedule.next.start }}–{{ overview.schedule.next.end }}</span>
                </p>
            </section>

            <section v-if="overview?.schedule" class="rounded-2xl border bg-card p-4 shadow-xs">
                <div class="flex items-center justify-between">
                    <h2 class="text-sm font-semibold">Appointments</h2>
                    <span class="text-[11px] text-muted-foreground">Today</span>
                </div>
                <p v-if="overview.schedule.today.length === 0" class="mt-3 text-sm text-muted-foreground">Nothing booked today.</p>
                <ul v-else class="mt-3 space-y-2">
                    <li v-for="visit in overview.schedule.today" :key="visit.id" class="flex items-center gap-3 rounded-lg border px-3 py-2 text-sm">
                        <span class="font-semibold tabular-nums">{{ visit.start }}</span>
                        <span class="min-w-0 flex-1">
                            <span class="block truncate font-medium">{{ visit.type }}</span>
                            <span class="block text-[11px] text-muted-foreground">until {{ visit.end }}</span>
                        </span>
                        <span class="rounded-full bg-[#fbeee6] px-2 py-0.5 text-[11px] font-medium text-[#8a4a2b] dark:bg-[#d98862]/15 dark:text-[#f2b594]">{{ visit.status_label }}</span>
                    </li>
                </ul>
            </section>

            <CalendarWidget
                v-if="!overview"
                :year="viewYear"
                :month="viewMonth"
                :selected="selectedDate"
                @select="selectedDate = $event"
                @prev="shiftMonth(-1)"
                @next="shiftMonth(1)"
            />

            <section
                v-if="actions.length && overview?.kind !== 'patient'"
                class="flex flex-col gap-3 rounded-card bg-surface p-card shadow-soft"
            >
                <h2 class="text-sm font-semibold">{{ overview ? 'Shortcuts' : 'Quick actions' }}</h2>
                <component
                    :is="action.download ? 'a' : Link"
                    v-for="action in actions"
                    :key="action.key + action.href"
                    :href="action.href"
                    :download="action.download || undefined"
                    class="group flex items-center gap-3 rounded-card bg-white px-3 py-2 transition duration-200 hover:shadow-soft focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                >
                    <span
                        class="flex size-9 shrink-0 items-center justify-center rounded-pill"
                        :class="toneFor(action.key).icon"
                        aria-hidden="true"
                    >
                        <component
                            :is="dashboardIcons[action.key]"
                            v-if="dashboardIcons[action.key]"
                            class="size-4"
                        />
                    </span>
                    <span class="min-w-0">
                        <span class="block text-sm font-medium">{{ action.label }}</span>
                        <span class="block truncate text-xs text-ink-muted">
                            {{ action.description }}
                        </span>
                    </span>
                </component>
            </section>
        </template>
        <section v-if="inlinePanels.length > 0 && bodyMap" class="space-y-4 rounded-2xl border bg-card p-4 shadow-xs">
            <h2 class="text-sm font-semibold">
                My body map
            </h2>
            <BodyMapTab :metrics="bodyMap" :can-edit="false" ideal-toggle>
                <template #after-scores>
                    <CalculatorGrid
                        compact
                        embedded
                        results-only
                        :sex="calculatorSex ?? undefined"
                        :prefill="calculatorInputs ?? undefined"
                    />
                </template>
            </BodyMapTab>
        </section>
    </IntellyDashboardLayout>
</template>
