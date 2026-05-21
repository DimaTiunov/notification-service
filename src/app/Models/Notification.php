<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\NotificationChannel;
use App\Enums\NotificationPriority;
use App\Enums\NotificationStatus;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Notification extends Model
{
    use HasUuids;

    protected $fillable = [
        'idempotency_key',
        'campaign_id',
        'channel',
        'priority',
        'message',
        'subscriber_id',
        'status',
        'retry_count',
        'error_message',
    ];

    protected $casts = [
        'channel'     => NotificationChannel::class,
        'priority'    => NotificationPriority::class,
        'status'      => NotificationStatus::class,
        'retry_count' => 'integer',
    ];

    public function campaign(): BelongsTo
    {
        return $this->belongsTo(Campaign::class);
    }
}
