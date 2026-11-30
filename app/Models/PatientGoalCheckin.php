<?php

namespace App\Models;

use App\Observers\PatientGoalCheckinObserver;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A dated note on how far a goal has come. Kept, never edited or deleted.
 *
 * @property int $id
 * @property int $patient_goal_id
 * @property int $progress
 * @property string|null $note
 * @property int|null $created_by
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read PatientGoal $goal
 */
#[ObservedBy(PatientGoalCheckinObserver::class)]
#[Fillable(['progress', 'note', 'created_by'])]
#[Hidden(['note'])]
class PatientGoalCheckin extends Model
{
    /**
     * @return array<string, mixed>
     */
    protected function casts(): array
    {
        return ['note' => 'encrypted', 'progress' => 'integer'];
    }

    /**
     * @return BelongsTo<PatientGoal, $this>
     */
    public function goal(): BelongsTo
    {
        return $this->belongsTo(PatientGoal::class, 'patient_goal_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
