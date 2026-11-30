<script setup lang="ts">
import FilteredInput from '@/components/ui/FilteredInput.vue';

// Email address: no spaces or characters an address cannot contain.
const model = defineModel<string | null>();
</script>

<template>
    <FilteredInput
        v-model="model"
        :strip="/[^a-zA-Z0-9@._%+\-]/g"
        lower
        type="email"
        inputmode="email"
        autocomplete="off"
        autocapitalize="none"
        spellcheck="false"
        maxlength="254"
        placeholder="name@example.com"
    />
</template>
