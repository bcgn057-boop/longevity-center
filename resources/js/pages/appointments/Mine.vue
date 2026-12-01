<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import { CalendarCheck, CalendarDays, Check, ChevronDown, Clock, Search, UserRound, X } from '@lucide/vue';
import { computed, ref } from 'vue';
import CancelAppointmentDialog from '@/components/appointments/CancelAppointmentDialog.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { cancel, index } from '@/routes/my-appointments';
import type { Appointment } from '@/types';

const props = defineProps<{
    upcoming: Appointment[];
    past: Appointment[];
    linked: boolean;
}>();

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'My appointments', href: index() }],
    },
});

type Bucket = 'upcoming' | 'past' | 'cancelled';
type Row = Appointment & { bucket: Bucket };

// Cancelled visits get their own tab, wherever their date falls.
const rows = computed<Row[]>(() => [
    ...props.upcoming.map((item) => ({ ...item, bucket: (item.status === 'cancelled' ? 'cancelled' : 'upcoming') as Bucket })),
    ...props.past.map((item) => ({ ...item, bucket: (item.status === 'cancelled' ? 'cancelled' : 'past') as Bucket })),
]);

const tab = ref<'all' | Bucket>('all');
const query = ref('');
const doctor = ref('');
const year = ref('');

const count = (bucket: Bucket) => rows.value.filter((item) => item.bucket === bucket).length;

const tabs = computed(() => [
    { key: 'all' as const, label: 'All appointments', count: rows.value.length },
    { key: 'upcoming' as const, label: 'Upcoming', count: count('upcoming') },
    { key: 'past' as const, label: 'Past', count: count('past') },
    { key: 'cancelled' as const, label: 'Cancelled', count: count('cancelled') },
]);

const doctors = computed(() => [...new Set(rows.value.map((item) => item.doctor.name))].sort());
const years = computed(() => [...new Set(rows.value.map((item) => item.date.slice(0, 4)))].sort().reverse());

const matches = (item: Row) => {
    const text = `${item.doctor.name} ${item.type_label} ${item.date_label} ${item.reason ?? ''}`.toLowerCase();

    return (
        text.includes(query.value.trim().toLowerCase()) &&
        (doctor.value === '' || item.doctor.name === doctor.value) &&
        (year.value === '' || item.date.startsWith(year.value))
    );
};

const sections = computed(() => {
    const titles: Record<Bucket, string> = { upcoming: 'Upcoming', past: 'Past', cancelled: 'Cancelled' };
    const wanted = (tab.value === 'all' ? ['upcoming', 'past', 'cancelled'] : [tab.value]) as Bucket[];

    return wanted.map((bucket) => ({
        bucket,
        title: titles[bucket],
        items: rows.value.filter((item) => item.bucket === bucket && matches(item)),
    }));
});

// On the All tab, Past and Cancelled start closed and open on a click; Upcoming
// is always open, and so is whichever list its own tab is showing.
const openSections = ref<Bucket[]>([]);
const isOpen = (bucket: Bucket) => tab.value !== 'all' || bucket === 'upcoming' || openSections.value.includes(bucket);
const toggleSection = (bucket: Bucket) => {
    if (tab.value === 'all' && bucket !== 'upcoming') {
        openSections.value = openSections.value.includes(bucket)
            ? openSections.value.filter((item) => item !== bucket)
            : [...openSections.value, bucket];
    }
};
const collapsible = (bucket: Bucket) => tab.value === 'all' && bucket !== 'upcoming';

const filtering = computed(() => query.value !== '' || doctor.value !== '' || year.value !== '');

const initials = (name: string) =>
    name
        .replace(/^dr\.?\s+/i, '')
        .split(/\s+/)
        .slice(0, 2)
        .map((part) => part[0]?.toUpperCase() ?? '')
        .join('');

// The clinic closes a visit as completed. Until it does, a visit whose time has
// passed is not "scheduled" any more, but we cannot say it took place either.
const awaiting = (item: Row) => item.bucket === 'past' && item.status === 'scheduled';
const statusLabel = (item: Row) => (awaiting(item) ? 'Awaiting update' : item.status_label);

