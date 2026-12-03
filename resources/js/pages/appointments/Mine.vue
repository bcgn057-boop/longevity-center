<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import { CalendarCheck, CalendarDays, CalendarPlus, Check, ChevronDown, ChevronUp, Clock, Search, UserRound, X } from '@lucide/vue';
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

const tab = ref<'all' | Bucket>('upcoming');
const query = ref('');
const doctor = ref('');
const year = ref('');

const count = (bucket: Bucket) => rows.value.filter((item) => item.bucket === bucket).length;

const tabs = computed(() => [
    { key: 'upcoming' as const, label: 'Upcoming', count: count('upcoming') },
    { key: 'past' as const, label: 'Past', count: count('past') },
    { key: 'cancelled' as const, label: 'Cancelled', count: count('cancelled') },
    { key: 'all' as const, label: 'All visits', count: rows.value.length },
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
    const titles: Record<Bucket, string> = { upcoming: 'Upcoming', past: 'Past visits', cancelled: 'Cancelled' };
    const wanted = (tab.value === 'all' ? ['upcoming', 'past', 'cancelled'] : tab.value === 'upcoming' ? ['upcoming', 'past'] : [tab.value]) as Bucket[];

    return wanted.map((bucket) => ({
        bucket,
        title: titles[bucket],
        items: rows.value.filter((item) => item.bucket === bucket && matches(item)),
    }));
});

// Past and Cancelled lists fold away. On their own tabs they stay open; on the
// All tab they start folded, and Upcoming's page shows Past open.
const folded = ref<Record<string, Bucket[]>>({ upcoming: [], all: ['past', 'cancelled'] });
const collapsible = (bucket: Bucket) => bucket !== 'upcoming' && (tab.value === 'upcoming' || tab.value === 'all');
const isOpen = (bucket: Bucket) => !collapsible(bucket) || !folded.value[tab.value]?.includes(bucket);
const toggleSection = (bucket: Bucket) => {
    if (collapsible(bucket)) {
        const list = folded.value[tab.value] ?? [];
        folded.value[tab.value] = list.includes(bucket) ? list.filter((item) => item !== bucket) : [...list, bucket];
    }
};

// The soonest upcoming visit gets the featured card.
const next = (section: { bucket: Bucket; items: Row[] }) => (section.bucket === 'upcoming' ? section.items[0] : undefined);

const dayDiff = (date: string) => {
    const [y, m, d] = date.split('-').map(Number);
    const now = new Date();

    return Math.round((Date.UTC(y, m - 1, d) - Date.UTC(now.getFullYear(), now.getMonth(), now.getDate())) / 86_400_000);
};
const inDays = (date: string) => {
    const days = dayDiff(date);

    return days <= 0 ? 'Today' : days === 1 ? 'Tomorrow' : `In ${days} days`;
};

