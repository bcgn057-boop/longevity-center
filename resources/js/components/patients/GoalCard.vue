<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import { CalendarDays, Check, ChevronDown, Flag, History, Pencil, PlayCircle, Target, UserRound } from '@lucide/vue';
import { computed, ref } from 'vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import type { Goal, GoalStatus } from '@/types';

// `urls` gives the clinic's endpoints; the patient's view is `readonly`.
const props = defineProps<{
    goal: Goal;
    urls?: { update: (id: number) => string; checkin: (id: number) => string };
    // The patient's view: progress and history only, no changes.
    readonly?: boolean;
    // Shows just the title and status until it is clicked open.
    collapsible?: boolean;
}>();

const expanded = ref(!props.collapsible);

const textareaClass =
    'w-full min-w-0 rounded-md border border-input bg-transparent px-3 py-2 text-base shadow-xs outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50 md:text-sm dark:bg-input/30';

const statuses: { value: GoalStatus; label: string }[] = [
    { value: 'active', label: 'In progress' },
    { value: 'paused', label: 'On hold' },
    { value: 'achieved', label: 'Achieved' },
    { value: 'dropped', label: 'Dropped' },
];

const statusTone: Record<GoalStatus, string> = {
    active: 'bg-[#fbeee6] text-[#8a4a2b] dark:bg-[#d98862]/15 dark:text-[#f2b594]',
    achieved: 'bg-emerald-100 text-emerald-800 dark:bg-emerald-950 dark:text-emerald-300',
    paused: 'bg-amber-100 text-amber-800 dark:bg-amber-950 dark:text-amber-300',
    dropped: 'bg-rose-100 text-rose-800 dark:bg-rose-950 dark:text-rose-300',
};

const statusDot: Record<GoalStatus, string> = {
    active: 'bg-[#d98862]',
    achieved: 'bg-emerald-500',
    paused: 'bg-amber-500',
    dropped: 'bg-rose-500',
};

const mode = ref<'checkin' | 'edit' | null>(null);
const showHistory = ref(false);

// "2026-11-30" -> "30 Nov 2026", without time-zone shifting.
function day(value: string | null): string {
    if (!value) {
        return '—';
    }

    const [y, m, d] = value.split('-').map(Number);

    return new Date(Date.UTC(y, m - 1, d)).toLocaleDateString('en-GB', {
        day: 'numeric',
        month: 'short',
        year: 'numeric',
        timeZone: 'UTC',
    });
}

const today = new Date().toISOString().slice(0, 10);

const overdue = computed(
    () => props.goal.status === 'active' && !!props.goal.target_date && props.goal.target_date < today,
);

const daysLeft = computed(() => {
    if (props.goal.status !== 'active' || !props.goal.target_date || overdue.value) {
        return null;
    }

    const [y, m, d] = props.goal.target_date.split('-').map(Number);
    const [ty, tm, td] = today.split('-').map(Number);

    return Math.round((Date.UTC(y, m - 1, d) - Date.UTC(ty, tm - 1, td)) / 86_400_000);
});

const dates = computed(() => {
    const list = [
        { label: 'Registered', value: day(props.goal.registered_on), icon: CalendarDays },
        { label: 'Started', value: day(props.goal.started_on), icon: PlayCircle },
        { label: 'Target', value: day(props.goal.target_date), icon: Flag },
    ];

    return list;
});

// Newest first: check-ins, then when the goal was started and registered.
const history = computed(() => {
    const events = props.goal.checkins.map((item) => ({
        key: `c${item.id}`,
        on: day(item.on),
        text: `Progress ${item.progress}%${item.by ? ` · ${item.by}` : ''}`,
        note: item.note,
    }));

    if (props.goal.achieved_on) {
        events.unshift({ key: 'achieved', on: day(props.goal.achieved_on), text: 'Goal achieved', note: null });
    }

    events.push({ key: 'started', on: day(props.goal.started_on), text: 'Goal started', note: null });
    events.push({
        key: 'registered',
        on: day(props.goal.registered_on),
        text: `Goal registered${props.goal.created_by ? ` by ${props.goal.created_by}` : ''}`,
        note: null,
    });

    return events;
});

// Not named `progress`: useForm already uses that for upload progress.
const checkin = useForm({ percent: props.goal.progress, note: '' });
const edit = useForm({
    title: props.goal.title,
    notes: props.goal.notes ?? '',
    started_on: props.goal.started_on,
    target_date: props.goal.target_date ?? '',
    status: props.goal.status as GoalStatus,
    percent: props.goal.progress,
});

function submitCheckin(): void {
    checkin.transform(({ percent, note }) => ({ progress: percent, note })).post(props.urls!.checkin(props.goal.id), {
        preserveScroll: true,
        onSuccess: () => {
            checkin.reset('note');
            mode.value = null;
        },
    });
}

function submitEdit(): void {
    edit.transform(({ percent, ...data }) => ({ ...data, progress: percent, target_date: data.target_date || null })).put(
        props.urls!.update(props.goal.id),
        { preserveScroll: true, onSuccess: () => (mode.value = null) },
    );
}

