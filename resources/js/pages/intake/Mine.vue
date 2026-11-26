<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { show, start } from '@/routes/my-intake';

const props = defineProps<{
    linked: boolean;
    forms: {
        id: number;
        status: 'draft' | 'sent_to_patient' | 'completed';
        status_label: string;
        sent_at: string | null;
        submitted_at: string | null;
    }[];
}>();

const startForm = useForm({});
const hasOpenForm = () =>
    props.forms.some((form) => form.status !== 'completed');
</script>

<template>
    <Head title="Intake & Assessment" />

    <div class="flex h-full max-w-3xl flex-1 flex-col gap-6 p-4">
        <div>
            <h1 class="text-xl font-semibold">Intake & Assessment</h1>
            <p class="text-sm text-muted-foreground">
                Your medical history, lifestyle and the measurements you can
                take yourself. Your answers go only to your care team, who add
                your scores at your assessment.
            </p>
        </div>

        <div v-if="linked && !hasOpenForm()">
            <Button
                :disabled="startForm.processing"
                @click="startForm.post(start().url)"
            >
                Start my intake & assessment
            </Button>
        </div>

        <p
            v-if="!linked"
            class="rounded-lg border px-4 py-3 text-sm text-muted-foreground"
        >
            Your account isn't linked to a patient record yet. Please contact
            the clinic.
        </p>
        <p v-else-if="forms.length === 0" class="text-sm text-muted-foreground">
            You haven't started yet. Use the button above, or wait for your clinic to send you the form.
        </p>
        <ul v-else class="divide-y rounded-lg border text-sm">
            <li
                v-for="form in forms"
                :key="form.id"
                class="flex flex-wrap items-center justify-between gap-3 px-4 py-3"
            >
                <div>
                    <Badge
                        :variant="
                            form.status === 'sent_to_patient'
                                ? 'default'
                                : 'outline'
                        "
                    >
                        {{ form.status_label }}
                    </Badge>
                    <span class="ml-2 text-muted-foreground">
                        <template v-if="form.submitted_at">
                            Submitted {{ form.submitted_at }}
                        </template>
                        <template v-else-if="form.sent_at">
                            Sent {{ form.sent_at }}
                        </template>
                    </span>
                </div>
                <Button
                    size="sm"
                    :variant="
                        form.status === 'sent_to_patient'
                            ? 'default'
                            : 'outline'
                    "
                    as-child
                >
                    <Link :href="show(form.id)">
                        {{
                            form.status === 'sent_to_patient'
                                ? 'Fill it in'
                                : 'View'
                        }}
                    </Link>
                </Button>
            </li>
        </ul>
    </div>
</template>
