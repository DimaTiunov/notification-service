<?php

declare(strict_types=1);

namespace App\Services\Providers;

use App\Exceptions\ProviderHardFailureException;
use App\Models\Notification;
use Illuminate\Support\Facades\Log;

class EmailMockProvider implements ProviderInterface
{
    private float $failureRate;
    private float $hardFailureRate;

    public function __construct()
    {
        $this->failureRate     = (float) config('providers.email_failure_rate', 0.15);
        $this->hardFailureRate = (float) config('providers.email_hard_failure_rate', 0.02);
    }

    public function send(Notification $notification): void
    {
        $roll = mt_rand() / mt_getrandmax();

        if ($roll < $this->hardFailureRate) {
            Log::warning('Email hard failure', ['notification_id' => $notification->id]);
            throw new ProviderHardFailureException('Non-existent email address: ' . $notification->subscriber_id);
        }

        if ($roll < $this->failureRate) {
            Log::warning('Email transient failure', ['notification_id' => $notification->id]);
            throw new \RuntimeException('Email gateway temporarily unavailable');
        }

        Log::info('Email sent', [
            'notification_id' => $notification->id,
            'subscriber_id'   => $notification->subscriber_id,
        ]);
    }
}
