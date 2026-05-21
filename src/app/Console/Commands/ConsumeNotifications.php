<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\NotificationWorker;
use App\Services\QueueService;
use Illuminate\Console\Command;
use PhpAmqpLib\Message\AMQPMessage;

class ConsumeNotifications extends Command
{
    protected $signature   = 'notifications:consume';
    protected $description = 'Start the notification worker (blocking consumer loop)';

    public function __construct(
        private readonly QueueService      $queue,
        private readonly NotificationWorker $worker,
    ) {
        parent::__construct();
    }

    public function handle(): int
    {
        $this->info('Worker started, waiting for messages...');

        pcntl_async_signals(true);
        pcntl_signal(SIGTERM, fn () => $this->queue->close());
        pcntl_signal(SIGINT,  fn () => $this->queue->close());

        $this->queue->startConsuming(function (AMQPMessage $msg) {
            try {
                $data = json_decode($msg->body, true, flags: JSON_THROW_ON_ERROR);
                $this->worker->process($data['notification_id']);
                $msg->ack();
            } catch (\Throwable $e) {
                $this->error("Failed to process message: {$e->getMessage()}");
                $msg->nack(requeue: false); // drop malformed message
            }
        });

        return self::SUCCESS;
    }
}
