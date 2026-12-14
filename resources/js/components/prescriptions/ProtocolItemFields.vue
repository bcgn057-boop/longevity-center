<script setup lang="ts">
import { computed } from 'vue';
import InputError from '@/components/InputError.vue';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { fieldsFor, selectClass, textareaClass } from '@/lib/prescriptions';
import type { PrescriptionOptions, ProtocolItemRow } from '@/types';

const props = defineProps<{
    options: PrescriptionOptions;
    errors: Record<string, string | undefined>;
    // Prefix of this row's error keys, e.g. "items.0."
    errorPrefix?: string;
    idPrefix: string;
}>();

const row = defineModel<ProtocolItemRow>({ required: true });

// Older protocols may hold a type that is no longer offered (sleep, other).
// Keep it in the list so an item being edited still shows its own type.
const typeOptions = computed(() => {
    const known = props.options.types.some((option) => option.value === row.value.type);

    return known || row.value.type === ''
        ? props.options.types
        : [...props.options.types, { value: row.value.type, label: row.value.type.charAt(0).toUpperCase() + row.value.type.slice(1) }];
});

const isTherapy = computed(() => row.value.type === 'therapy');

const fields = computed(() => fieldsFor(row.value.type));

// A therapy is picked from the clinic's list, so a name typed for another
// type cannot carry over to it (and the other way round). Fields the new
// type does not use are cleared, so nothing hidden is saved.
function typeChanged(): void {
    const listed = props.options.therapies.includes(row.value.name);

    if ((isTherapy.value && !listed) || (!isTherapy.value && listed)) {
        row.value.name = '';
    }

    if (!fields.value.dose) {
        row.value.dosage = '';
    }

    if (!fields.value.frequency) {
        // Not scheduled: reference material the patient reads, not ticks off.
        row.value.frequency = 'as_needed';
    } else if (row.value.frequency === 'as_needed') {
        row.value.frequency = 'daily';
    }
}

function error(field: keyof ProtocolItemRow): string | undefined {
    return props.errors[`${props.errorPrefix ?? ''}${field}`];
}
</script>

<template>
    <div class="grid gap-3 sm:grid-cols-2">
        <div class="grid gap-2">
            <Label :for="`${idPrefix}-type`">Type</Label>
            <select
                :id="`${idPrefix}-type`"
                v-model="row.type"
                :class="selectClass"
                @change="typeChanged"
            >
                <option
                    v-for="option in typeOptions"
                    :key="option.value"
                    :value="option.value"
                >
                    {{ option.label }}
                </option>
            </select>
            <InputError :message="error('type')" />
        </div>
        <div class="grid gap-2">
            <Label :for="`${idPrefix}-name`">{{ fields.name.label }}</Label>
            <select
                v-if="isTherapy"
                :id="`${idPrefix}-name`"
                v-model="row.name"
                :class="selectClass"
            >
                <option value="" disabled>Select a therapy</option>
                <option v-for="therapy in options.therapies" :key="therapy" :value="therapy">
                    {{ therapy }}
                </option>
            </select>
            <Input
                v-else
                :id="`${idPrefix}-name`"
                v-model="row.name"
                maxlength="120"
                :placeholder="fields.name.placeholder"
            />
            <InputError :message="error('name')" />
        </div>
        <div v-if="fields.dose" class="grid gap-2">
            <Label :for="`${idPrefix}-dosage`">{{ fields.dose.label }}</Label>
            <Input
                :id="`${idPrefix}-dosage`"
                v-model="row.dosage"
                maxlength="120"
                :placeholder="fields.dose.placeholder"
            />
            <InputError :message="error('dosage')" />
        </div>
        <div v-if="fields.frequency" class="grid gap-2">
            <Label :for="`${idPrefix}-frequency`">How often</Label>
            <select
                :id="`${idPrefix}-frequency`"
                v-model="row.frequency"
                :class="selectClass"
            >
                <option
                    v-for="option in options.frequencies"
                    :key="option.value"
                    :value="option.value"
                >
                    {{ option.label }}
                </option>
            </select>
            <InputError :message="error('frequency')" />
        </div>
        <div class="grid gap-2 sm:col-span-2">
            <Label :for="`${idPrefix}-instructions`">
                {{ fields.instructions.label }}
            </Label>
            <textarea
                :id="`${idPrefix}-instructions`"
                v-model="row.instructions"
                :rows="fields.instructions.rows"
                maxlength="2000"
                :placeholder="fields.instructions.placeholder"
                :class="textareaClass"
            />
            <InputError :message="error('instructions')" />
        </div>
    </div>
</template>
