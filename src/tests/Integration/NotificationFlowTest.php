<?php

declare(strict_types=1);

namespace Tests\Integration;

use App\Enums\NotificationStatus;
use App\Models\Notification;
use App\Services\Providers\SmsMockProvider;
use App\Services\QueueService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery;
use Tests\TestCase;

class NotificationFlowTest extends TestCase
{
    use RefreshDatabase;

    public function test_bulk_request_creates_notifications_and_publishes_them(): void
    {
        $queue = new FakeQueueService();
        $this->app->instance(QueueService::class, $queue);

        $response = $this
            ->withHeader('X-Idempotency-Key', 'bulk-1')
            ->postJson('/api/v1/notifications/bulk', [
                'channel' => 'SMS',
                'priority' => 'TRANSACTIONAL',
                'message' => 'Route changed',
                'recipient_ids' => ['user-1', 'user-2'],
            ]);

        $response->assertCreated()
            ->assertJsonPath('notifications_count', 2)
            ->assertJsonPath('status', 'queued');

        $this->assertDatabaseCount('campaigns', 1);
        $this->assertDatabaseCount('notifications', 2);
        $this->assertCount(2, $queue->published);

        $this
            ->withHeader('X-Idempotency-Key', 'bulk-1')
            ->postJson('/api/v1/notifications/bulk', [
                'channel' => 'SMS',
                'priority' => 'TRANSACTIONAL',
                'message' => 'Route changed',
                'recipient_ids' => ['user-1', 'user-2'],
            ])
            ->assertOk()
            ->assertJsonPath('notifications_count', 2);

        $this->assertDatabaseCount('campaigns', 1);
        $this->assertDatabaseCount('notifications', 2);
    }

    public function test_worker_delivers_notification_and_history_returns_status(): void
    {
        $queue = new FakeQueueService();
        $this->app->instance(QueueService::class, $queue);

        $provider = Mockery::mock(SmsMockProvider::class);
        $provider->shouldReceive('send')->once();
        $this->app->instance(SmsMockProvider::class, $provider);

        $this->postJson('/api/v1/notifications/bulk', [
            'channel' => 'SMS',
            'priority' => 'TRANSACTIONAL',
            'message' => 'Your code is 1234',
            'recipient_ids' => ['user-1'],
        ])->assertCreated();

        $notification = Notification::query()->firstOrFail();

        app(\App\Services\NotificationWorker::class)->process($notification->id);

        $this->assertDatabaseHas('notifications', [
            'id' => $notification->id,
            'status' => NotificationStatus::DELIVERED->value,
        ]);

        $this->getJson('/api/v1/subscribers/user-1/notifications')
            ->assertOk()
            ->assertJsonPath('data.0.id', $notification->id)
            ->assertJsonPath('data.0.status', 'delivered');
    }
}

class FakeQueueService extends QueueService
{
    /** @var string[] */
    public array $published = [];

    /** @var array<int, array{id: string, delay_ms: int}> */
    public array $retries = [];

    public function publish(Notification $notification): void
    {
        $this->published[] = $notification->id;
    }

    public function publishRetry(Notification $notification, int $delayMs): void
    {
        $this->retries[] = ['id' => $notification->id, 'delay_ms' => $delayMs];
    }
}
