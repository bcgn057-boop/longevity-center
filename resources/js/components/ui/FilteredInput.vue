<script setup lang="ts">
import { Input } from '@/components/ui/input';

// A text input that drops characters it should not accept as they are typed
// or pasted. `strip` matches the characters to remove.
const props = defineProps<{
    modelValue?: string | number | null;
    strip: RegExp;
    lower?: boolean;
}>();

const emit = defineEmits<{ 'update:modelValue': [value: string] }>();

function clean(raw: string | number): string {
    const text = String(raw).replace(props.strip, '');

    return props.lower ? text.toLowerCase() : text;
}

function update(raw: string | number): void {
    emit('update:modelValue', clean(raw));
}
</script>

<template>
    <Input :model-value="modelValue ?? ''" @update:model-value="update" />
</template>
