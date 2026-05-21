<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Notification;
use PhpAmqpLib\Connection\AMQPStreamConnection;
use PhpAmqpLib\Message\AMQPMessage;
use PhpAmqpLib\Wire\AMQPTable;

class QueueService
{
    private const QUEUE_MAIN  = 'notifications';
    private const QUEUE_RETRY = 'notifications.retry';
    private const MAX_PRIORITY = 10;

    private ?AMQPStreamConnection $connection = null;
    private ?\PhpAmqpLib\Channel\AMQPChannel $channel = null;

    private function channel(): \PhpAmqpLib\Channel\AMQPChannel
    {
        if ($this->channel === null || !$this->channel->is_open()) {
            $this->connection = new AMQPStreamConnection(
                config('rabbitmq.host'),
                config('rabbitmq.port'),
                config('rabbitmq.user'),
                config('rabbitmq.password'),
                config('rabbitmq.vhost'),
            );
            $this->channel = $this->connection->channel();
            $this->declareQueues($this->channel);
        }

        return $this->channel;
    }

    private function declareQueues(\PhpAmqpLib\Channel\AMQPChannel $ch): void
    {
        // Priority queue for main notifications
        $ch->queue_declare(
            self::QUEUE_MAIN,
            passive: false,
            durable: true,
            exclusive: false,
            auto_delete: false,
            nowait: false,
            arguments: new AMQPTable(['x-max-priority' => self::MAX_PRIORITY]),
        );

        // Retry queue: messages expire here and are routed back to main queue via DLX
        $ch->queue_declare(
            self::QUEUE_RETRY,
            passive: false,
            durable: true,
            exclusive: false,
            auto_delete: false,
            nowait: false,
            arguments: new AMQPTable([
                'x-dead-letter-exchange'    => '',
                'x-dead-letter-routing-key' => self::QUEUE_MAIN,
            ]),
        );
    }

    public function publish(Notification $notification): void
    {
        $body = json_encode(['notification_id' => $notification->id], JSON_THROW_ON_ERROR);

        $msg = new AMQPMessage($body, [
            'delivery_mode' => AMQPMessage::DELIVERY_MODE_PERSISTENT,
            'priority'      => $notification->priority->queuePriority(),
        ]);

        $this->channel()->basic_publish($msg, '', self::QUEUE_MAIN);
    }

    /**
     * Re-publish to the retry queue with per-message TTL.
     * After $delayMs the message is dead-lettered back to the main queue.
     */
    public function publishRetry(Notification $notification, int $delayMs): void
    {
        $body = json_encode(['notification_id' => $notification->id], JSON_THROW_ON_ERROR);

        $msg = new AMQPMessage($body, [
            'delivery_mode' => AMQPMessage::DELIVERY_MODE_PERSISTENT,
            'priority'      => $notification->priority->queuePriority(),
            'expiration'    => (string) $delayMs,
        ]);

        $this->channel()->basic_publish($msg, '', self::QUEUE_RETRY);
    }

    /**
     * Fetch one message without blocking (for tests and health checks).
     * Returns null when queue is empty.
     */
    public function getOne(): ?AMQPMessage
    {
        return $this->channel()->basic_get(self::QUEUE_MAIN) ?: null;
    }

    public function startConsuming(callable $callback): void
    {
        $ch = $this->channel();
        $ch->basic_qos(null, 1, null); // process one message at a time

        $ch->basic_consume(
            self::QUEUE_MAIN,
            consumer_tag: '',
            no_local: false,
            no_ack: false,
            exclusive: false,
            nowait: false,
            callback: $callback,
        );

        while ($ch->is_consuming()) {
            $ch->wait();
        }
    }

    public function close(): void
    {
        $this->channel?->close();
        $this->connection?->close();
        $this->channel = null;
        $this->connection = null;
    }
}
