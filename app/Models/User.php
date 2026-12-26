<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Spatie\Permission\Traits\HasRoles;

class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use Audited, HasFactory, HasRoles, Notifiable;

    protected $fillable = ['name', 'email', 'password', 'locale', 'is_active', 'facility_id'];

    protected $hidden = ['password', 'remember_token'];

    public function facility(): BelongsTo
    {
        return $this->belongsTo(Facility::class);
    }

    /**
     * The facility this user is limited to, or null for organisation-wide access.
     * Without an assigned facility the answer is 0, which matches no record.
     */
    public function facilityLimit(): ?int
    {
        return $this->can('facilities.all') ? null : (int) $this->facility_id;
    }

    /** @return list<int> Patients of other facilities that this user opened since signing in. */
    public function openedPatients(): array
    {
        return $this->is(auth()->user()) ? session('opened_patients', []) : [];
    }

    public function scopeClinicians(Builder $query, ?int $facility): void
    {
        $query->role('medical_staff')->where('is_active', true)->when($facility !== null, fn ($q) => $q->where('facility_id', $facility))->orderBy('name');
    }

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'is_active' => 'boolean',
        ];
    }
}
