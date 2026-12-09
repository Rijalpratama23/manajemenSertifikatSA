<?php

use App\Http\Controllers\SubotWebhookController;
use Illuminate\Support\Facades\Route;

Route::post('/integrations/subot/students', SubotWebhookController::class)
    ->middleware('throttle:60,1')
    ->name('integrations.subot.webhook');
