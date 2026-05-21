<?php

declare(strict_types=1);

namespace App\Enums;

enum NotificationPriority: string
{
    case TRANSACTIONAL = 'TRANSACTIONAL';
    case MARKETING     = 'MARKETING';

    public function queuePriority(): int
    {
        return match ($this) {
            self::TRANSACTIONAL => 10,
            self::MARKETING     => 1,
        };
    }
}
