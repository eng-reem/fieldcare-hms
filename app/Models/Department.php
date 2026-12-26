<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Department extends Model
{
    use BilingualName;

    protected $guarded = ['id'];

    public function facility(): BelongsTo
    {
        return $this->belongsTo(Facility::class);
    }
}
