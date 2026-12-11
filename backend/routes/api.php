<?php

use App\Http\Controllers\Api\V1\AppointmentController;
use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\DashboardController;
use App\Http\Controllers\Api\V1\InvoiceController;
use App\Http\Controllers\Api\V1\PatientController;
use App\Http\Controllers\Api\V1\PaymentController;
use App\Http\Controllers\Api\V1\UserController;
use App\Http\Controllers\Api\V1\WebhookController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function () {
    Route::get('/health', fn () => response()->json(['status' => 'ok', 'service' => 'carehub-api']));

    Route::prefix('auth')->group(function () {
        Route::post('/register', [AuthController::class, 'register']);
        Route::post('/login', [AuthController::class, 'login']);
        Route::post('/refresh', [AuthController::class, 'refresh']);

        Route::middleware('jwt')->group(function () {
            Route::post('/logout', [AuthController::class, 'logout']);
            Route::get('/me', [AuthController::class, 'me']);
        });
    });

    Route::middleware('jwt')->group(function () {
        Route::get('/users', [UserController::class, 'index']);
        Route::post('/users', [UserController::class, 'store']);
        Route::patch('/users/{user}', [UserController::class, 'update']);
        Route::get('/practitioners', [UserController::class, 'practitioners']);
        Route::get('/dashboard/stats', [DashboardController::class, 'stats']);

        Route::apiResource('/patients', PatientController::class);
        Route::apiResource('/appointments', AppointmentController::class);

        // Facturation & paiements (Phase C)
        Route::get('/invoices', [InvoiceController::class, 'index']);
        Route::post('/invoices', [InvoiceController::class, 'store']);
        Route::get('/invoices/{invoice}/pdf', [InvoiceController::class, 'pdf']);
        Route::get('/invoices/{invoice}', [InvoiceController::class, 'show']);
        Route::delete('/invoices/{invoice}', [InvoiceController::class, 'destroy']);
        Route::get('/invoices/{invoice}/payments', [PaymentController::class, 'index']);
        Route::post('/invoices/{invoice}/payments', [PaymentController::class, 'store']);
        Route::post('/payments/{payment}/confirm-kkiapay', [PaymentController::class, 'confirmKkiapay']);
    });

    // Webhooks prestataires : publics mais authentifiés par signature.
    Route::post('/webhooks/{provider}', [WebhookController::class, 'handle'])
        ->where('provider', 'mock|fedapay|kkiapay');
});
