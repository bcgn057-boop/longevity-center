<?php

namespace App\Http\Controllers;

use App\Goals\GoalTracker;
use App\Models\Patient;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * A patient viewing their own goals and progress. Read-only: goals are set
 * and updated by their clinician.
 */
class MyGoalsController extends Controller
{
    public function __construct(private readonly GoalTracker $goals) {}

    public function index(Request $request): Response
    {
        $patient = $request->user()?->patient;

        return Inertia::render('goals/Mine', [
            'linked' => $patient instanceof Patient,
            'goals' => $patient instanceof Patient ? $this->goals->present($patient) : [],
        ]);
    }
}
