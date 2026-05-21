<?php

return [
    'sms_failure_rate'        => env('SMS_FAILURE_RATE', 0.1),
    'sms_hard_failure_rate'   => env('SMS_HARD_FAILURE_RATE', 0.02),
    'email_failure_rate'      => env('EMAIL_FAILURE_RATE', 0.15),
    'email_hard_failure_rate' => env('EMAIL_HARD_FAILURE_RATE', 0.02),
];
