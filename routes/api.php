<?php

// routes/api.php

declare(strict_types=1);

use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\LogoutController;
use App\Http\Controllers\Auth\RegisterCustomerController;
use App\Http\Controllers\Auth\ResendPhoneOtpController;
use App\Http\Controllers\Auth\VerifyPhoneOtpController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1/auth')->group(static function (): void {
    Route::middleware('throttle:auth-otp')->group(static function (): void {
        Route::post('/register', RegisterCustomerController::class)->name('auth.register');
        Route::post('/otp/verify', VerifyPhoneOtpController::class)->name('auth.otp.verify');
        Route::post('/otp/resend', ResendPhoneOtpController::class)->name('auth.otp.resend');
        Route::post('/login', LoginController::class)->name('auth.login');
    });

    Route::middleware('auth:sanctum')->group(static function (): void {
        Route::post('/logout', LogoutController::class)->name('auth.logout');
    });
});