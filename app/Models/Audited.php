<?php

namespace App\Models;

/** Writes who changed what, with the old and new values, whenever the record is created or updated. */
trait Audited
{
    /** Optional note stored with the next change. */
    public ?string $auditReason = null;

    protected static function bootAudited(): void
    {
        // Archived, not erased: these records use soft deletes.
        static::deleted(fn ($m) => AuditLog::record('archived', $m, ['reason' => $m->auditReason]));
        static::created(fn ($m) => AuditLog::record('created', $m, ['new_values' => $m->auditable(array_filter($m->getAttributes(), fn ($v) => $v !== null)), 'reason' => $m->auditReason]));
        static::updated(function ($m) {
            $new = $m->auditable($m->getChanges());
            if ($new) {
                AuditLog::record('updated', $m, ['old_values' => $m->auditable(array_intersect_key($m->getRawOriginal(), $new)), 'new_values' => $new, 'reason' => $m->auditReason]);
            }
        });
    }

    private function auditable(array $values): array
    {
        $values = array_diff_key($values, array_flip([...$this->getHidden(), 'id', 'name_key', 'locale', 'created_by', 'updated_by', 'created_at', 'updated_at']));
        foreach ($values as $key => $value) {
            if ($value !== null && $this->hasCast($key, 'date')) {
                $values[$key] = substr($value, 0, 10);
            }
        }

        return $values;
    }
}
