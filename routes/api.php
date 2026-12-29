<?php

use App\Http\Controllers\SubotWebhookController;
use App\Http\Controllers\SkillinCertificateWebhookController;
use Illuminate\Support\Facades\Route;

Route::post('/integrations/subot/students', SubotWebhookController::class)
    ->middleware('throttle:60,1')
    ->name('integrations.subot.webhook');

Route::post('/integrations/skillin/certificates', SkillinCertificateWebhookController::class)
    ->middleware('throttle:60,1')
    ->name('integrations.skillin.certificates.webhook');
