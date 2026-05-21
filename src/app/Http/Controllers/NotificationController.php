<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Enums\NotificationChannel;
use App\Enums\NotificationPriority;
use App\Http\Requests\BulkNotificationRequest;
use App\Services\NotificationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class NotificationController extends Controller
{
    public function __construct(
        private readonly NotificationService $service,
    ) {}

    /**
     * POST /api/v1/notifications/bulk
     * Accepts optional X-Idempotency-Key header for exactly-once semantics.
     */
    public function bulk(BulkNotificationRequest $request): JsonResponse
    {
        $result = $this->service->createBulk(
            channel:        NotificationChannel::from($request->input('channel')),
            priority:       NotificationPriority::from($request->input('priority')),
            message:        $request->input('message'),
            recipientIds:   $request->input('recipient_ids'),
            idempotencyKey: $request->header('X-Idempotency-Key'),
        );

        $status = $result['created'] ? JsonResponse::HTTP_CREATED : JsonResponse::HTTP_OK;

        return response()->json([
            'campaign_id'         => $result['campaign_id'],
            'notifications_count' => $result['notifications_count'],
            'status'              => 'queued',
        ], $status);
    }

    /** GET /api/v1/subscribers/{subscriberId}/notifications */
    public function subscriberHistory(string $subscriberId): JsonResponse
    {
        $notifications = $this->service->getForSubscriber($subscriberId);

        return response()->json([
            'subscriber_id' => $subscriberId,
            'data'          => $notifications->map(fn ($n) => $this->format($n)),
        ]);
    }

    /** GET /api/v1/notifications/{id} */
    public function show(string $id): JsonResponse
    {
        return response()->json($this->format($this->service->findOrFail($id)));
    }

    private function format(\App\Models\Notification $n): array
    {
        return [
            'id'            => $n->id,
            'campaign_id'   => $n->campaign_id,
            'channel'       => $n->channel->value,
            'priority'      => $n->priority->value,
            'message'       => $n->message,
            'subscriber_id' => $n->subscriber_id,
            'status'        => $n->status->value,
            'retry_count'   => $n->retry_count,
            'error_message' => $n->error_message,
            'created_at'    => $n->created_at->toIso8601String(),
            'updated_at'    => $n->updated_at->toIso8601String(),
        ];
    }
}
