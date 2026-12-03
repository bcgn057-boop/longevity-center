<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import { Bell, CalendarClock, Lock, RotateCcw, User, X } from '@lucide/vue';
import { computed, ref } from 'vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { cancel } from '@/routes/care-reminders';
import { store } from '@/routes/patients/care-reminders';
import type { CareReminderItem } from '@/types';

const props = defineProps<{
    patientId: number;
    reminders: CareReminderItem[];
    hasAccount: boolean;
}>();

const textareaClass =
    'w-full min-w-0 rounded-md border border-input bg-transparent px-3 py-2 text-base shadow-xs outline-none placeholder:text-muted-foreground focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50 md:text-sm dark:bg-input/30';

const form = useForm({ title: '', message: '', date: '', time: '09:00' });
const cancelForm = useForm({});

function submit(): void {
    form.post(store(props.patientId).url, {
        preserveScroll: true,
        onSuccess: () => form.reset(),
    });
}

const tab = ref<'all' | 'scheduled' | 'sent' | 'cancelled'>('all');
const tabs = [
    { key: 'all' as const, label: 'All reminders' },
    { key: 'scheduled' as const, label: 'Active' },
    { key: 'sent' as const, label: 'Sent' },
    { key: 'cancelled' as const, label: 'Cancelled' },
];
const count = (key: string) => (key === 'all' ? props.reminders.length : props.reminders.filter((item) => item.status === key).length);
const visible = computed(() => (tab.value === 'all' ? props.reminders : props.reminders.filter((item) => item.status === tab.value)));

const pill: Record<string, string> = {
    scheduled: 'bg-[#fbeee6] text-[#8a4a2b] dark:bg-[#d98862]/15 dark:text-[#f2b594]',
    sent: 'bg-emerald-100 text-emerald-800 dark:bg-emerald-950 dark:text-emerald-300',
    cancelled: 'bg-muted text-muted-foreground',
};

// Re-schedule starts a new reminder from a cancelled one.
function reschedule(reminder: CareReminderItem): void {
    form.title = reminder.title;
    form.message = reminder.message ?? '';
    form.date = '';
    document.getElementById('care-title')?.scrollIntoView({ behavior: 'smooth', block: 'center' });
    document.getElementById('care-date')?.focus({ preventScroll: true });
}

function cancelReminder(id: number): void {
    cancelForm.post(cancel(id).url, { preserveScroll: true });
}
</script>

