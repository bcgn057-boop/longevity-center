<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A patient's check-in for one week of a protocol: how well they followed
 * each type of item (full, partial or none).
 *
 * @property int $id
 * @property int $prescription_id
 * @property int $patient_id
 * @property int $week
 * @property array<string, string> $ratings
 * @property \Illuminate\Support\Carbon $checked_in_at
 */
class ProtocolWeeklyCheckin extends Model
{
    protected $guarded = [];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['ratings' => 'array', 'checked_in_at' => 'datetime'];
    }

    public function prescription(): BelongsTo
    {
        return $this->belongsTo(Prescription::class);
    }
}
