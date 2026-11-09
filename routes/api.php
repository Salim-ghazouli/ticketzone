<?php
// routes/api.php (إضافة مسارات الملف الشخصي والفهرس العام)

declare(strict_types=1);

use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\LogoutController;
use App\Http\Controllers\Auth\RegisterCustomerController;
use App\Http\Controllers\Auth\ResendPhoneOtpController;
use App\Http\Controllers\Auth\VerifyPhoneOtpController;
use App\Http\Controllers\Catalog\ListCategoriesController;
use App\Http\Controllers\Catalog\ListEventsController;
use App\Http\Controllers\Catalog\ShowEventController;
use App\Http\Controllers\Profile\ShowProfileController;
use App\Http\Controllers\Profile\UpdateProfileController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(static function (): void {
    Route::prefix('auth')->group(static function (): void {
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

    Route::middleware('auth:sanctum')->group(static function (): void {
        Route::get('/profile', ShowProfileController::class)->name('profile.show');
        Route::patch('/profile', UpdateProfileController::class)->name('profile.update');
    });

    Route::middleware('throttle:60,1')->group(static function (): void {
        Route::get('/categories', ListCategoriesController::class)->name('catalog.categories.index');
        Route::get('/events', ListEventsController::class)->name('catalog.events.index');
        Route::get('/events/{eventId}', ShowEventController::class)
            ->whereNumber('eventId')
            ->name('catalog.events.show');
    });
});
