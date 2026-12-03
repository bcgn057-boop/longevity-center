<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';
import { CircleCheck, ClipboardCheck, ClipboardPen, Clock, Eye, Pencil, ShieldCheck } from '@lucide/vue';
import { Button } from '@/components/ui/button';
import { show, start } from '@/routes/my-intake';

const props = defineProps<{
    linked: boolean;
    forms: {
        id: number;
        status: 'draft' | 'sent_to_patient' | 'completed';
        status_label: string;
        doctor: string | null;
        sent_at: string | null;
        submitted_at: string | null;
    }[];
}>();

const startForm = useForm({});
const hasOpenForm = () => props.forms.some((form) => form.status !== 'completed');
</script>

<template>
    <Head title="Intake & Assessment" />

    <div class="flex h-full max-w-4xl flex-1 flex-col gap-6 p-4">
        <div class="flex flex-wrap items-start justify-between gap-3">
            <div>
                <h1 class="text-2xl font-semibold tracking-tight">Intake &amp; Assessment</h1>
                <p class="mt-1 max-w-2xl text-sm text-muted-foreground">
                    Your medical history, lifestyle and the measurements you can take yourself. Your answers go only to
                    your care team, who add your scores at your assessment.
                </p>
            </div>
            <Button v-if="linked && !hasOpenForm()" :disabled="startForm.processing" @click="startForm.post(start().url)">
                Start my intake &amp; assessment
            </Button>
        </div>

        <div class="space-y-5 rounded-2xl border border-[#f2d3c1] bg-[#fbeee6]/60 p-6 dark:border-[#5a3a28] dark:bg-[#3a2418]/30">
            <p v-if="!linked" class="rounded-lg border px-4 py-3 text-sm text-muted-foreground">
                Your account isn't linked to a patient record yet. Please contact the clinic.
            </p>
            <p v-else-if="forms.length === 0" class="rounded-xl border border-dashed p-8 text-center text-sm text-muted-foreground">
                You haven't started yet. Use the button above, or wait for your clinic to send you the form.
            </p>

            <ul v-else class="space-y-4">
                <li v-for="form in forms" :key="form.id" class="overflow-hidden rounded-xl border bg-card shadow-xs">
                    <div class="flex flex-wrap items-center justify-between gap-3 px-5 py-4">
                        <div class="flex items-center gap-3">
                            <span
                                class="flex size-10 shrink-0 items-center justify-center rounded-lg"
                                :class="form.status === 'completed' ? 'bg-emerald-100 text-emerald-600 dark:bg-emerald-950 dark:text-emerald-300' : 'bg-[#fbeee6] text-[#d98862] dark:bg-[#d98862]/15'"
                            >
                                <ClipboardCheck v-if="form.status === 'completed'" class="size-5" aria-hidden="true" />
                                <ClipboardPen v-else class="size-5" aria-hidden="true" />
                            </span>
                            <div>
                                <h2 class="font-semibold">Intake Questionnaire &amp; Health Assessment</h2>
                                <p class="text-sm text-muted-foreground">
                                    <template v-if="form.status === 'completed'">Submitted {{ form.submitted_at }}</template>
                                    <template v-else>Please complete this form before your clinic visit.</template>
                                </p>
                            </div>
                        </div>

                        <Button v-if="form.status !== 'completed'" as-child>
                            <Link :href="show(form.id)"><Pencil class="size-4" /> {{ form.status === 'sent_to_patient' ? 'Fill it in' : 'Continue' }}</Link>
                        </Button>
                        <Button v-else variant="outline" as-child>
                            <Link :href="show(form.id)"><Eye class="size-4" /> View</Link>
                        </Button>
                    </div>

                    <div class="flex flex-wrap items-center gap-x-3 gap-y-1.5 border-t px-5 py-3 text-sm text-muted-foreground">
                        <span
                            v-if="form.status === 'completed'"
                            class="inline-flex items-center gap-1.5 rounded-full bg-emerald-100 px-2.5 py-1 text-xs font-medium text-emerald-800 dark:bg-emerald-950 dark:text-emerald-300"
                        >
                            <CircleCheck class="size-3.5" aria-hidden="true" /> Completed
                        </span>
                        <span
                            v-else
                            class="inline-flex items-center gap-1.5 rounded-full bg-[#fbeee6] px-2.5 py-1 text-xs font-medium text-[#8a4a2b] dark:bg-[#d98862]/15 dark:text-[#f2b594]"
                        >
                            <Clock class="size-3.5" aria-hidden="true" /> {{ form.status === 'sent_to_patient' ? 'Sent to you' : 'In progress' }}
                        </span>

                        <template v-if="form.status === 'completed'">
                            <span>Submitted {{ form.submitted_at }}</span>
                            <template v-if="form.doctor"><span aria-hidden="true">•</span><span>{{ form.doctor }}</span></template>
                        </template>
                        <template v-else>
                            <span v-if="form.sent_at">Sent {{ form.sent_at }}</span>
                            <template v-if="form.status === 'sent_to_patient'"><span aria-hidden="true">•</span><span>Needs your response</span></template>
                        </template>
                    </div>
                </li>
            </ul>

            <p class="flex items-start gap-2 rounded-lg border bg-muted/30 px-4 py-3 text-sm text-muted-foreground">
                <ShieldCheck class="mt-0.5 size-4 shrink-0" aria-hidden="true" />
                Your data is encrypted and shared securely only with your clinical care team. Scores and doctor notes are added during your live assessment.
            </p>
        </div>
    </div>
</template>
