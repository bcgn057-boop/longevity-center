<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import { ChevronRight } from '@lucide/vue';
import { ref } from 'vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import type { MeasurementFormGroup } from '@/types';

// The patient's version of the functional assessment form. The scores are
// filled in by the clinician, so they are not here.
const props = defineProps<{
    groups: MeasurementFormGroup[];
    url: string;
}>();

// Closed until clicked; click the heading again to hide the form.
const open = ref(false);

const textareaClass =
    'w-full min-w-0 rounded-md border border-input bg-transparent px-3 py-2 text-base shadow-xs outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50 md:text-sm dark:bg-input/30';

const data = useForm<Record<string, string>>({
    notes: '',
    ...Object.fromEntries(
        props.groups.flatMap((group) =>
            group.fields.map((field) => [field.field, '']),
        ),
    ),
});

const errors = () => data.errors as Record<string, string | undefined>;

function submit(): void {
    data.post(props.url, {
        preserveScroll: true,
        onSuccess: () => {
            data.reset();
            open.value = false;
        },
    });
}
</script>

<template>
    <form class="space-y-5 rounded-lg border p-4" @submit.prevent="submit">
        <button
            type="button"
            class="flex w-full items-start gap-2 text-left focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
            :aria-expanded="open"
            @click="open = !open"
        >
            <ChevronRight
                class="mt-1 size-4 shrink-0 text-muted-foreground transition-transform"
                :class="open && 'rotate-90'"
                aria-hidden="true"
            />
            <span>
                <span class="block text-base font-medium">
                    Functional assessment and scoring
                </span>
                <span class="block text-sm text-muted-foreground">
                    {{
                        open
                            ? 'Fill in what you have measured. Leave the rest blank. Your clinician adds the scores. The date and time are saved automatically.'
                            : 'Click to add your measurements.'
                    }}
                </span>
            </span>
        </button>

        <fieldset
            v-for="group in groups"
            v-show="open"
            :key="group.group"
            class="space-y-2"
        >
            <legend
                class="text-xs font-semibold tracking-wide text-muted-foreground uppercase"
            >
                {{ group.group }}
            </legend>
            <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                <div
                    v-for="field in group.fields"
                    :key="field.field"
                    class="grid gap-1.5"
                >
                    <Label :for="`my-${field.field}`">
                        {{ field.label }}
                        <span class="font-normal text-muted-foreground"
                            >({{ field.unit }})</span
                        >
                    </Label>
                    <Input
                        :id="`my-${field.field}`"
                        v-model="data[field.field]"
                        type="number"
                        inputmode="decimal"
                        :min="field.min"
                        :max="field.max"
                        :step="field.step"
                    />
                    <InputError :message="errors()[field.field]" />
                </div>
            </div>
        </fieldset>

        <div v-show="open" class="grid gap-1.5">
            <Label for="my-notes">Notes (optional)</Label>
            <textarea
                id="my-notes"
                v-model="data.notes"
                rows="2"
                maxlength="1000"
                :class="textareaClass"
            />
            <InputError :message="errors().notes" />
        </div>

        <InputError v-show="open" :message="errors().measurements" />
        <Button v-show="open" type="submit" :disabled="data.processing">Save</Button>
    </form>
</template>
