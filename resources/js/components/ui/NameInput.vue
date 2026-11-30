<script setup lang="ts">
import FilteredInput from '@/components/ui/FilteredInput.vue';

// A person's name: letters (any script), spaces, and . ' - only. No digits.
const model = defineModel<string | null>();
</script>

<template>
    <FilteredInput
        v-model="model"
        :strip="/[^\p{L}\p{M} .'\-]/gu"
        autocomplete="off"
        maxlength="100"
    />
</template>
