<script setup lang="ts">
import { computed } from 'vue';
import { Input } from '@/components/ui/input';

defineOptions({ inheritAttrs: false });

// Indian mobile number: ten digits starting 6-9, shown after a fixed +91.
// The stored value is "+91XXXXXXXXXX". A number saved earlier in another
// country's format is shown as it is, digits and "+" only, so it is not lost.
const model = defineModel<string | null>();

const legacy = computed(
    () => !!model.value && !model.value.startsWith('+91'),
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
            pattern="[6-9][0-9]{9}"
            title="Enter a 10-digit mobile number starting with 6, 7, 8 or 9"
            placeholder="98765 43210"
            class="rounded-l-none"
            @update:model-value="updateIndian"
        />
    </div>
</template>
