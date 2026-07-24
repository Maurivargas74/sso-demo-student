<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class RbacChange extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'change_scope',
        'operation',
        'entity_type',
        'entity_id',
        'old_values',
        'new_values',
        'metadata',
        'changed_at',
    ];

    protected $casts = [
        'old_values' => 'array',
        'new_values' => 'array',
        'metadata' => 'array',
        'changed_at' => 'datetime',
    ];

    public function entity(): MorphTo
    {
        return $this->morphTo();
    }

    /**
     * Query changes within a given period.
     */
    public static function forPeriod(string $from, string $to): Collection
    {
        return static::query()
            ->where('changed_at', '>=', $from)
            ->where('changed_at', '<=', $to)
            ->orderBy('changed_at')
            ->get();
    }
}
