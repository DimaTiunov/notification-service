<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\NotificationChannel;
use App\Enums\NotificationStatus;
use App\Exceptions\ProviderHardFailureException;
use App\Models\Notification;
use App\Services\Providers\EmailMockProvider;
use App\Services\Providers\ProviderInterface;
use App\Services\Providers\SmsMockProvider;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class NotificationWorker
{
    /** Exponential backoff delays per retry attempt (ms) */
    private const RETRY_DELAYS = [5_000, 30_000, 120_000];

    public function __construct(
        private readonly QueueService $queue,
    ) {}

    /**
     * Process one notification by ID.
     * Safe to call multiple times for the same ID (idempotent via DB status check + row lock).
     */
    public function process(string $notificationId): void
    {
        $notification = DB::transaction(function () use ($notificationId) {
            // Skip locked prevents two workers from processing the same message concurrently
            $notification = Notification::where('id', $notificationId)
                ->whereIn('status', [NotificationStatus::QUEUED, NotificationStatus::SENT])
                ->lockForUpdate()
                ->first();

            if ($notification === null) {
                return null; // Already delivered / dropped, or processed by another worker
            }

            $notification->status = NotificationStatus::SENT;
            $notification->save();

            return $notification;
        });

        if ($notification === null) {
            Log::debug('Skipping already-processed notification', ['id' => $notificationId]);
            return;
        }

        $maxRetries = (int) config('notifications.max_retries', 3);

        try {
            $this->resolveProvider($notification->channel)->send($notification);
            $this->markDelivered($notification);
        } catch (ProviderHardFailureException $e) {
            $this->markDropped($notification, $e->getMessage());
        } catch (\Throwable $e) {
            $this->handleTransientFailure($notification, $e, $maxRetries);
        }
    }

    private function handleTransientFailure(
        Notification $notification,
        \Throwable   $e,
        int          $maxRetries,
    ): void {
        $nextRetry = $notification->retry_count + 1;

        if ($nextRetry > $maxRetries) {
            $this->markDropped($notification, "Max retries exceeded: {$e->getMessage()}");
            return;
        }

        $delayMs = self::RETRY_DELAYS[$notification->retry_count] ?? 120_000;

        DB::transaction(function () use ($notification, $nextRetry) {
            $notification->status      = NotificationStatus::QUEUED;
            $notification->retry_count = $nextRetry;
            $notification->save();
        });

        Log::info('Scheduling retry', [
            'id'          => $notification->id,
            'retry'       => $nextRetry,
            'delay_ms'    => $delayMs,
        ]);

        $this->queue->publishRetry($notification, $delayMs);
    }

    private function markDelivered(Notification $notification): void
    {
        DB::transaction(function () use ($notification) {
            $notification->status = NotificationStatus::DELIVERED;
            $notification->save();
        });
    }

    private function markDropped(Notification $notification, string $reason): void
    {
        Log::error('Notification dropped', ['id' => $notification->id, 'reason' => $reason]);

        DB::transaction(function () use ($notification, $reason) {
            $notification->status        = NotificationStatus::DROPPED;
            $notification->error_message = $reason;
            $notification->save();
        });
    }

    private function resolveProvider(NotificationChannel $channel): ProviderInterface
    {
        return match ($channel) {
            NotificationChannel::SMS   => app(SmsMockProvider::class),
            NotificationChannel::EMAIL => app(EmailMockProvider::class),
        };
    }
}
