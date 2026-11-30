<?php

namespace App\Http\Controllers;

use App\Goals\GoalTracker;
use App\Models\Patient;
use App\Models\PatientGoal;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;

/**
 * A patient's goals, set and tracked by their clinician. Authorized on the
 * routes; the rules live in GoalTracker.
 */
class GoalsController extends Controller
{
    public function __construct(private readonly GoalTracker $goals) {}

    public function store(Request $request, Patient $patient): RedirectResponse
    {
        $this->goals->create($request, $patient);

        return $this->saved(__('Goal added.'), $patient);
    }

    public function update(Request $request, Patient $patient, PatientGoal $goal): RedirectResponse
    {
        abort_unless($goal->patient_id === $patient->id, 404);

        $this->goals->update($request, $goal);

        return $this->saved(__('Goal saved.'), $patient);
    }

    public function checkin(Request $request, Patient $patient, PatientGoal $goal): RedirectResponse
    {
        abort_unless($goal->patient_id === $patient->id, 404);

        $this->goals->checkin($request, $goal);

        return $this->saved(__('Check-in added.'), $patient);
    }

    private function saved(string $message, Patient $patient): RedirectResponse
    {
        Inertia::flash('toast', ['type' => 'success', 'message' => $message]);

        return to_route('patients.show', ['patient' => $patient, 'tab' => 'goals']);
    }
}
