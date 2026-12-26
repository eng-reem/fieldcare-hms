<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Department extends Model
{
    use Audited, BilingualName;

    protected $guarded = ['id'];

    protected $casts = ['is_active' => 'boolean'];

    public function facility(): BelongsTo
    {
        return $this->belongsTo(Facility::class);
    }
}
