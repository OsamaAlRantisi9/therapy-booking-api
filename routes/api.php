<?php

use App\Http\Controllers\Api\PaymentWebhookController;
use App\Http\Controllers\Api\SessionController;
use App\Http\Controllers\Api\TherapistController;
use Illuminate\Support\Facades\Route;

Route::get('/therapists', [TherapistController::class, 'index']);
Route::get('/therapists/{therapist}/slots', [TherapistController::class, 'slots']);

Route::post('/sessions', [SessionController::class, 'store']);
Route::get('/sessions/{session}', [SessionController::class, 'show']);
Route::post('/sessions/{session}/cancel', [SessionController::class, 'cancel']);

Route::post('/webhooks/payments', PaymentWebhookController::class);