function open(next: 'checkin' | 'edit'): void {
    if (mode.value === next) {
        mode.value = null;

        return;
    }

    checkin.percent = props.goal.progress;
    mode.value = next;
}
</script>

<template>
    <article class="overflow-hidden rounded-xl border bg-card shadow-xs">
        <div class="space-y-4 p-5">
            <div
                class="flex items-start justify-between gap-3"
                :class="collapsible && 'cursor-pointer'"
                :role="collapsible ? 'button' : undefined"
                :tabindex="collapsible ? 0 : undefined"
                :aria-expanded="collapsible ? expanded : undefined"
                @click="collapsible && (expanded = !expanded)"
                @keydown.enter.self.prevent="collapsible && (expanded = !expanded)"
                @keydown.space.self.prevent="collapsible && (expanded = !expanded)"
            >
                <div class="flex min-w-0 items-start gap-3">
                    <span class="flex size-10 shrink-0 items-center justify-center rounded-lg bg-[#fbeee6] text-[#d98862] dark:bg-[#d98862]/15">
                        <Target class="size-5" />
                    </span>
                    <div class="min-w-0">
                        <h3 class="text-base leading-tight font-semibold">{{ goal.title }}</h3>
                        <p class="mt-1 flex flex-wrap items-center gap-x-1.5 text-sm text-muted-foreground">
                            <template v-if="goal.created_by">
                                <UserRound class="size-3.5" /> Care team: {{ goal.created_by }}
                            </template>
                            <template v-else>Care team goal</template>
                        </p>
                    </div>
                </div>
                <span class="inline-flex shrink-0 items-center gap-1.5 rounded-full px-2.5 py-1 text-xs font-medium" :class="statusTone[goal.status]">
                    <span class="size-1.5 rounded-full" :class="statusDot[goal.status]" /> {{ goal.status_label }}
                </span>
                <ChevronDown v-if="collapsible" class="mt-1 size-4 shrink-0 text-muted-foreground transition-transform" :class="{ 'rotate-180': expanded }" />
            </div>

            <template v-if="expanded">
            <p v-if="goal.notes" class="text-sm whitespace-pre-line text-muted-foreground">{{ goal.notes }}</p>

            <div class="grid gap-2 sm:grid-cols-[1fr_auto_1fr_auto_1fr] sm:gap-0">
                <template v-for="(item, index) in dates" :key="item.label">
                    <div class="flex items-center gap-3 rounded-lg border bg-muted/30 px-3 py-2.5">
                        <span class="flex size-8 shrink-0 items-center justify-center rounded-md bg-[#fbeee6] text-[#d98862] dark:bg-[#d98862]/15">
                            <component :is="item.icon" class="size-4" />
                        </span>
                        <div class="min-w-0 text-sm">
                            <div class="text-xs text-muted-foreground">{{ item.label }}</div>
                            <div class="flex flex-wrap items-center gap-x-2 gap-y-0.5 font-medium">
                                {{ item.value }}
                                <span
                                    v-if="item.label === 'Target' && daysLeft !== null"
                                    class="rounded-full bg-muted px-2 py-0.5 text-[11px] font-normal text-muted-foreground"
                                >
                                    {{ daysLeft === 0 ? 'Due today' : `${daysLeft} ${daysLeft === 1 ? 'day' : 'days'} remaining` }}
                                </span>
                                <span
                                    v-else-if="item.label === 'Target' && overdue"
                                    class="rounded-full bg-rose-100 px-2 py-0.5 text-[11px] font-normal text-rose-700 dark:bg-rose-950 dark:text-rose-300"
                                >
                                    Past target
                                </span>
                            </div>
                        </div>
                    </div>
                    <div v-if="index < dates.length - 1" class="hidden h-px w-4 self-center bg-border sm:block" />
                </template>
            </div>

            <div>
                <div class="mb-1.5 flex items-center justify-between text-sm">
                    <span class="font-medium">Progress</span>
                    <span class="font-medium tabular-nums">{{ goal.progress }}%</span>
                </div>
                <div
                    class="h-2 overflow-hidden rounded-full bg-muted"
                    role="progressbar"
                    aria-label="Progress"
                    :aria-valuenow="goal.progress"
                    aria-valuemin="0"
                    aria-valuemax="100"
                >
                    <div class="h-full rounded-full bg-gradient-to-r from-[#f2b594] to-[#d98862] transition-all" :style="{ width: `${goal.progress}%` }" />
                </div>
                <p v-if="goal.checkins[0]?.note" class="mt-1.5 text-xs text-muted-foreground">Latest note: {{ goal.checkins[0].note }}</p>
            </div>
            </template>
        </div>

        <div v-if="expanded" class="flex flex-wrap items-center gap-2 border-t bg-muted/20 px-5 py-3">
            <Button type="button" size="sm" variant="ghost" class="-ml-2 text-[#8a4a2b] dark:text-[#f2b594]" :aria-expanded="showHistory" @click="showHistory = !showHistory">
                <History class="size-4" /> View progress log ({{ history.length }})
                <ChevronDown class="size-4 transition-transform" :class="{ 'rotate-180': showHistory }" />
            </Button>
            <div v-if="!readonly" class="ml-auto flex gap-2">
                <Button type="button" size="sm" variant="outline" @click="open('checkin')">
                    <Check class="size-4" /> Add check-in
                </Button>
                <Button type="button" size="sm" variant="outline" @click="open('edit')">
                    <Pencil class="size-4" /> Edit
                </Button>
            </div>
        </div>

        <div v-if="expanded" class="space-y-3 px-5 pb-5 empty:hidden">
        <form v-if="mode === 'checkin'" class="space-y-3 rounded-md border bg-muted/30 p-3" @submit.prevent="submitCheckin">
            <div class="grid gap-3 sm:grid-cols-[10rem_1fr]">
                <div class="grid gap-1.5">
                    <Label :for="`checkin-progress-${goal.id}`">Progress (%)</Label>
                    <Input
                        :id="`checkin-progress-${goal.id}`"
                        v-model.number="checkin.percent"
                        type="number"
                        inputmode="numeric"
                        min="0"
                        max="100"
                        step="1"
                        required
                    />
                    <InputError :message="(checkin.errors as Record<string, string>).progress" />
                </div>
                <div class="grid gap-1.5">
                    <Label :for="`checkin-note-${goal.id}`">How is it going? (optional)</Label>
                    <textarea :id="`checkin-note-${goal.id}`" v-model="checkin.note" rows="2" maxlength="1000" :class="textareaClass" />
                    <InputError :message="checkin.errors.note" />
                </div>
            </div>
            <p class="text-xs text-muted-foreground">Setting progress to 100% marks the goal achieved.</p>
            <div class="flex gap-2">
                <Button type="submit" size="sm" :disabled="checkin.processing">Save check-in</Button>
                <Button type="button" size="sm" variant="ghost" @click="mode = null">Cancel</Button>
            </div>
        </form>

        <form v-if="mode === 'edit'" class="space-y-3 rounded-md border bg-muted/30 p-3" @submit.prevent="submitEdit">
            <div class="grid gap-3 sm:grid-cols-2">
                <div class="grid gap-1.5 sm:col-span-2">
                    <Label :for="`edit-title-${goal.id}`">Goal</Label>
                    <Input :id="`edit-title-${goal.id}`" v-model="edit.title" required maxlength="200" />
                    <InputError :message="edit.errors.title" />
                </div>
                <div class="grid gap-1.5 sm:col-span-2">
                    <Label :for="`edit-notes-${goal.id}`">Details (optional)</Label>
                    <textarea :id="`edit-notes-${goal.id}`" v-model="edit.notes" rows="3" maxlength="2000" :class="textareaClass" />
                    <InputError :message="edit.errors.notes" />
                </div>
                <div class="grid gap-1.5">
                    <Label :for="`edit-start-${goal.id}`">Start date</Label>
                    <Input :id="`edit-start-${goal.id}`" v-model="edit.started_on" type="date" min="1900-01-02" required />
                    <InputError :message="edit.errors.started_on" />
                </div>
                <div class="grid gap-1.5">
                    <Label :for="`edit-target-${goal.id}`">Target date (optional)</Label>
                    <Input :id="`edit-target-${goal.id}`" v-model="edit.target_date" type="date" :min="edit.started_on" />
                    <InputError :message="edit.errors.target_date" />
                </div>
                <div class="grid gap-1.5">
                    <Label :for="`edit-status-${goal.id}`">Status</Label>
                    <select
                        :id="`edit-status-${goal.id}`"
                        v-model="edit.status"
                        class="h-9 rounded-md border border-input bg-transparent px-3 text-sm shadow-xs dark:bg-input/30"
                    >
                        <option v-for="option in statuses" :key="option.value" :value="option.value">{{ option.label }}</option>
                    </select>
                    <InputError :message="edit.errors.status" />
                </div>
                <div class="grid gap-1.5">
                    <Label :for="`edit-progress-${goal.id}`">Progress (%)</Label>
                    <Input :id="`edit-progress-${goal.id}`" v-model.number="edit.percent" type="number" inputmode="numeric" min="0" max="100" step="1" required />
                    <InputError :message="(edit.errors as Record<string, string>).progress" />
                </div>
            </div>
            <div class="flex gap-2">
                <Button type="submit" size="sm" :disabled="edit.processing">Save changes</Button>
                <Button type="button" size="sm" variant="ghost" @click="mode = null">Cancel</Button>
            </div>
        </form>

        <ol v-if="showHistory" class="space-y-3 rounded-lg border bg-muted/20 p-4 text-sm">
            <li v-for="item in history" :key="item.key" class="flex gap-3">
                <span class="mt-1.5 size-2 shrink-0 rounded-full bg-[#d98862]" />
                <div>
                    <div class="flex flex-wrap items-baseline gap-x-2">
                        <span class="font-medium">{{ item.on }}</span>
                        <span class="text-muted-foreground">{{ item.text }}</span>
                    </div>
                    <p v-if="item.note" class="whitespace-pre-line">{{ item.note }}</p>
                </div>
            </li>
        </ol>
        </div>
    </article>
</template>
