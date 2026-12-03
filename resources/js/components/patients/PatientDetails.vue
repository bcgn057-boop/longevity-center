<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { Check, CircleCheck, Copy, HeartPulse, IdCard, Mail, MapPin, Phone, Plus, Stethoscope } from '@lucide/vue';
import { ref } from 'vue';
import { Button } from '@/components/ui/button';
import { relationshipLabel } from '@/lib/relationships';
import { edit } from '@/routes/patients';
import type { Patient } from '@/types';

defineProps<{
    patient: Patient;
    // Whether the viewer may change the record.
    canUpdate?: boolean;
}>();

const copied = ref<string | null>(null);

async function copy(key: string, value: string | null | undefined): Promise<void> {
    if (!value) {
        return;
    }

    await navigator.clipboard?.writeText(value);
    copied.value = key;
    setTimeout(() => (copied.value = null), 1500);
}

const initials = (name: string) =>
    name
        .split(/\s+/)
        .filter(Boolean)
        .slice(0, 2)
        .map((part) => part[0].toUpperCase())
        .join('');

const card = 'rounded-xl border bg-card p-5 shadow-xs';
const tile = 'rounded-lg border bg-muted/30 px-3.5 py-3';
</script>

<template>
    <div class="space-y-5">
        <section :class="card">
            <div class="mb-4 flex items-start justify-between gap-3">
                <div class="flex items-start gap-3">
                    <span class="flex size-9 shrink-0 items-center justify-center rounded-lg bg-[#fbeee6] text-[#d98862] dark:bg-[#d98862]/15">
                        <IdCard class="size-[18px]" aria-hidden="true" />
                    </span>
                    <div>
                        <h2 class="leading-tight font-semibold">Personal details &amp; contact</h2>
                        <p class="mt-0.5 text-xs text-muted-foreground">Demographics, identifiers &amp; direct communication channels</p>
                    </div>
                </div>
                <Link v-if="canUpdate" :href="edit(patient.id)" class="text-xs font-medium text-muted-foreground hover:text-foreground">Update</Link>
            </div>

            <dl class="grid gap-2.5 sm:grid-cols-3">
                <div :class="tile">
                    <dt class="text-xs text-muted-foreground">Medical record number</dt>
                    <dd class="mt-1 flex items-center justify-between gap-2 text-sm font-semibold">
                        <span class="rounded-md border bg-background px-2 py-0.5">{{ patient.medical_record_number ?? '—' }}</span>
                        <button
                            v-if="patient.medical_record_number"
                            type="button"
                            class="text-muted-foreground hover:text-foreground focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                            aria-label="Copy record number"
                            @click="copy('mrn', patient.medical_record_number)"
                        >
                            <Check v-if="copied === 'mrn'" class="size-3.5 text-emerald-600" aria-hidden="true" />
                            <Copy v-else class="size-3.5" aria-hidden="true" />
                        </button>
                    </dd>
                </div>
                <div :class="tile">
                    <dt class="text-xs text-muted-foreground">Sex at birth</dt>
                    <dd class="mt-1 text-sm font-semibold">{{ patient.sex_label }}</dd>
                </div>
                <div :class="tile">
                    <dt class="text-xs text-muted-foreground">Date of birth</dt>
                    <dd class="mt-1 text-sm font-semibold">
                        {{ patient.date_of_birth }} <span class="font-normal text-muted-foreground">({{ patient.age }} years)</span>
                    </dd>
                </div>
            </dl>

            <div class="mt-5 mb-2.5 text-[11px] font-medium tracking-wider text-muted-foreground uppercase">Contact</div>
            <dl class="grid gap-2.5 sm:grid-cols-2">
                <div :class="tile">
                    <div class="flex items-start gap-2.5">
                        <Mail class="mt-0.5 size-4 shrink-0 text-muted-foreground" aria-hidden="true" />
                        <div class="min-w-0 flex-1">
                            <dt class="text-xs text-muted-foreground">Email</dt>
                            <dd class="mt-0.5 text-sm break-all">{{ patient.email || '—' }}</dd>
                        </div>
                        <button
                            v-if="patient.email"
                            type="button"
                            class="text-muted-foreground hover:text-foreground focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                            aria-label="Copy email"
                            @click="copy('email', patient.email)"
                        >
                            <Check v-if="copied === 'email'" class="size-3.5 text-emerald-600" aria-hidden="true" />
                            <Copy v-else class="size-3.5" aria-hidden="true" />
                        </button>
                    </div>
                </div>
                <div :class="tile">
                    <div class="flex items-start gap-2.5">
                        <Phone class="mt-0.5 size-4 shrink-0 text-muted-foreground" aria-hidden="true" />
                        <div class="min-w-0 flex-1">
                            <dt class="text-xs text-muted-foreground">Phone</dt>
                            <dd class="mt-0.5 text-sm">{{ patient.phone || '—' }}</dd>
                        </div>
                        <button
                            v-if="patient.phone"
                            type="button"
                            class="text-muted-foreground hover:text-foreground focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                            aria-label="Copy phone"
                            @click="copy('phone', patient.phone)"
                        >
                            <Check v-if="copied === 'phone'" class="size-3.5 text-emerald-600" aria-hidden="true" />
                            <Copy v-else class="size-3.5" aria-hidden="true" />
                        </button>
                    </div>
                </div>
                <div :class="[tile, 'sm:col-span-2']">
                    <div class="flex items-start gap-2.5">
                        <MapPin class="mt-0.5 size-4 shrink-0 text-muted-foreground" aria-hidden="true" />
                        <div class="min-w-0 flex-1">
                            <dt class="text-xs text-muted-foreground">Address</dt>
                            <dd class="mt-0.5 text-sm whitespace-pre-line">{{ patient.address || '—' }}</dd>
                        </div>
                        <button
                            v-if="patient.address"
                            type="button"
                            class="text-muted-foreground hover:text-foreground focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                            aria-label="Copy address"
                            @click="copy('address', patient.address)"
                        >
                            <Check v-if="copied === 'address'" class="size-3.5 text-emerald-600" aria-hidden="true" />
                            <Copy v-else class="size-3.5" aria-hidden="true" />
                        </button>
                    </div>
                </div>
            </dl>
        </section>

        <!-- Only rendered when the server sent medical fields at all. -->
        <section v-if="'medical_history' in patient" :class="card">
            <div class="mb-4 flex items-start gap-3">
                <span class="flex size-9 shrink-0 items-center justify-center rounded-lg bg-[#fbeee6] text-[#d98862] dark:bg-[#d98862]/15">
                    <Stethoscope class="size-[18px]" aria-hidden="true" />
                </span>
                <div>
                    <h2 class="leading-tight font-semibold">Medical information</h2>
                    <p class="mt-0.5 text-xs text-muted-foreground">Clinical summary &amp; documented allergies</p>
                </div>
            </div>

            <div class="text-xs text-muted-foreground">Medical history</div>
            <div :class="[tile, 'mt-1.5 text-sm whitespace-pre-line']">{{ patient.medical_history || '—' }}</div>

            <div class="mt-4 flex items-center justify-between gap-3 border-t pt-4">
                <div>
                    <div class="text-xs text-muted-foreground">Allergies</div>
                    <div v-if="patient.allergies" class="mt-1 text-sm font-semibold whitespace-pre-line">{{ patient.allergies }}</div>
                </div>
                <span
                    v-if="!patient.allergies"
                    class="inline-flex items-center gap-1.5 rounded-full border border-emerald-200 bg-emerald-50 px-3 py-1 text-xs font-semibold text-emerald-700 dark:border-emerald-900 dark:bg-emerald-950 dark:text-emerald-300"
                >
                    <CircleCheck class="size-3.5" aria-hidden="true" /> None recorded
                </span>
            </div>
        </section>

        <section :class="card">
            <div class="mb-4 flex items-start justify-between gap-3">
                <div class="flex items-start gap-3">
                    <span class="flex size-9 shrink-0 items-center justify-center rounded-lg bg-[#fbeee6] text-[#d98862] dark:bg-[#d98862]/15">
                        <HeartPulse class="size-[18px]" aria-hidden="true" />
                    </span>
                    <div>
                        <h2 class="leading-tight font-semibold">Emergency contacts</h2>
                        <p class="mt-0.5 text-xs text-muted-foreground">Authorized next of kin &amp; urgent contact person</p>
                    </div>
                </div>
                <Button v-if="canUpdate" variant="outline" size="sm" as-child>
                    <Link :href="edit(patient.id)"><Plus class="size-3.5" /> Add contact</Link>
                </Button>
            </div>

            <p v-if="patient.emergency_contacts.length === 0" class="text-sm text-muted-foreground">No emergency contacts.</p>
            <ul v-else class="grid gap-3 sm:grid-cols-2">
                <li v-for="(contact, index) in patient.emergency_contacts" :key="index" class="rounded-xl border bg-muted/20 p-4 text-sm">
                    <div class="flex items-start gap-3">
                        <span class="flex size-8 shrink-0 items-center justify-center rounded-full border bg-background text-xs font-semibold">
                            {{ initials(contact.name) }}
                        </span>
                        <div>
                            <div class="leading-tight font-semibold">{{ contact.name }}</div>
                            <span
                                v-if="contact.relationship"
                                class="mt-1 inline-block rounded-md bg-[#fbeee6] px-2 py-0.5 text-[11px] font-medium text-[#8a4a2b] dark:bg-[#d98862]/15 dark:text-[#f2b594]"
                            >
                                {{ relationshipLabel(contact.relationship) }}
                            </span>
                        </div>
                    </div>
                    <div class="mt-3 space-y-1.5 border-t pt-3 text-xs">
                        <div class="flex items-center gap-2"><Phone class="size-3.5 text-muted-foreground" aria-hidden="true" /> {{ contact.phone }}</div>
                        <div v-if="contact.email" class="flex items-center gap-2"><Mail class="size-3.5 text-muted-foreground" aria-hidden="true" /> {{ contact.email }}</div>
                    </div>
                </li>
            </ul>
        </section>
    </div>
</template>
