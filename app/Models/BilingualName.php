<?php

namespace App\Models;

/** "name" in the interface language, or in the other one when it is missing. */
trait BilingualName
{
    public function getNameAttribute(): ?string
    {
        return app()->getLocale() === 'ar' ? ($this->name_ar ?: $this->name_en) : ($this->name_en ?: $this->name_ar);
    }
}
