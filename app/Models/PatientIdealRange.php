<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A clinician's target for one body-map measurement, in place of the
 * calculated ideal range.
 *
 * @property int $id
 * @property int $patient_id
 * @property string $metric
 * @property string $range
 * @property int|null $updated_by
 */
class PatientIdealRange extends Model
{
    protected $guarded = [];

    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class);
    }
}
