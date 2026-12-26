<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class LaboratoryTest extends Model
{
    use Audited, BilingualName;

    protected $guarded = ['id'];

    protected $casts = ['is_sensitive' => 'boolean', 'is_active' => 'boolean'];
}
