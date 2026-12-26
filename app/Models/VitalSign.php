<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/** One set of measurements taken during a visit. The values are recorded, never interpreted. */
class VitalSign extends Model
{
    use Audited, SoftDeletes;

    /** Measurement => limits. Anything outside them is a typing mistake, not a possible reading. */
    public const LIMITS = ['temperature' => [25, 45], 'pulse' => [0, 300], 'respiratory_rate' => [0, 120], 'systolic' => [30, 300], 'diastolic' => [10, 200],
        'oxygen_saturation' => [30, 100], 'weight' => [0.3, 350], 'height' => [20, 250]];

    public const DECIMALS = ['temperature', 'weight', 'height'];

    protected $guarded = ['id'];

    protected $casts = ['measured_at' => 'datetime', 'temperature' => 'float', 'weight' => 'float', 'height' => 'float'];

    public function visit(): BelongsTo
    {
        return $this->belongsTo(Visit::class);
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
