<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import { Check, ChevronDown, Pencil } from '@lucide/vue';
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
}>();

const textareaClass =
    'w-full min-w-0 rounded-md border border-input bg-transparent px-3 py-2 text-base shadow-xs outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50 md:text-sm dark:bg-input/30';

const statuses: { value: GoalStatus; label: string }[] = [
    { value: 'active', label: 'In progress' },
    { value: 'paused', label: 'On hold' },
    { value: 'achieved', label: 'Achieved' },
    { value: 'dropped', label: 'Dropped' },
];

const statusTone: Record<GoalStatus, string> = {
    active: 'bg-stone-100 text-stone-700 dark:bg-stone-800 dark:text-stone-300',
    achieved: 'bg-emerald-100 text-emerald-800 dark:bg-emerald-950 dark:text-emerald-300',
    paused: 'bg-amber-100 text-amber-800 dark:bg-amber-950 dark:text-amber-300',
    dropped: 'bg-rose-100 text-rose-800 dark:bg-rose-950 dark:text-rose-300',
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

const dates = computed(() => {
    const list = [
        { label: 'Registered', value: day(props.goal.registered_on) },
        { label: 'Started', value: day(props.goal.started_on) },
        { label: 'Target', value: day(props.goal.target_date) },
    ];

    if (props.goal.achieved_on) {
        list.push({ label: 'Achieved', value: day(props.goal.achieved_on) });
    }

    return list;
});

const checkin = useForm({ progress: props.goal.progress, note: '' });
const edit = useForm({
    title: props.goal.title,
    notes: props.goal.notes ?? '',
    started_on: props.goal.started_on,
    target_date: props.goal.target_date ?? '',
    status: props.goal.status as GoalStatus,
    progress: props.goal.progress,
});

function submitCheckin(): void {
    checkin.post(props.urls!.checkin(props.goal.id), {
        preserveScroll: true,
        onSuccess: () => {
            checkin.reset('note');
            mode.value = null;
        },
    });
}

function submitEdit(): void {
    edit.transform((data) => ({ ...data, target_date: data.target_date || null })).put(
        props.urls!.update(props.goal.id),
        { preserveScroll: true, onSuccess: () => (mode.value = null) },
    );
}

function open(next: 'checkin' | 'edit'): void {
    if (mode.value === next) {
        mode.value = null;

        return;
    }

    checkin.progress = props.goal.progress;
    mode.value = next;
}
</script>

<template>
    <article class="space-y-3 rounded-lg border p-4">
        <div class="flex flex-wrap items-start justify-between gap-2">
            <div class="min-w-0">
                <h3 class="inline-block rounded-md border-l-4 border-[#d98862] bg-[#fbeee6] px-3 py-1 text-base font-semibold text-[#8a4a2b] dark:bg-[#d98862]/15 dark:text-[#f2b594]">{{ goal.title }}</h3>
                <p v-if="goal.notes" class="mt-1.5 text-sm whitespace-pre-line text-muted-foreground">{{ goal.notes }}</p>
            </div>
            <span class="rounded-full px-2.5 py-0.5 text-xs font-medium" :class="statusTone[goal.status]">
                {{ goal.status_label }}
            </span>
        </div>

        <dl class="flex flex-wrap gap-x-6 gap-y-1 text-xs">
            <div v-for="item in dates" :key="item.label">
                <dt class="text-muted-foreground">{{ item.label }}</dt>
                <dd class="font-medium">{{ item.value }}</dd>
            </div>
            <div v-if="overdue" class="self-end text-rose-700 dark:text-rose-300">Past the target date</div>
        </dl>

        <div class="flex items-center gap-3 text-xs text-muted-foreground">
            <div
                class="h-2 flex-1 overflow-hidden rounded-full bg-muted"
                role="progressbar"
                aria-label="Progress"
                :aria-valuenow="goal.progress"
                aria-valuemin="0"
                aria-valuemax="100"
            >
                <div class="h-full rounded-full bg-gradient-to-r from-[#f2b594] to-[#d98862] transition-all" :style="{ width: `${goal.progress}%` }" />
            </div>
            <span class="w-10 text-right font-medium tabular-nums text-foreground">{{ goal.progress }}%</span>
        </div>

        <div class="flex flex-wrap items-center gap-2">
            <Button v-if="!readonly" type="button" size="sm" variant="outline" @click="open('checkin')">
                <Check class="size-4" /> Add check-in
            </Button>
            <Button v-if="!readonly" type="button" size="sm" variant="ghost" @click="open('edit')">
                <Pencil class="size-4" /> Edit
            </Button>
            <Button
                v-if="goal.checkins.length"
                type="button"
                size="sm"
                variant="ghost"
                class="ml-auto"
                :aria-expanded="showHistory"
                @click="showHistory = !showHistory"
            >
                History ({{ goal.checkins.length }})
                <ChevronDown class="size-4 transition-transform" :class="{ 'rotate-180': showHistory }" />
            </Button>
        </div>

        <form v-if="mode === 'checkin'" class="space-y-3 rounded-md border bg-muted/30 p-3" @submit.prevent="submitCheckin">
            <div class="grid gap-3 sm:grid-cols-[10rem_1fr]">
                <div class="grid gap-1.5">
                    <Label :for="`checkin-progress-${goal.id}`">Progress (%)</Label>
                    <Input
                        :id="`checkin-progress-${goal.id}`"
                        v-model.number="checkin.progress"
                        type="number"
                        inputmode="numeric"
                        min="0"
                        max="100"
                        step="1"
                        required
                    />
                    <InputError :message="checkin.errors.progress" />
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
                    <Input :id="`edit-progress-${goal.id}`" v-model.number="edit.progress" type="number" inputmode="numeric" min="0" max="100" step="1" required />
                    <InputError :message="edit.errors.progress" />
                </div>
            </div>
            <div class="flex gap-2">
                <Button type="submit" size="sm" :disabled="edit.processing">Save changes</Button>
                <Button type="button" size="sm" variant="ghost" @click="mode = null">Cancel</Button>
            </div>
        </form>

        <ol v-if="showHistory" class="space-y-2 border-l-2 pl-4 text-sm">
            <li v-for="item in goal.checkins" :key="item.id">
                <div class="flex flex-wrap items-baseline gap-x-2 text-xs text-muted-foreground">
                    <span class="font-medium text-foreground">{{ day(item.on) }}</span>
                    <span class="tabular-nums">{{ item.progress }}%</span>
                    <span v-if="item.by">· {{ item.by }}</span>
                </div>
                <p v-if="item.note" class="whitespace-pre-line">{{ item.note }}</p>
            </li>
        </ol>
    </article>
</template>
