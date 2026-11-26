<script setup lang="ts">
import AssessmentSummary from '@/components/assessments/AssessmentSummary.vue';
import AssessmentSection from '@/components/intake/AssessmentSection.vue';
import type { IntakeTabData } from '@/components/patients/IntakeTab.vue';

defineProps<{ data: IntakeTabData; canManage: boolean }>();
</script>

<template>
    <div class="space-y-8">
        <AssessmentSection
            v-if="data.intake.current"
            :form="data.intake.current"
            :functional="data.intake.schema.functional"
            :scoring="data.intake.schema.clinical"
            :editable="canManage"
        />
        <p v-else class="text-sm text-muted-foreground">
            No assessment yet. Start the intake on the Intake tab first; the
            functional assessment and scoring are recorded against it.
        </p>

        <AssessmentSummary :history="data.history" />
    </div>
</template>
