<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Medication extends Model
{
    use Audited, BilingualName;

    protected $guarded = ['id'];

    /** Name with form and strength, as shown in lists. */
    public function getLabelAttribute(): string
    {
        $details = trim($this->strength.($this->form ? " ($this->form)" : ''));

        // Isolated, so that "500 mg" keeps its order inside Arabic text.
        return $details === '' ? $this->name : "$this->name \u{2066}$details\u{2069}";
    }
}
