<?php

namespace App\Http\Controllers;

use App\Enums\AuditEvent;
use App\Enums\ProtocolItemType;
use App\Models\Patient;
use App\Models\Prescription;
use App\Models\ProtocolWeeklyCheckin;
use App\Prescriptions\WeeklyCheckins;
use App\Services\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * A patient's check-in for a week of their own protocol. Another patient's
 * protocol is a plain 404.
 */
class WeeklyCheckinController extends Controller
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function update(Request $request, int $prescription, int $week): RedirectResponse
    {
        $patient = $request->user()?->patient;
        abort_unless($patient instanceof Patient, 404);

        $protocol = Prescription::query()->where('patient_id', $patient->id)->with('currentItems')->findOrFail($prescription);

        if (! WeeklyCheckins::isOpen($protocol, $week, Prescription::today())) {
            throw ValidationException::withMessages(['week' => __('This week\'s check-in is not open. It opens on the last day of the week and stays open for 7 days.')]);
        }

        // A sample diet plan is reference material, not something to rate.
        $types = $protocol->currentItems
            ->reject(fn ($item) => $item->type === ProtocolItemType::SampleDietPlan)
            ->map(fn ($item) => $item->type->value)->unique()->values()->all();

        $data = $request->validate([
            'ratings' => ['required', 'array'],
            ...collect($types)->mapWithKeys(fn (string $type) => ["ratings.$type" => ['required', Rule::in(WeeklyCheckins::RATINGS)]])->all(),
        ]);

        $ratings = collect($types)->mapWithKeys(fn (string $type) => [$type => $data['ratings'][$type]])->all();

        $checkin = ProtocolWeeklyCheckin::query()->firstOrNew(['prescription_id' => $protocol->id, 'week' => $week]);
        $checkin->fill(['patient_id' => $patient->id, 'ratings' => $ratings]);
        $checkin->checked_in_at ??= now();
        $checkin->save();

        $this->audit->record(AuditEvent::WeeklyCheckinRecorded, auditable: $protocol, metadata: ['week' => $week]);

        return back(fallback: route('my-protocols.index'));
    }
}