const statusStyle = {
    scheduled: 'bg-[#fbeee6] text-[#8a4a2b] dark:bg-[#3a2418] dark:text-[#f2b594]',
    completed: 'bg-emerald-100 text-emerald-700 dark:bg-emerald-950 dark:text-emerald-300',
    cancelled: 'bg-rose-100 text-rose-700 dark:bg-rose-950 dark:text-rose-300',
} as const;

const expanded = ref<number[]>([]);
const toggle = (id: number) =>
    (expanded.value = expanded.value.includes(id) ? expanded.value.filter((item) => item !== id) : [...expanded.value, id]);

const selectClass =
    'h-9 rounded-md border border-input bg-background px-3 text-sm shadow-xs focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none';
</script>

<template>
    <Head title="My appointments" />

    <div class="flex h-full max-w-5xl flex-1 flex-col gap-6 p-4">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <h1 class="text-2xl font-semibold tracking-tight">My appointments</h1>
            <div v-if="linked" class="relative w-full sm:w-80">
                <Search class="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground" />
                <Input v-model="query" type="search" class="pl-9" placeholder="Search appointments, doctors or treatments…" aria-label="Search appointments" />
            </div>
        </div>

        <p v-if="!linked" class="text-sm text-muted-foreground">
            Your account is not linked to a patient record yet. Please contact the clinic.
        </p>

        <template v-else>
            <div class="flex flex-wrap gap-1 self-start rounded-lg bg-muted/60 p-1 text-sm" role="tablist" aria-label="Appointments">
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
                    {{ item.label }} ({{ item.count }})
                </button>
            </div>

            <div v-if="rows.length > 0" class="flex flex-wrap gap-2">
                <select v-model="doctor" :class="selectClass" aria-label="Doctor">
                    <option value="">All doctors</option>
                    <option v-for="name in doctors" :key="name" :value="name">{{ name }}</option>
                </select>
                <select v-model="year" :class="selectClass" aria-label="Year">
                    <option value="">All years</option>
                    <option v-for="item in years" :key="item" :value="item">Year: {{ item }}</option>
                </select>
            </div>

            <section v-for="section in sections" :key="section.bucket" class="space-y-3">
                <component
                    :is="collapsible(section.bucket) ? 'button' : 'h2'"
                    :type="collapsible(section.bucket) ? 'button' : undefined"
                    :aria-expanded="collapsible(section.bucket) ? isOpen(section.bucket) : undefined"
                    class="flex w-full items-center gap-2 text-left text-base font-semibold focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                    @click="toggleSection(section.bucket)"
                >
                    {{ section.title }}
                    <span v-if="collapsible(section.bucket)" class="rounded-full bg-muted px-2 py-0.5 text-xs font-normal text-muted-foreground">{{ section.items.length }}</span>
                    <ChevronDown
                        v-if="collapsible(section.bucket)"
                        class="ml-auto size-4 text-muted-foreground transition-transform"
                        :class="{ 'rotate-180': isOpen(section.bucket) }"
                        aria-hidden="true"
                    />
                </component>

                <div
                    v-if="isOpen(section.bucket) && section.items.length === 0"
                    class="flex flex-col items-center gap-1.5 rounded-xl border bg-background px-6 py-10 text-center"
                >
                    <CalendarDays class="mb-1 size-9 text-muted-foreground" aria-hidden="true" />
                    <p class="font-medium">
                        {{ filtering ? 'No appointments match your search' : `No ${section.title.toLowerCase()} appointments` }}
                    </p>
                    <p v-if="section.bucket === 'upcoming' && !filtering" class="max-w-md text-sm text-muted-foreground">
                        To schedule a new visit, consultation or therapy, please contact the clinic.
                    </p>
                </div>

                <ul v-else-if="isOpen(section.bucket)" class="space-y-3">
                    <li v-for="item in section.items" :key="item.id" class="rounded-xl border bg-background shadow-xs">
                        <div class="grid items-center gap-x-4 gap-y-3 px-4 py-3 md:grid-cols-[minmax(10rem,1.1fr)_minmax(12rem,1.4fr)_auto_auto]">
                            <div class="space-y-0.5 text-sm">
                                <div class="flex items-center gap-2 font-semibold">
                                    <CalendarDays class="size-4 shrink-0 text-muted-foreground" aria-hidden="true" />
                                    {{ item.date_label }}
                                </div>
                                <div class="flex items-center gap-2 text-muted-foreground">
                                    <Clock class="size-4 shrink-0" aria-hidden="true" />
                                    {{ item.start }}–{{ item.end }}
                                </div>
                            </div>

                            <div class="flex items-center gap-3">
                                <span
                                    class="flex size-9 shrink-0 items-center justify-center rounded-full bg-stone-100 text-xs font-semibold text-stone-600 dark:bg-stone-800 dark:text-stone-300"
                                    aria-hidden="true"
                                >
                                    {{ initials(item.doctor.name) || '·' }}
                                </span>
                                <div class="min-w-0 text-sm">
                                    <div class="truncate font-semibold">{{ item.doctor.name }}</div>
                                    <div class="truncate text-muted-foreground">{{ item.type_label }}</div>
                                </div>
                            </div>

                            <span
                                class="inline-flex w-fit items-center gap-1 rounded-full px-2.5 py-0.5 text-xs font-medium"
                                :class="awaiting(item) ? 'bg-stone-100 text-stone-600 dark:bg-stone-800 dark:text-stone-300' : statusStyle[item.status]"
                                :title="awaiting(item) ? 'This visit\'s time has passed. Your clinic will mark it as completed.' : undefined"
                            >
                                <Check v-if="item.status === 'completed'" class="size-3" aria-hidden="true" />
                                <X v-else-if="item.status === 'cancelled'" class="size-3" aria-hidden="true" />
                                <Clock v-else-if="awaiting(item)" class="size-3" aria-hidden="true" />
                                <CalendarCheck v-else class="size-3" aria-hidden="true" />
                                {{ statusLabel(item) }}
                            </span>

                            <div class="flex flex-wrap items-center gap-2 md:justify-end">
                                <CancelAppointmentDialog
                                    v-if="item.status === 'scheduled' && !item.has_started"
                                    :url="cancel(item.id).url"
                                    :can-give-reason="true"
                                    description="The clinic will see that you cancelled. To book a new time, please contact the clinic."
                                />
                                <Button variant="outline" size="sm" :aria-expanded="expanded.includes(item.id)" @click="toggle(item.id)">
                                    View details
                                    <ChevronDown class="size-3.5 transition-transform" :class="{ 'rotate-180': expanded.includes(item.id) }" aria-hidden="true" />
                                </Button>
                            </div>
                        </div>

                        <dl v-if="expanded.includes(item.id)" class="grid gap-x-6 gap-y-2 border-t px-4 py-3 text-sm sm:grid-cols-2">
                            <div>
                                <dt class="text-muted-foreground">Duration</dt>
                                <dd>{{ item.duration_minutes }} minutes</dd>
                            </div>
                            <div>
                                <dt class="text-muted-foreground">With</dt>
                                <dd class="flex items-center gap-1.5"><UserRound class="size-3.5" aria-hidden="true" />{{ item.doctor.name }}</dd>
                            </div>
                            <div v-if="item.reason" class="sm:col-span-2">
                                <dt class="text-muted-foreground">Reason for visit</dt>
                                <dd class="whitespace-pre-line">{{ item.reason }}</dd>
                            </div>
                            <div v-if="item.status === 'cancelled'" class="sm:col-span-2">
                                <dt class="text-muted-foreground">Cancelled</dt>
                                <dd>
                                    <template v-if="item.cancelled_at">{{ item.cancelled_at }}</template>
                                    <template v-if="item.cancelled_by"> by {{ item.cancelled_by }}</template>
                                    <template v-if="item.cancellation_reason"> · {{ item.cancellation_reason }}</template>
                                </dd>
                            </div>
                        </dl>
                    </li>
                </ul>
            </section>
        </template>
    </div>
</template>
