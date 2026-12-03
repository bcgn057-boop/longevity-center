<?php

namespace App\Goals;

use App\Enums\GoalStatus;
use App\Models\Patient;
use App\Models\PatientGoal;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * The rules for setting, changing and checking in on a patient's goals,
 * shared by the clinic (any patient) and the patient portal (their own).
 * Callers decide who may act; every write is audited by the goal observers.
 */
class GoalTracker
{
    public function create(Request $request, Patient $patient): PatientGoal
    {
        $data = $this->validated($request, $this->today());

        return $patient->trackedGoals()->create([
            'title' => $data['title'],
            'notes' => $data['notes'],
            'started_on' => $data['started_on'] ?? $this->today(),
            'target_date' => $data['target_date'],
            'created_by' => $request->user()?->id,
        ]);
    }

    public function update(Request $request, PatientGoal $goal): PatientGoal
    {
        $data = $this->validated($request, $goal->started_on->toDateString()) + $request->validate([
            'status' => ['required', Rule::enum(GoalStatus::class)],
            'progress' => ['required', 'integer', 'between:0,100'],
        ]);

        $goal->fill([
            'title' => $data['title'],
            'notes' => $data['notes'],
            'started_on' => $data['started_on'] ?? $goal->started_on,
            'target_date' => $data['target_date'],
        ]);

        $this->applyProgress($goal, GoalStatus::from($data['status']), (int) $data['progress']);
        $goal->save();

        return $goal;
    }

    /**
     * A dated note on how far the goal has come. Moves the goal's progress.
     */
    public function checkin(Request $request, PatientGoal $goal): PatientGoal
    {
        $data = $request->validate([
            'progress' => ['required', 'integer', 'between:0,100'],
            'note' => ['nullable', 'string', 'max:1000'],
        ]);

        $goal->checkins()->create([
            'progress' => $data['progress'],
            'note' => filled($data['note'] ?? null) ? trim($data['note']) : null,
            'created_by' => $request->user()?->id,
        ]);

        $progress = (int) $data['progress'];
        $status = match (true) {
            $progress >= 100 => GoalStatus::Achieved,
            $goal->status === GoalStatus::Achieved => GoalStatus::Active,
            default => $goal->status,
        };

        $this->applyProgress($goal, $status, $progress);
        $goal->save();

        return $goal;
    }

    /**
     * The patient's goals with their check-ins, newest first. Dates are
     * Y-m-d in the clinic's timezone.
     *
     * @return array<int, array<string, mixed>>
     */
    public function present(Patient $patient): array
    {
        $zone = (string) config('clinic.timezone');

        return $patient->trackedGoals()
            ->with(['author:id,name', 'checkins' => fn ($query) => $query->latest('id')->with('author:id,name')])
            ->latest('id')
            ->get()
            ->map(fn (PatientGoal $goal) => [
                'id' => $goal->id,
                'title' => $goal->title,
                'notes' => $goal->notes,
                'status' => $goal->status->value,
                'status_label' => $goal->status->label(),
                'progress' => $goal->progress,
                'created_by' => $goal->author?->name,
                'registered_on' => $goal->created_at?->copy()->timezone($zone)->toDateString(),
                'started_on' => $goal->started_on->toDateString(),
                'target_date' => $goal->target_date?->toDateString(),
                'achieved_on' => $goal->achieved_on?->toDateString(),
                'checkins' => $goal->checkins->map(fn ($checkin) => [
                    'id' => $checkin->id,
                    'progress' => $checkin->progress,
                    'note' => $checkin->note,
                    'on' => $checkin->created_at?->copy()->timezone($zone)->toDateString(),
                    'by' => $checkin->author?->name,
                ])->all(),
            ])
            ->all();
    }

    /**
     * @return array{title: string, notes: string|null, started_on: string|null, target_date: string|null}
     */
    private function validated(Request $request, string $defaultStart): array
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:200'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'started_on' => ['nullable', 'date_format:Y-m-d', 'after:1900-01-01'],
            'target_date' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:'.($request->input('started_on') ?: $defaultStart)],
        ], [
            'target_date.after_or_equal' => __('The target date cannot be before the start date.'),
        ]);

        return [
            'title' => trim($data['title']),
            'notes' => filled($data['notes'] ?? null) ? trim($data['notes']) : null,
            'started_on' => $data['started_on'] ?? null,
            'target_date' => $data['target_date'] ?? null,
        ];
    }

    /**
     * An achieved goal is complete and dated; leaving that status clears the date.
     */
    private function applyProgress(PatientGoal $goal, GoalStatus $status, int $progress): void
    {
        $goal->status = $status;
        $goal->progress = $status === GoalStatus::Achieved ? 100 : min($progress, 100);
        $goal->achieved_on = $status === GoalStatus::Achieved ? ($goal->achieved_on ?? $this->today()) : null;
    }

    private function today(): string
    {
        return now((string) config('clinic.timezone'))->toDateString();
    }
}
