<?php

namespace App\Observers;

use App\Enums\AuditEvent;
use App\Models\PatientGoalCheckin;
use App\Services\AuditLogger;

/**
 * Audits check-ins on a goal. Never records the note.
 */
class PatientGoalCheckinObserver
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function created(PatientGoalCheckin $checkin): void
    {
        $this->audit->record(
            AuditEvent::GoalCheckedIn,
            auditable: $checkin,
            metadata: ['patient_goal_id' => $checkin->patient_goal_id, 'progress' => $checkin->progress],
        );
    }
}
