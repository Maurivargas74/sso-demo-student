<?php

namespace App\Providers;

use App\Events\RbacUpdated;
use App\Listeners\DispatchWebhooks;
use Illuminate\Foundation\Support\Providers\EventServiceProvider as ServiceProvider;

class EventServiceProvider extends ServiceProvider
{
    /**
     * The event to listener mappings for the application.
     *
     * @var array<class-string, array<class-string>>
     */
    protected $listen = [
        RbacUpdated::class => [
            DispatchWebhooks::class,
        ],
    ];
}
