<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { update } from '@/routes/patients/goals';

const props = defineProps<{ patientId: number; goals: string }>();

const form = useForm({ goals: props.goals });

function submit(): void {
    form.put(update(props.patientId).url, { preserveScroll: true });
}
</script>

<template>
    <section class="space-y-3">
        <div>
            <h2 class="text-base font-medium">Goals</h2>
            <p class="text-sm text-muted-foreground">
                What the patient wants to achieve, in their words, for example
                "lose weight, improve cognition". Only doctors and practitioners
                can see and edit this.
            </p>
        </div>
        <form class="space-y-3" @submit.prevent="submit">
            <div class="grid gap-1.5">
                <Label for="patient-goals">Goals</Label>
                <textarea
                    id="patient-goals"
                    v-model="form.goals"
                    rows="6"
                    maxlength="4000"
                    class="w-full min-w-0 rounded-md border border-input bg-transparent px-3 py-2 text-base shadow-xs outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50 md:text-sm dark:bg-input/30"
                />
                <InputError :message="form.errors.goals" />
            </div>
            <Button type="submit" :disabled="form.processing">Save goals</Button>
        </form>
    </section>
</template>
