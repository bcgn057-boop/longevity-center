<?php

namespace App\Http\Controllers;

use App\Models\Patient;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;

/**
 * A patient's goals, written by their clinician. Authorized on the route;
 * the write is audited by the patient observer, by field name only.
 */
class GoalsController extends Controller
{
    public function update(Request $request, Patient $patient): RedirectResponse
    {
        $validated = $request->validate(['goals' => ['nullable', 'string', 'max:4000']]);

        $patient->forceFill(['goals' => filled($validated['goals'] ?? null) ? trim($validated['goals']) : null])->save();

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Goals saved.')]);

        return to_route('patients.show', ['patient' => $patient, 'tab' => 'goals']);
    }
}
