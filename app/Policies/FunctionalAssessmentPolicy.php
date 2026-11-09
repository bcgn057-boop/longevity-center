<?php

namespace App\Policies;

use App\Enums\UserRole;
use App\Models\User;

/**
 * Doctors and practitioners read a patient's assessment history from the
 * clinical record. It is recorded through the functional assessment and
 * scoring section of the intake form. Listed in CLINICAL_ABILITIES, so the
 * Super Admin bypass never applies.
 */
class FunctionalAssessmentPolicy
{
    public function viewAssessments(User $user): bool
    {
        return $user->hasAnyRole(UserRole::Doctor, UserRole::Practitioner);
    }

}
