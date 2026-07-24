<?php

namespace App\Services;

use App\Models\RbacChange;
use Illuminate\Database\Eloquent\Collection;

class RbacChangeTracker
{
    /**
     * Record an RBAC change event.
     *
     * @param  array<string, mixed>  $oldValues
     * @param  array<string, mixed>  $newValues
     * @param  array<string, mixed>  $metadata
     */
    public static function record(
        string $scope,
        string $operation,
        ?string $entityType = null,
        int|string|null $entityId = null,
        array $oldValues = [],
        array $newValues = [],
        array $metadata = [],
    ): RbacChange {
        return RbacChange::create([
            'change_scope' => $scope,
            'operation' => $operation,
            'entity_type' => $entityType,
            'entity_id' => $entityId,
            'old_values' => $oldValues ?: null,
            'new_values' => $newValues ?: null,
            'metadata' => $metadata ?: null,
            'changed_at' => now(),
        ]);
    }

    /**
     * Get all changes within a given period.
     *
     * @return Collection<int, RbacChange>
     */
    public static function changesInPeriod(string $from, string $to): Collection
    {
        return RbacChange::forPeriod($from, $to);
    }
}