// A calendar file with the visit's own date and time, no time zone.
function calendarFile(item: Row): string {
    const stamp = (time: string) => `${item.date.replaceAll('-', '')}T${time.replace(':', '')}00`;
    const text = [
        'BEGIN:VCALENDAR',
        'VERSION:2.0',
        'PRODID:-//Clinic//Appointments//EN',
        'BEGIN:VEVENT',
        `UID:appointment-${item.id}@clinic`,
        `DTSTAMP:${new Date().toISOString().replace(/[-:]|\.\d+/g, '')}`,
        `DTSTART:${stamp(item.start)}`,
        `DTEND:${stamp(item.end)}`,
        `SUMMARY:${item.type_label} with ${item.doctor.name}`,
        'END:VEVENT',
        'END:VCALENDAR',
    ].join('\r\n');

    return `data:text/calendar;charset=utf-8,${encodeURIComponent(text)}`;
}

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
                    <span v-if="collapsible(section.bucket)" class="ml-auto flex items-center gap-1 text-sm font-normal text-muted-foreground">
                        {{ isOpen(section.bucket) ? 'Collapse' : 'Expand' }}
                        <component :is="isOpen(section.bucket) ? ChevronUp : ChevronDown" class="size-4" aria-hidden="true" />
                    </span>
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

                <template v-else-if="isOpen(section.bucket)">
                    <!-- The next visit, featured -->
                    <article
                        v-if="next(section)"
                        class="overflow-hidden rounded-2xl border border-[#f2b594] bg-card shadow-xs"
                    >
                        <div class="flex items-center justify-between bg-gradient-to-r from-[#fbeee6] to-transparent px-5 py-3">
                            <h3 class="font-semibold">Your next appointment</h3>
                            <span class="inline-flex items-center gap-1.5 rounded-full bg-[#fbeee6] px-2.5 py-1 text-xs font-medium text-[#8a4a2b] dark:bg-[#d98862]/15 dark:text-[#f2b594]">
                                <CalendarCheck class="size-3.5" aria-hidden="true" /> {{ statusLabel(next(section)!) }}
                            </span>
                        </div>
                        <div class="grid gap-5 border-t px-5 py-4 md:grid-cols-[minmax(14rem,1fr)_minmax(14rem,1.4fr)_auto] md:items-center">
                            <div class="flex items-start gap-3">
                                <span class="flex size-11 shrink-0 items-center justify-center rounded-lg bg-[#fbeee6] text-[#d98862] dark:bg-[#d98862]/15">
                                    <CalendarDays class="size-5" aria-hidden="true" />
                                </span>
                                <div class="space-y-0.5 text-sm">
                                    <div class="font-semibold">{{ next(section)!.date_label }}</div>
                                    <div class="text-muted-foreground">{{ next(section)!.start }} – {{ next(section)!.end }}</div>
                                    <div class="text-muted-foreground">{{ next(section)!.duration_minutes }} min</div>
                                    <span class="mt-1 inline-block rounded-full bg-muted px-2 py-0.5 text-xs text-muted-foreground">{{ inDays(next(section)!.date) }}</span>
                                </div>
                            </div>

                            <div class="flex items-start gap-3 md:border-l md:pl-5">
                                <span class="flex size-11 shrink-0 items-center justify-center rounded-full bg-[#fbeee6] text-sm font-semibold text-[#8a4a2b] dark:bg-[#d98862]/15 dark:text-[#f2b594]">
                                    {{ initials(next(section)!.doctor.name) }}
                                </span>
                                <div class="space-y-0.5 text-sm">
                                    <div class="font-semibold">{{ next(section)!.doctor.name }}</div>
                                    <div>{{ next(section)!.type_label }}</div>
                                    <div v-if="next(section)!.reason" class="text-muted-foreground">{{ next(section)!.reason }}</div>
                                </div>
                            </div>

                            <div class="flex flex-wrap gap-2 md:flex-col md:items-stretch">
                                <CancelAppointmentDialog
                                    v-if="next(section)!.status === 'scheduled' && !next(section)!.has_started"
                                    :url="cancel(next(section)!.id).url"
                                    :can-give-reason="true"
                                    description="The clinic will see that you cancelled. To book a new time, please contact the clinic."
                                />
                                <Button variant="outline" size="sm" as-child>
                                    <a :href="calendarFile(next(section)!)" :download="`appointment-${next(section)!.date}.ics`">
                                        <CalendarPlus class="size-4" aria-hidden="true" /> Add to calendar
                                    </a>
                                </Button>
                            </div>
                        </div>
                    </article>

                    <!-- Everything else as a table -->
                    <div v-if="section.items.length > (next(section) ? 1 : 0)" class="overflow-hidden rounded-xl border bg-card shadow-xs">
                        <div class="hidden grid-cols-[1.3fr_1.4fr_1fr_0.7fr_1fr_auto] gap-4 border-b bg-muted/40 px-5 py-3 text-xs font-medium text-muted-foreground md:grid">
                            <span>Date &amp; time</span>
                            <span>Treatment &amp; doctor</span>
                            <span>Reason</span>
                            <span>Duration</span>
                            <span>Status</span>
                            <span class="w-24 text-right">Actions</span>
                        </div>
                        <ul class="divide-y">
                            <li v-for="item in section.items.slice(next(section) ? 1 : 0)" :key="item.id">
                                <div class="grid items-center gap-x-4 gap-y-2 px-5 py-3.5 text-sm md:grid-cols-[1.3fr_1.4fr_1fr_0.7fr_1fr_auto]">
                                    <div class="font-medium">{{ item.date_label }} · {{ item.start }}</div>
                                    <div class="flex items-center gap-2.5">
                                        <span class="flex size-8 shrink-0 items-center justify-center rounded-full bg-[#fbeee6] text-xs font-semibold text-[#8a4a2b] dark:bg-[#d98862]/15 dark:text-[#f2b594]">
                                            {{ initials(item.doctor.name) }}
                                        </span>
                                        <div class="leading-tight">
                                            <div class="font-medium">{{ item.doctor.name }}</div>
                                            <div class="text-xs text-muted-foreground">{{ item.type_label }}</div>
                                        </div>
                                    </div>
                                    <div class="text-muted-foreground">{{ item.reason || '—' }}</div>
                                    <div>{{ item.duration_minutes }} min</div>
                                    <div>
                                        <span
                                            class="inline-flex items-center gap-1.5 rounded-full px-2.5 py-1 text-xs font-medium"
                                            :class="awaiting(item) ? 'bg-amber-100 text-amber-800 dark:bg-amber-950 dark:text-amber-300' : statusStyle[item.status]"
                                            :title="awaiting(item) ? 'This visit\'s time has passed. Your clinic will mark it as completed.' : undefined"
                                        >
                                            <Check v-if="item.status === 'completed'" class="size-3" aria-hidden="true" />
                                            <X v-else-if="item.status === 'cancelled'" class="size-3" aria-hidden="true" />
                                            <Clock v-else-if="awaiting(item)" class="size-3" aria-hidden="true" />
                                            <CalendarCheck v-else class="size-3" aria-hidden="true" />
                                            {{ statusLabel(item) }}
                                        </span>
                                    </div>
                                    <div class="flex flex-wrap items-center gap-2 md:w-24 md:justify-end">
                                        <CancelAppointmentDialog
                                            v-if="item.status === 'scheduled' && !item.has_started"
                                            :url="cancel(item.id).url"
                                            :can-give-reason="true"
                                            description="The clinic will see that you cancelled. To book a new time, please contact the clinic."
                                        />
                                        <button
                                            type="button"
                                            class="font-medium text-[#8a4a2b] hover:underline focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none dark:text-[#f2b594]"
                                            :aria-expanded="expanded.includes(item.id)"
                                            @click="toggle(item.id)"
                                        >
                                            View details
                                        </button>
                                    </div>
                                </div>

                                <dl v-if="expanded.includes(item.id)" class="grid gap-x-8 gap-y-4 border-t bg-muted/40 px-5 py-4 text-sm sm:grid-cols-3">
                                    <div>
                                        <dt class="mb-1 text-xs text-muted-foreground">Duration</dt>
                                        <dd class="text-base font-semibold">{{ item.duration_minutes }} minutes</dd>
                                    </div>
                                    <div>
                                        <dt class="mb-1 text-xs text-muted-foreground">With</dt>
                                        <dd class="flex items-center gap-1.5 text-base font-semibold"><UserRound class="size-4 text-muted-foreground" aria-hidden="true" />{{ item.doctor.name }}</dd>
                                    </div>
                                    <div v-if="item.reason">
                                        <dt class="mb-1 text-xs text-muted-foreground">Reason for visit</dt>
                                        <dd class="text-base font-semibold whitespace-pre-line">{{ item.reason }}</dd>
                                    </div>
                                    <div v-if="item.status === 'cancelled'" class="border-t pt-3 sm:col-span-3">
                                        <dt class="mb-1 text-xs text-muted-foreground">Cancelled</dt>
                                        <dd class="font-medium">
                                            <template v-if="item.cancelled_at">{{ item.cancelled_at }}</template>
                                            <template v-if="item.cancelled_by"> by {{ item.cancelled_by }}</template>
                                            <template v-if="item.cancellation_reason"> · {{ item.cancellation_reason }}</template>
                                        </dd>
                                    </div>
                                </dl>
                            </li>
                        </ul>
                    </div>
                </template>
            </section>
        </template>
    </div>
</template>
