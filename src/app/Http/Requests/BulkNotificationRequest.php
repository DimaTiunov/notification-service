<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Enums\NotificationChannel;
use App\Enums\NotificationPriority;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rules\Enum;

class BulkNotificationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'channel'          => ['required', new Enum(NotificationChannel::class)],
            'priority'         => ['required', new Enum(NotificationPriority::class)],
            'message'          => ['required', 'string', 'max:1024'],
            'recipient_ids'    => ['required', 'array', 'min:1', 'max:1000'],
            'recipient_ids.*'  => ['required', 'string', 'max:255'],
        ];
    }
}
