<script setup lang="ts">
import { computed, watch } from 'vue';
import { Input } from '@/components/ui/input';

defineOptions({ inheritAttrs: false });

// Indian mobile number: ten digits, shown after a fixed +91.
// The stored value is "+91XXXXXXXXXX". A number saved earlier in another
// country's format is shown as it is, digits and "+" only, so it is not lost.
const model = defineModel<string | null>();

// A bare Indian number saved without the "+91" ("9848483295" or "919848483295").
const bareIndian = (value: string) => /^(91)?\d{10}$/.test(value);

const legacy = computed(
    () =>
        !!model.value &&
        !model.value.startsWith('+91') &&
        !bareIndian(model.value),
);

// Fix such numbers up when the form opens and whenever one is typed in this
// bare form, so the saved value always carries the "+91".
watch(
    model,
    (value) => {
        if (value && bareIndian(value)) {
            model.value = `+91${value.slice(-10)}`;
        }
    },
    { immediate: true },
);

const national = computed(() =>
    (model.value ?? '').replace(/^\+91/, '').replace(/\D/g, '').slice(0, 10),
);

function updateIndian(raw: string | number): void {
    let digits = String(raw).replace(/\D/g, '');

    // Pasted "+91 98765 43210", "091…" or "91…" with a country/trunk prefix.
    if (digits.length > 10) {
        digits = digits.replace(/^(91|0)/, '');
    }

    digits = digits.slice(0, 10);
    model.value = digits ? `+91${digits}` : '';
}

function updateLegacy(raw: string | number): void {
    model.value = String(raw).replace(/(?!^\+)[^\d]/g, '').slice(0, 16);
}
</script>

<template>
    <Input
        v-if="legacy"
        v-bind="$attrs"
        :model-value="model ?? ''"
        type="tel"
        inputmode="tel"
        autocomplete="off"
        @update:model-value="updateLegacy"
    />
    <div v-else class="flex">
        <span
            class="inline-flex h-9 items-center rounded-l-md border border-r-0 border-input bg-muted px-3 text-sm text-muted-foreground"
            aria-hidden="true"
            >+91</span
        >
        <Input
            v-bind="$attrs"
            :model-value="national"
            type="tel"
            inputmode="numeric"
            autocomplete="off"
            maxlength="14"
            pattern="[0-9]{10}"
            title="Enter a 10-digit mobile number"
            placeholder="98765 43210"
            class="rounded-l-none"
            @update:model-value="updateIndian"
        />
    </div>
</template>
