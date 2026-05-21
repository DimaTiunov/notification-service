<?php

declare(strict_types=1);

namespace App\Services\Providers;

use App\Models\Notification;

interface ProviderInterface
{
    /**
     * @throws \App\Exceptions\ProviderHardFailureException  on unrecoverable error
     * @throws \RuntimeException                              on transient error (will be retried)
     */
    public function send(Notification $notification): void;
}
