<?php

use Illuminate\Support\Facades\Route;
use Platform\Webshop\Http\Controllers\WebhookController;

// Öffentlich (/api/webshop), ohne Auth/CSRF.
Route::post('/payment/webhook', WebhookController::class)
    ->middleware('throttle:60,1')
    ->name('webshop.api.payment.webhook');
