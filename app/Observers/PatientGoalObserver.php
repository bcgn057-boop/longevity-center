<?php

namespace App\Observers;

use App\Enums\AuditEvent;
use App\Models\PatientGoal;
use App\Services\AuditLogger;

/**
 * Audits goals being set and changed. Records which fields changed, never
 * the title or notes.
 */
class PatientGoalObserver
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function created(PatientGoal $goal): void
    {
        $this->audit->record(AuditEvent::GoalAdded, auditable: $goal, metadata: ['patient_id' => $goal->patient_id]);
    }

    public function updated(PatientGoal $goal): void
    {
        $changed = array_values(array_diff(array_keys($goal->getChanges()), ['updated_at']));

        if ($changed !== []) {
            $this->audit->record(
                AuditEvent::GoalUpdated,
                auditable: $goal,
                metadata: ['patient_id' => $goal->patient_id, 'fields' => $changed],
            );
        }
    }
}
