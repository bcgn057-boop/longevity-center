<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import { Eye, Mail, MessageCircle, TriangleAlert } from '@lucide/vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Label } from '@/components/ui/label';
import type { ConsentChannel } from '@/types';

const props = defineProps<{
    consent: ConsentChannel;
    grantUrl: string;
    withdrawUrl: string;
    // "agree" for the patient themselves, "confirmed" for staff.
    field: 'agree' | 'confirmed';
    checkboxLabel: string;
    // Staff read the wording to the patient; patients read it themselves.
    intro?: string;
}>();

const grantForm = useForm<Record<string, boolean>>({ [props.field]: false });
const withdrawForm = useForm({});

function grant(): void {
    grantForm.post(props.grantUrl, {
        preserveScroll: true,
        onSuccess: () => grantForm.reset(),
    });
}

function withdraw(): void {
    withdrawForm.delete(props.withdrawUrl, { preserveScroll: true });
}
</script>

<template>
    <div class="space-y-4 rounded-xl border bg-card p-5 text-sm shadow-xs">
        <div class="flex flex-wrap items-start justify-between gap-3">
            <div class="flex items-start gap-3">
                <span
                    class="flex size-9 shrink-0 items-center justify-center rounded-lg"
                    :class="consent.channel === 'mail' ? 'bg-[#fbeee6] text-[#d98862] dark:bg-[#d98862]/15' : 'bg-emerald-50 text-emerald-600 dark:bg-emerald-950 dark:text-emerald-300'"
                >
                    <Mail v-if="consent.channel === 'mail'" class="size-[18px]" aria-hidden="true" />
                    <MessageCircle v-else class="size-[18px]" aria-hidden="true" />
                </span>
                <div>
                    <div class="leading-tight font-semibold">{{ consent.label }} reminders</div>
                    <div class="mt-0.5 flex items-center gap-1.5 text-xs text-muted-foreground">
                        {{ consent.destination ?? 'No address on record' }}
                        <Eye v-if="consent.destination" class="size-3.5" aria-hidden="true" />
                    </div>
                </div>
            </div>
            <span
                class="inline-flex items-center gap-1.5 rounded-full border px-2.5 py-0.5 text-xs font-medium"
                :class="
                    consent.active && !consent.destination_changed
                        ? 'border-emerald-200 bg-emerald-50 text-emerald-700 dark:border-emerald-900 dark:bg-emerald-950 dark:text-emerald-300'
                        : consent.destination_changed
                          ? 'border-amber-200 bg-amber-50 text-amber-800 dark:border-amber-900 dark:bg-amber-950 dark:text-amber-300'
                          : 'bg-muted text-muted-foreground'
                "
            >
                <span
                    class="size-1.5 rounded-full"
                    :class="consent.active && !consent.destination_changed ? 'bg-emerald-500' : consent.destination_changed ? 'bg-amber-500' : 'bg-stone-400'"
                />
                {{
                    consent.active
                        ? consent.destination_changed
                            ? 'Paused: address changed'
                            : 'On'
                        : 'Off'
                }}
            </span>
        </div>

        <p v-if="consent.active" class="text-xs text-muted-foreground">
            Agreed {{ consent.consented_at }} ({{
                consent.source === 'self'
                    ? 'by the patient'
                    : 'recorded by staff'
            }}, wording version {{ consent.consent_version }}).
        </p>

        <p
            v-if="consent.destination_changed"
            class="flex items-start gap-2 rounded-lg border border-red-200 bg-red-50 px-3 py-2.5 text-xs text-red-700 dark:border-red-900 dark:bg-red-950/40 dark:text-red-300"
        >
            <TriangleAlert class="mt-0.5 size-3.5 shrink-0" aria-hidden="true" />
            <span>
                The
                {{ consent.channel === 'mail' ? 'email address' : 'phone number' }}
                has changed since consent was given. Nothing is sent until
                consent is given again for the new address.
            </span>
        </p>

        <template v-if="!consent.active || consent.destination_changed">
            <p v-if="intro" class="text-xs text-muted-foreground">
                {{ intro }}
            </p>
            <blockquote class="rounded-r-lg border-l-4 border-amber-300 bg-muted/40 px-3.5 py-3 text-xs leading-relaxed text-muted-foreground">
                {{ consent.wording }}
            </blockquote>
            <div class="flex items-start gap-2">
                <Checkbox
                    :id="`${field}-${consent.channel}`"
                    v-model="grantForm[field]"
                />
                <Label :for="`${field}-${consent.channel}`" class="font-normal">
                    {{ checkboxLabel }}
                </Label>
            </div>
            <InputError :message="grantForm.errors[field]" />
        </template>

        <div class="flex flex-wrap gap-2">
            <Button
                v-if="!consent.active || consent.destination_changed"
                size="sm"
                :disabled="grantForm.processing || !consent.destination"
                @click="grant"
            >
                Turn on {{ consent.label }} reminders
            </Button>
            <Button
                v-if="consent.active"
                variant="outline"
                size="sm"
                :disabled="withdrawForm.processing"
                @click="withdraw"
            >
                Turn off {{ consent.label }} reminders
            </Button>
        </div>
    </div>
</template>
