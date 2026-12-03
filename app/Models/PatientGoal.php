<?php

namespace App\Models;

use App\Enums\GoalStatus;
use App\Observers\PatientGoalObserver;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Something the patient wants to reach, set by their clinician. The title and
 * notes are encrypted.
 *
 * @property int $id
 * @property int $patient_id
 * @property string $title
 * @property string|null $notes
 * @property GoalStatus $status
 * @property Carbon $started_on
 * @property Carbon|null $target_date
 * @property Carbon|null $achieved_on
 * @property int $progress
 * @property int|null $created_by
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Patient $patient
 */
#[ObservedBy(PatientGoalObserver::class)]
#[Fillable(['title', 'notes', 'started_on', 'target_date', 'created_by'])]
#[Hidden(['title', 'notes'])]
class PatientGoal extends Model
{
    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'status' => 'active',
        'progress' => 0,
    ];

    /**
     * @return array<string, mixed>
     */
    protected function casts(): array
    {
        return [
            'title' => 'encrypted',
            'notes' => 'encrypted',
            'status' => GoalStatus::class,
            'started_on' => 'date',
            'target_date' => 'date',
            'achieved_on' => 'date',
            'progress' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<Patient, $this>
     */
    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * @return HasMany<PatientGoalCheckin, $this>
     */
    public function checkins(): HasMany
    {
        return $this->hasMany(PatientGoalCheckin::class);
    }
}
