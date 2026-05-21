<?php

declare(strict_types=1);

namespace App\Providers;

use App\Services\DeduplicationService;
use App\Services\NotificationService;
use App\Services\NotificationWorker;
use App\Services\QueueService;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(QueueService::class);
        $this->app->singleton(DeduplicationService::class);
        $this->app->singleton(NotificationService::class);
        $this->app->singleton(NotificationWorker::class);
    }

    public function boot(): void {}
}
