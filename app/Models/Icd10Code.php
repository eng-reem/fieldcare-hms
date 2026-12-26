<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Icd10Code extends Model
{
    protected $table = 'icd10_codes';

    protected $guarded = ['id'];

    /** Chapter of the official classification that a code belongs to. */
    public static function chapterOf(string $code): string
    {
        $ranges = ['A00' => 'I', 'C00' => 'II', 'D50' => 'III', 'E00' => 'IV', 'F00' => 'V', 'G00' => 'VI', 'H00' => 'VII', 'H60' => 'VIII', 'I00' => 'IX', 'J00' => 'X', 'K00' => 'XI',
            'L00' => 'XII', 'M00' => 'XIII', 'N00' => 'XIV', 'O00' => 'XV', 'P00' => 'XVI', 'Q00' => 'XVII', 'R00' => 'XVIII', 'S00' => 'XIX', 'U00' => 'XXII', 'V00' => 'XX', 'Z00' => 'XXI'];

        return collect($ranges)->last(fn ($chapter, $from) => strcmp(substr($code, 0, 3), $from) >= 0);
    }
}
