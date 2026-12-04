<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import CalculatorGrid from '@/components/calculators/CalculatorGrid.vue';
import { index } from '@/routes/calculators';

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Clinical calculators', href: index() }],
    },
});
</script>

<template>
    <Head title="Clinical calculators" />

    <div class="flex h-full max-w-[1600px] flex-1 flex-col gap-4 p-4">
        <CalculatorGrid />
    </div>
</template>
