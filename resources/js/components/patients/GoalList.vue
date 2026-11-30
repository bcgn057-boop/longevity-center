<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import { Plus } from '@lucide/vue';
import { computed, ref } from 'vue';
import GoalCard from '@/components/patients/GoalCard.vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import type { Goal } from '@/types';

// The goals list with its add form. Used on the clinic's patient record and
// on the patient's own Goals page; `urls` gives the endpoints for each.
const props = defineProps<{
    goals: Goal[];
    urls?: { store: string; update: (id: number) => string; checkin: (id: number) => string };
    intro: string;
    readonly?: boolean;
}>();

const today = new Date().toISOString().slice(0, 10);
const adding = ref(false);

const form = useForm({ title: '', notes: '', started_on: today, target_date: '' });

const open = computed(() => props.goals.filter((goal) => goal.status === 'active' || goal.status === 'paused'));
const closed = computed(() => props.goals.filter((goal) => goal.status === 'achieved' || goal.status === 'dropped'));

function submit(): void {
    form.transform((data) => ({ ...data, target_date: data.target_date || null })).post(props.urls!.store, {
        preserveScroll: true,
        onSuccess: () => {
            form.reset();
            adding.value = false;
        },
    });
}
</script>

<template>
    <section class="space-y-5">
        <div class="flex flex-wrap items-start justify-between gap-2">
            <div>
                <h2 class="text-base font-medium">Goals</h2>
                <p class="text-sm text-muted-foreground">{{ intro }}</p>
            </div>
            <Button v-if="!readonly && !adding" type="button" @click="adding = true"><Plus class="size-4" /> Add a goal</Button>
        </div>

        <form v-if="!readonly && adding" class="space-y-3 rounded-lg border p-4" @submit.prevent="submit">
            <div class="grid gap-3 sm:grid-cols-2">
                <div class="grid gap-1.5 sm:col-span-2">
                    <Label for="goal-title">Goal</Label>
                    <Input id="goal-title" v-model="form.title" required maxlength="200" placeholder="e.g. Lose 8 kg" />
                    <InputError :message="form.errors.title" />
                </div>
                <div class="grid gap-1.5 sm:col-span-2">
                    <Label for="goal-notes">Details (optional)</Label>
                    <textarea
                        id="goal-notes"
                        v-model="form.notes"
                        rows="3"
                        maxlength="2000"
                        class="w-full min-w-0 rounded-md border border-input bg-transparent px-3 py-2 text-base shadow-xs outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50 md:text-sm dark:bg-input/30"
                    />
                    <InputError :message="form.errors.notes" />
                </div>
                <div class="grid gap-1.5">
                    <Label for="goal-start">Start date</Label>
                    <Input id="goal-start" v-model="form.started_on" type="date" min="1900-01-02" required />
                    <InputError :message="form.errors.started_on" />
                </div>
                <div class="grid gap-1.5">
                    <Label for="goal-target">Target date (optional)</Label>
                    <Input id="goal-target" v-model="form.target_date" type="date" :min="form.started_on" />
                    <InputError :message="form.errors.target_date" />
                </div>
            </div>
            <div class="flex gap-2">
                <Button type="submit" :disabled="form.processing">Save goal</Button>
                <Button type="button" variant="ghost" @click="adding = false">Cancel</Button>
            </div>
        </form>

        <p v-if="goals.length === 0 && !adding" class="rounded-lg border border-dashed p-6 text-center text-sm text-muted-foreground">
            {{ readonly ? "Your care team hasn't set any goals for you yet." : "No goals yet. Add the first one to start tracking progress." }}
        </p>

        <div v-if="open.length" class="space-y-3">
            <GoalCard v-for="goal in open" :key="goal.id" :goal="goal" :urls="urls" :readonly="readonly" />
        </div>

        <div v-if="closed.length" class="space-y-3">
            <h3 class="text-sm font-medium text-muted-foreground">Achieved and closed</h3>
            <GoalCard v-for="goal in closed" :key="goal.id" :goal="goal" :urls="urls" :readonly="readonly" />
        </div>
    </section>
</template>
