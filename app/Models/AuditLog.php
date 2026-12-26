<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/** Append-only: entries can be added but not changed or deleted. */
class AuditLog extends Model
{
    public const UPDATED_AT = null;

    protected $guarded = ['id'];

    protected $casts = ['old_values' => 'array', 'new_values' => 'array'];

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Audit entries cannot be changed.'));
        static::deleting(fn () => throw new LogicException('Audit entries cannot be deleted.'));
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public static function record(string $action, ?Model $record = null, array $values = []): void
    {
        static::create($values + [
            'user_id' => auth()->id(),
            'action' => $action,
            'record_type' => $record ? class_basename($record) : null,
            'record_id' => $record?->getKey(),
            'ip' => request()->ip(),
        ]);
    }
}
