<?php

declare(strict_types=1);

namespace App\Services\Providers;

use App\Exceptions\ProviderHardFailureException;
use App\Models\Notification;
use Illuminate\Support\Facades\Log;

class SmsMockProvider implements ProviderInterface
{
    private float $failureRate;
    private float $hardFailureRate;

    public function __construct()
    {
        $this->failureRate     = (float) config('providers.sms_failure_rate', 0.1);
        $this->hardFailureRate = (float) config('providers.sms_hard_failure_rate', 0.02);
    }

    public function send(Notification $notification): void
    {
        $roll = mt_rand() / mt_getrandmax();

        if ($roll < $this->hardFailureRate) {
            Log::warning('SMS hard failure', ['notification_id' => $notification->id]);
            throw new ProviderHardFailureException('Invalid phone number: ' . $notification->subscriber_id);
        }

        if ($roll < $this->failureRate) {
            Log::warning('SMS transient failure', ['notification_id' => $notification->id]);
            throw new \RuntimeException('SMS gateway temporarily unavailable');
        }

        Log::info('SMS sent', [
            'notification_id' => $notification->id,
            'subscriber_id'   => $notification->subscriber_id,
        ]);
    }
}