<template>
    <section class="space-y-5">
        <div>
            <h2 class="text-2xl font-semibold tracking-tight">Care reminders</h2>
            <p class="mt-1 text-sm text-muted-foreground">
                The text is only shown in the patient portal. Email and WhatsApp
                only tell the patient there is a new message.
            </p>
        </div>

        <div class="space-y-5 rounded-2xl border border-[#f2d3c1] bg-[#fbeee6]/60 p-6 dark:border-[#5a3a28] dark:bg-[#3a2418]/30">
            <div class="inline-flex flex-wrap gap-1 rounded-lg bg-muted/60 p-1 text-sm" role="tablist" aria-label="Reminders">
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

            <div class="overflow-hidden rounded-xl border bg-card shadow-xs">
                <div class="flex items-center gap-2 border-b bg-muted/20 px-5 py-3 font-semibold">
                    <Bell class="size-4 text-[#d98862]" /> Care reminders
                </div>

                <p v-if="visible.length === 0" class="px-5 py-8 text-center text-sm text-muted-foreground">
                    {{ reminders.length === 0 ? 'No reminders yet.' : 'No reminders here.' }}
                </p>

                <ul v-else class="divide-y">
                    <li
                        v-for="reminder in visible"
                        :key="reminder.id"
                        class="flex flex-wrap items-start justify-between gap-3 px-5 py-4"
                        :class="reminder.status === 'cancelled' && 'bg-muted/30'"
                    >
                        <div class="min-w-0 space-y-1.5 text-sm">
                            <div class="font-semibold">{{ reminder.title }}</div>
                            <div v-if="reminder.message" class="whitespace-pre-line text-muted-foreground">{{ reminder.message }}</div>
                            <div class="flex flex-wrap items-center gap-x-3 gap-y-1.5 text-xs text-muted-foreground">
                                <span class="inline-flex items-center rounded-full px-2.5 py-0.5 font-medium" :class="pill[reminder.status]">
                                    {{ reminder.status_label }}
                                </span>
                                <span class="flex items-center gap-1"><CalendarClock class="size-3.5" /> Due {{ reminder.due }}</span>
                                <span v-if="reminder.created_by" class="flex items-center gap-1">
                                    <User class="size-3.5" /> {{ reminder.status === 'scheduled' ? 'Scheduled' : 'Created' }} by {{ reminder.created_by }}
                                </span>
                            </div>
                        </div>
                        <Button
                            v-if="reminder.status === 'scheduled'"
                            variant="outline"
                            size="sm"
                            class="text-red-600 hover:text-red-700"
                            :disabled="cancelForm.processing"
                            @click="cancelReminder(reminder.id)"
                        >
                            <X class="size-4" /> Cancel
                        </Button>
                        <Button v-else-if="reminder.status === 'cancelled' && hasAccount" variant="outline" size="sm" @click="reschedule(reminder)">
                            <RotateCcw class="size-4" /> Re-schedule
                        </Button>
                    </li>
                </ul>
            </div>

            <p v-if="!hasAccount" class="text-sm text-muted-foreground">
                Link a portal account to send care reminders.
            </p>

            <form v-else class="overflow-hidden rounded-xl border bg-card shadow-xs" @submit.prevent="submit">
                <div class="flex items-center gap-2 border-b bg-muted/20 px-5 py-3 font-semibold">
                    <Bell class="size-4 text-[#d98862]" /> Schedule a new reminder
                </div>
                <div class="space-y-4 p-5">
                    <div class="grid gap-1.5">
                        <Label for="care-title">Title</Label>
                        <p class="-mt-1 text-xs text-muted-foreground">Visible to patient</p>
                        <Input id="care-title" v-model="form.title" required maxlength="120" placeholder="e.g. Book your follow-up blood test" />
                        <InputError :message="form.errors.title" />
                    </div>
                    <div class="grid gap-1.5">
                        <Label for="care-message">Message (optional)</Label>
                        <p class="-mt-1 text-xs text-muted-foreground">Text visible only inside the patient portal</p>
                        <textarea
                            id="care-message"
                            v-model="form.message"
                            rows="3"
                            maxlength="1000"
                            placeholder="Enter reminder message details for the patient…"
                            :class="textareaClass"
                        />
                        <InputError :message="form.errors.message" />
                    </div>
                    <div class="flex flex-wrap items-end gap-3">
                        <div class="grid gap-1.5">
                            <Label for="care-date">Send on</Label>
                            <Input id="care-date" v-model="form.date" type="date" required />
                            <InputError :message="form.errors.date" />
                        </div>
                        <div class="grid gap-1.5">
                            <Label for="care-time">At</Label>
                            <Input id="care-time" v-model="form.time" type="time" step="300" required />
                            <InputError :message="form.errors.time" />
                        </div>
                        <Button type="submit" :disabled="form.processing">
                            <Bell class="size-4" /> Schedule reminder
                        </Button>
                        <Button type="button" variant="outline" @click="form.reset(); form.clearErrors()">
                            <X class="size-4" /> Cancel
                        </Button>
                    </div>
                    <p class="flex items-center gap-2 rounded-md bg-muted/50 px-3 py-2 text-xs text-muted-foreground">
                        <Lock class="size-3.5 shrink-0" />
                        <span>
                            <span class="font-medium text-foreground">Delivery channels:</span>
                            Full message displayed in the patient portal · Notification alerts via email and WhatsApp
                        </span>
                    </p>
                    <InputError :message="(cancelForm.errors as Record<string, string>).status" />
                </div>
            </form>
        </div>
    </section>
</template>
