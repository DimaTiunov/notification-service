<?php

use App\Http\Controllers\NotificationController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function () {
    Route::post('notifications/bulk',                           [NotificationController::class, 'bulk']);
    Route::get('notifications/{id}',                           [NotificationController::class, 'show']);
    Route::get('subscribers/{subscriberId}/notifications',     [NotificationController::class, 'subscriberHistory']);
});
