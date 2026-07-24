<?php

namespace App\Events;

use App\Models\RbacChange;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class RbacUpdated
{
    use Dispatchable, SerializesModels;

    public function __construct(
        public readonly RbacChange $change,
    ) {}
}
