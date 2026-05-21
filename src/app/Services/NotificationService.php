<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\NotificationChannel;
use App\Enums\NotificationPriority;
use App\Enums\NotificationStatus;
use App\Models\Campaign;
use App\Models\Notification;
use Illuminate\Support\Facades\DB;

class NotificationService
{
    public function __construct(
        private readonly QueueService        $queue,
        private readonly DeduplicationService $dedup,
    ) {}

    /**
     * Create a bulk notification campaign and enqueue all messages.
     *
     * Idempotent: repeated calls with the same $idempotencyKey return the
     * same campaign without creating duplicate notifications.
     *
     * @param  string[] $recipientIds
     * @return array{campaign_id: string, notifications_count: int, created: bool}
     */
    public function createBulk(
        NotificationChannel  $channel,
        NotificationPriority $priority,
        string               $message,
        array                $recipientIds,
        ?string              $idempotencyKey,
    ): array {
        if ($idempotencyKey && $cached = $this->dedup->get("campaign:{$idempotencyKey}")) {
            $data = json_decode($cached, true);
            return [...$data, 'created' => false];
        }

        $campaign = DB::transaction(function () use ($channel, $priority, $message, $recipientIds, $idempotencyKey) {
            $campaign = Campaign::create([
                'idempotency_key' => $idempotencyKey,
                'channel'         => $channel,
                'priority'        => $priority,
                'message'         => $message,
                'recipient_count' => count($recipientIds),
            ]);

            foreach ($recipientIds as $subscriberId) {
                $notifKey = $idempotencyKey
                    ? "{$idempotencyKey}:{$subscriberId}"
                    : (string) \Illuminate\Support\Str::uuid();

                Notification::firstOrCreate(
                    ['idempotency_key' => $notifKey],
                    [
                        'campaign_id'   => $campaign->id,
                        'channel'       => $channel,
                        'priority'      => $priority,
                        'message'       => $message,
                        'subscriber_id' => $subscriberId,
                        'status'        => NotificationStatus::QUEUED,
                    ],
                );
            }

            return $campaign;
        });

        // Publish only notifications that belong to this campaign
        // (firstOrCreate skips pre-existing ones; we re-publish only new ones)
        $notifications = Notification::where('campaign_id', $campaign->id)
            ->where('status', NotificationStatus::QUEUED)
            ->get();

        foreach ($notifications as $notification) {
            $this->queue->publish($notification);
        }

        $result = [
            'campaign_id'        => $campaign->id,
            'notifications_count' => $notifications->count(),
        ];

        if ($idempotencyKey) {
            $this->dedup->set("campaign:{$idempotencyKey}", json_encode($result));
        }

        return [...$result, 'created' => true];
    }

    /**
     * Return all notifications for a subscriber, ordered newest first.
     */
    public function getForSubscriber(string $subscriberId): \Illuminate\Database\Eloquent\Collection
    {
        return Notification::where('subscriber_id', $subscriberId)
            ->orderByDesc('created_at')
            ->get();
    }

    public function findOrFail(string $id): Notification
    {
        return Notification::findOrFail($id);
    }
}
