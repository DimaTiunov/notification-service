<?php

declare(strict_types=1);

namespace App\Services;

use Illuminate\Support\Facades\Redis;

class DeduplicationService
{
    private const TTL_SECONDS = 86400; // 24 h
    private const KEY_PREFIX  = 'idem:';

    public function exists(string $key): bool
    {
        return (bool) Redis::exists(self::KEY_PREFIX . $key);
    }

    public function get(string $key): ?string
    {
        $value = Redis::get(self::KEY_PREFIX . $key);

        if ($value === null || $value === false) {
            return null;
        }

        return (string) $value;
    }

    public function set(string $key, string $value): void
    {
        Redis::setex(self::KEY_PREFIX . $key, self::TTL_SECONDS, $value);
    }
}
