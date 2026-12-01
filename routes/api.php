<?php
// routes/api.php (إضافة مسارات الملف الشخصي والفهرس العام)

declare(strict_types=1);

use App\Http\Controllers\Organizer\CreateEventController;
use App\Http\Controllers\Organizer\EventDashboardController;
use App\Http\Controllers\Organizer\ListEventTicketsController;
use App\Http\Controllers\Organizer\PublishEventController;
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
use App\Http\Controllers\Admin\UpdateUserRoleController;
use App\Http\Controllers\Admin\AdminCategoryController;
use App\Http\Controllers\Admin\AdminVenueController;
use App\Http\Controllers\Booking\ShowEventSeatMapController;
use App\Http\Controllers\Booking\HoldSeatsController;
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

    // داخل routes/api.php (تحت Route::prefix('v1'))
    Route::prefix('organizer')
        ->middleware(['auth:sanctum', 'role:organizer,admin'])
        ->group(static function (): void {
            Route::post('/events', CreateEventController::class)
                ->name('organizer.events.store');
            Route::post('/events/{eventId}/publish', PublishEventController::class)
                ->whereNumber('eventId')
                ->name('organizer.events.publish');
            Route::get('/events/{eventId}/dashboard', EventDashboardController::class)
                ->whereNumber('eventId')
                ->name('organizer.events.dashboard');
            Route::get('/events/{eventId}/tickets', ListEventTicketsController::class)
                ->whereNumber('eventId')
                ->name('organizer.events.tickets');
        });

    Route::prefix('admin')
        ->middleware(['auth:sanctum', 'role:admin'])
        ->group(function (): void {
            Route::patch('/users/{userId}/role', UpdateUserRoleController::class)->whereNumber('userId');

            // Categories CRUD
            Route::post('/categories', [AdminCategoryController::class, 'store']);
            Route::patch('/categories/{categoryId}', [AdminCategoryController::class, 'update'])->whereNumber('categoryId');
            Route::delete('/categories/{categoryId}', [AdminCategoryController::class, 'destroy'])->whereNumber('categoryId');

            // Venues CRUD
            Route::post('/venues', [AdminVenueController::class, 'store']);
            Route::patch('/venues/{venueId}', [AdminVenueController::class, 'update'])->whereNumber('venueId');
            Route::delete('/venues/{venueId}', [AdminVenueController::class, 'destroy'])->whereNumber('venueId');
        });

    // داخل routes/api.php (تحت Route::prefix('v1'))
    Route::middleware('throttle:60,1')->group(static function (): void {
        Route::get('/events/{eventId}/seats', ShowEventSeatMapController::class)
            ->whereNumber('eventId')
            ->name('booking.seats.map');
    });

    Route::middleware(['auth:sanctum', 'throttle:seat-hold'])->group(static function (): void {
        Route::post('/events/{eventId}/holds', HoldSeatsController::class)
            ->whereNumber('eventId')
            ->name('booking.seats.hold');
    });

    // داخل routes/api.php (تحت Route::prefix('v1'))
    Route::middleware(['auth:sanctum', 'throttle:checkout'])->group(static function (): void {
        Route::post('/orders/{orderId}/checkout', \App\Http\Controllers\Payment\CheckoutOrderController::class)
            ->whereNumber('orderId')
            ->name('orders.checkout');
    });

    Route::middleware('auth:sanctum')->group(static function (): void {
        Route::get('/orders', \App\Http\Controllers\Payment\ListCustomerOrdersController::class)
            ->name('orders.index');
        Route::get('/orders/{orderId}', \App\Http\Controllers\Payment\ShowCustomerOrderController::class)
            ->whereNumber('orderId')
            ->name('orders.show');
        Route::get('/tickets', \App\Http\Controllers\Ticket\ListCustomerTicketsController::class)
            ->name('tickets.index');
        Route::get('/tickets/{ticketId}', \App\Http\Controllers\Ticket\ShowCustomerTicketController::class)
            ->whereUuid('ticketId')
            ->name('tickets.show');
    });
    Route::post('/webhooks/stripe', \App\Http\Controllers\Payment\StripeWebhookController::class)
        ->name('webhooks.stripe');

    Route::prefix('agent')
        ->middleware(['auth:sanctum', 'role:payment_agent,admin'])
        ->group(static function (): void {
            Route::post('/vouchers/{voucherCode}/confirm', \App\Http\Controllers\Payment\ConfirmVoucherController::class)
                ->name('agent.vouchers.confirm');
        });

    // داخل routes/api.php (تحت Route::prefix('v1'))
    Route::prefix('gate')
        ->middleware(['auth:sanctum', 'role:gate_staff,admin'])
        ->group(static function (): void {
            Route::post('/devices/register', \App\Http\Controllers\Gate\RegisterGateDeviceController::class)
                ->name('gate.devices.register');
            Route::post('/devices/{deviceId}/revoke', \App\Http\Controllers\Gate\RevokeGateDeviceController::class)
                ->whereNumber('deviceId')
                ->name('gate.devices.revoke');
            Route::get('/events/{eventId}/manifest', \App\Http\Controllers\Gate\DownloadGateManifestController::class)
                ->whereNumber('eventId')
                ->name('gate.manifest.download');
            Route::post('/scans/sync', \App\Http\Controllers\Gate\SyncGateScansController::class)
                ->name('gate.scans.sync');
        });
    Route::get('/events/{eventId}/seats/suggest', \App\Http\Controllers\Booking\SuggestBestSeatsController::class)
        ->whereNumber('eventId')
        ->name('booking.seats.suggest');
    Route::middleware('auth:sanctum')->group(static function (): void {
        Route::patch(
            '/organizer/events/{eventId}/anti-orphan',
            \App\Http\Controllers\Organizer\ToggleEventAntiOrphanController::class,
        )
            ->whereNumber('eventId')
            ->name('organizer.events.anti-orphan');
    });

    Route::prefix('organizer/events/{eventId}/gate-staff')
        ->middleware('auth:sanctum')
        ->whereNumber('eventId')
        ->group(static function (): void {
            Route::get('/', \App\Http\Controllers\Gate\ListEventGateStaffController::class)
                ->name('organizer.events.gate-staff.index');
            Route::post('/', \App\Http\Controllers\Gate\AssignEventGateStaffController::class)
                ->name('organizer.events.gate-staff.store');
            Route::delete('/{staffUserId}', \App\Http\Controllers\Gate\RemoveEventGateStaffController::class)
                ->whereNumber('staffUserId')
                ->name('organizer.events.gate-staff.destroy');
                Route::get('/candidates', \App\Http\Controllers\Gate\SearchGateStaffCandidatesController::class)
                    ->name('organizer.events.gate-staff.candidates');
        });

});
