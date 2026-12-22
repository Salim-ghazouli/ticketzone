<?php

declare(strict_types=1);

use App\Http\Controllers\Admin\AdminCategoryController;
use App\Http\Controllers\Admin\AdminVenueController;
use App\Http\Controllers\Admin\ListAdminUsersController;
use App\Http\Controllers\Admin\UpdateUserRoleController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\LogoutController;
use App\Http\Controllers\Auth\RegisterCustomerController;
use App\Http\Controllers\Auth\ResendPhoneOtpController;
use App\Http\Controllers\Auth\VerifyPhoneOtpController;
use App\Http\Controllers\Booking\HoldSeatsController;
use App\Http\Controllers\Booking\ShowEventSeatMapController;
use App\Http\Controllers\Booking\SuggestBestSeatsController;
use App\Http\Controllers\Catalog\ListCategoriesController;
use App\Http\Controllers\Catalog\ListEventsController;
use App\Http\Controllers\Catalog\ShowEventController;
use App\Http\Controllers\Gate\AssignEventGateStaffController;
use App\Http\Controllers\Gate\DownloadGateManifestController;
use App\Http\Controllers\Gate\ListEventGateStaffController;
use App\Http\Controllers\Gate\ListGateStaffEventsController;
use App\Http\Controllers\Gate\RegisterGateDeviceController;
use App\Http\Controllers\Gate\RemoveEventGateStaffController;
use App\Http\Controllers\Gate\RevokeGateDeviceController;
use App\Http\Controllers\Gate\SearchGateStaffCandidatesController;
use App\Http\Controllers\Gate\SyncGateScansController;
use App\Http\Controllers\Notification\ListNotificationsController;
use App\Http\Controllers\Notification\MarkNotificationReadController;
use App\Http\Controllers\Organizer\CancelEventController;
use App\Http\Controllers\Organizer\CreateEventController;
use App\Http\Controllers\Organizer\EventDashboardController;
use App\Http\Controllers\Organizer\ExportEventTicketsController;
use App\Http\Controllers\Organizer\ListEventTicketsController;
use App\Http\Controllers\Organizer\ListOrganizerEventsController;
use App\Http\Controllers\Organizer\PublishEventController;
use App\Http\Controllers\Organizer\SendEventNotificationController;
use App\Http\Controllers\Organizer\ToggleEventAntiOrphanController;
use App\Http\Controllers\Organizer\UpdateEventSettingsController;
use App\Http\Controllers\Payment\CheckoutOrderController;
use App\Http\Controllers\Payment\ConfirmVoucherController;
use App\Http\Controllers\Payment\ListCustomerOrdersController;
use App\Http\Controllers\Payment\ShowCustomerOrderController;
use App\Http\Controllers\Payment\StripeWebhookController;
use App\Http\Controllers\Profile\ShowProfileController;
use App\Http\Controllers\Profile\UpdateProfileController;
use App\Http\Controllers\Resale\CancelResaleListingController;
use App\Http\Controllers\Resale\CreateResaleListingController;
use App\Http\Controllers\Resale\ListEventResaleListingsController;
use App\Http\Controllers\Resale\ListMyResaleListingsController;
use App\Http\Controllers\Resale\PurchaseResaleListingController;
use App\Http\Controllers\Ticket\ListCustomerTicketsController;
use App\Http\Controllers\Ticket\ShowCustomerTicketController;
use App\Http\Controllers\Venue\CreateVenueLayoutController;
use App\Http\Controllers\Venue\DeleteVenueLayoutController;
use App\Http\Controllers\Venue\ListPublicVenuesController;
use App\Http\Controllers\Venue\ListVenueLayoutsController;
use App\Http\Controllers\Venue\UpdateVenueLayoutController;
use App\Http\Controllers\Waitlist\JoinWaitlistController;
use App\Http\Controllers\Waitlist\ListMyWaitlistController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(static function (): void {
    // 1. Authentication & OTP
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

    // 2. Public Catalog, Venues, Seat Map, Seat Suggestions & Resale Discovery (Optional Sanctum Auth)
    Route::middleware('throttle:60,1')->group(static function (): void {
        Route::get('/categories', ListCategoriesController::class)->name('catalog.categories.index');
        Route::get('/venues', ListPublicVenuesController::class)->name('venues.index');
        Route::get('/venues/{venueId}/layouts', ListVenueLayoutsController::class)
            ->whereNumber('venueId')
            ->name('venues.layouts.index');

        Route::get('/events', ListEventsController::class)->name('catalog.events.index');
        Route::get('/events/{eventId}', ShowEventController::class)
            ->whereNumber('eventId')
            ->name('catalog.events.show');
        Route::get('/events/{eventId}/seats', ShowEventSeatMapController::class)
            ->whereNumber('eventId')
            ->name('booking.seats.map');
        Route::get('/events/{eventId}/seats/suggest', SuggestBestSeatsController::class)
            ->whereNumber('eventId')
            ->name('booking.seats.suggest');
        Route::get('/events/{eventId}/resale-listings', ListEventResaleListingsController::class)
            ->whereNumber('eventId')
            ->name('resale.listings.index');
    });

    // 3. Authenticated Customer Flows (Profile, Orders, Tickets, Notifications, Waitlist & Resale)
    Route::middleware('auth:sanctum')->group(static function (): void {
        Route::get('/profile', ShowProfileController::class)->name('profile.show');
        Route::patch('/profile', UpdateProfileController::class)->name('profile.update');

        Route::get('/notifications', ListNotificationsController::class)->name('notifications.index');
        Route::patch('/notifications/{notificationId}/read', MarkNotificationReadController::class)
            ->whereNumber('notificationId')
            ->name('notifications.read');

        Route::get('/orders', ListCustomerOrdersController::class)->name('orders.index');
        Route::get('/orders/{orderId}', ShowCustomerOrderController::class)
            ->whereNumber('orderId')
            ->name('orders.show');

        Route::get('/tickets', ListCustomerTicketsController::class)->name('tickets.index');
        Route::get('/tickets/{ticketId}', ShowCustomerTicketController::class)
            ->whereUuid('ticketId')
            ->name('tickets.show');

        Route::get('/waitlist/mine', ListMyWaitlistController::class)->name('waitlist.mine');
        Route::post('/events/{eventId}/waitlist', JoinWaitlistController::class)
            ->whereNumber('eventId')
            ->name('waitlist.join');

        Route::get('/resale/listings/mine', ListMyResaleListingsController::class)->name('resale.listings.mine');
        Route::post('/resale/listings', CreateResaleListingController::class)->name('resale.listings.store');
        Route::delete('/resale/listings/{listingId}', CancelResaleListingController::class)
            ->whereNumber('listingId')
            ->name('resale.listings.destroy');
    });

    // 4. Concurrency-Critical Hold & Checkout Endpoints (Strict Rate Limits)
    Route::middleware(['auth:sanctum', 'throttle:seat-hold'])->group(static function (): void {
        Route::post('/events/{eventId}/holds', HoldSeatsController::class)
            ->whereNumber('eventId')
            ->name('booking.seats.hold');
    });

    Route::middleware(['auth:sanctum', 'throttle:checkout'])->group(static function (): void {
        Route::post('/orders/{orderId}/checkout', CheckoutOrderController::class)
            ->whereNumber('orderId')
            ->name('orders.checkout');
        Route::post('/resale/listings/{listingId}/purchase', PurchaseResaleListingController::class)
            ->whereNumber('listingId')
            ->name('resale.listings.purchase');
    });

    // 5. Server-to-Server Payment Webhooks (Signature-Verified, No Sanctum)
    Route::post('/webhooks/stripe', StripeWebhookController::class)->name('webhooks.stripe');

    // 6. Payment Agent Voucher Confirmation
    Route::prefix('agent')
        ->middleware(['auth:sanctum', 'role:payment_agent,admin'])
        ->group(static function (): void {
            Route::post('/vouchers/{voucherCode}/confirm', ConfirmVoucherController::class)
                ->name('agent.vouchers.confirm');
        });

    // 7. Organizer Event Management & Event-Scoped Gate Staff Assignment
    Route::prefix('organizer')
        ->middleware(['auth:sanctum', 'role:organizer,admin'])
        ->group(static function (): void {
            Route::get('/events', ListOrganizerEventsController::class)->name('organizer.events.index');
            Route::post('/events', CreateEventController::class)->name('organizer.events.store');
            Route::post('/events/{eventId}/publish', PublishEventController::class)
                ->whereNumber('eventId')
                ->name('organizer.events.publish');
            Route::post('/events/{eventId}/cancel', CancelEventController::class)
                ->whereNumber('eventId')
                ->name('organizer.events.cancel');
            Route::post('/events/{eventId}/notifications', SendEventNotificationController::class)
                ->whereNumber('eventId')
                ->middleware('throttle:3,60')
                ->name('organizer.events.notifications.send');
            Route::patch('/events/{eventId}/anti-orphan', ToggleEventAntiOrphanController::class)
                ->whereNumber('eventId')
                ->name('organizer.events.anti-orphan');
            Route::patch('/events/{eventId}/settings', UpdateEventSettingsController::class)
                ->whereNumber('eventId')
                ->name('organizer.events.settings.update');
            Route::get('/events/{eventId}/dashboard', EventDashboardController::class)
                ->whereNumber('eventId')
                ->name('organizer.events.dashboard');
            Route::get('/events/{eventId}/tickets', ListEventTicketsController::class)
                ->whereNumber('eventId')
                ->name('organizer.events.tickets');
            Route::get('/events/{eventId}/tickets/export', ExportEventTicketsController::class)
                ->whereNumber('eventId')
                ->name('organizer.events.tickets.export');

            Route::prefix('events/{eventId}/gate-staff')
                ->whereNumber('eventId')
                ->group(static function (): void {
                    Route::get('/candidates', SearchGateStaffCandidatesController::class)
                        ->name('organizer.events.gate-staff.candidates');
                    Route::get('/', ListEventGateStaffController::class)
                        ->name('organizer.events.gate-staff.index');
                    Route::post('/', AssignEventGateStaffController::class)
                        ->name('organizer.events.gate-staff.store');
                    Route::delete('/{staffUserId}', RemoveEventGateStaffController::class)
                        ->whereNumber('staffUserId')
                        ->name('organizer.events.gate-staff.destroy');
                });
        });

    // 8. Venue Layout Builder (Organizer, Venue Owner & Admin)
    Route::prefix('organizer')
        ->middleware(['auth:sanctum', 'role:organizer,venue_owner,admin'])
        ->group(static function (): void {
            Route::get('/venues/{venueId}/layouts', ListVenueLayoutsController::class)
                ->whereNumber('venueId')
                ->name('organizer.venues.layouts.index');
            Route::post('/venues/{venueId}/layouts', CreateVenueLayoutController::class)
                ->whereNumber('venueId')
                ->name('organizer.venues.layouts.store');
            Route::put('/layouts/{layoutId}', UpdateVenueLayoutController::class)
                ->whereNumber('layoutId')
                ->name('organizer.layouts.update');
            Route::delete('/layouts/{layoutId}', DeleteVenueLayoutController::class)
                ->whereNumber('layoutId')
                ->name('organizer.layouts.destroy');
        });

    // 9. Gate Scanner Offline Operations & Sync
    Route::prefix('gate')
        ->middleware(['auth:sanctum', 'role:gate_staff,admin'])
        ->group(static function (): void {
            Route::get('/events', ListGateStaffEventsController::class)
                ->name('gate.events.index');
            Route::post('/devices/register', RegisterGateDeviceController::class)
                ->name('gate.devices.register');
            Route::post('/devices/{deviceId}/revoke', RevokeGateDeviceController::class)
                ->whereNumber('deviceId')
                ->name('gate.devices.revoke');
            Route::get('/events/{eventId}/manifest', DownloadGateManifestController::class)
                ->whereNumber('eventId')
                ->name('gate.manifest.download');
            Route::post('/scans/sync', SyncGateScansController::class)
                ->name('gate.scans.sync');
        });

    // 10. Admin Management
    Route::prefix('admin')
        ->middleware(['auth:sanctum', 'role:admin'])
        ->group(static function (): void {
            Route::get('/users', ListAdminUsersController::class)
                ->name('admin.users.index');
            Route::patch('/users/{userId}/role', UpdateUserRoleController::class)
                ->whereNumber('userId')
                ->name('admin.users.role.update');

            Route::post('/categories', [AdminCategoryController::class, 'store'])
                ->name('admin.categories.store');
            Route::patch('/categories/{categoryId}', [AdminCategoryController::class, 'update'])
                ->whereNumber('categoryId')
                ->name('admin.categories.update');
            Route::delete('/categories/{categoryId}', [AdminCategoryController::class, 'destroy'])
                ->whereNumber('categoryId')
                ->name('admin.categories.destroy');

            Route::post('/venues', [AdminVenueController::class, 'store'])
                ->name('admin.venues.store');
            Route::patch('/venues/{venueId}', [AdminVenueController::class, 'update'])
                ->whereNumber('venueId')
                ->name('admin.venues.update');
            Route::delete('/venues/{venueId}', [AdminVenueController::class, 'destroy'])
                ->whereNumber('venueId')
                ->name('admin.venues.destroy');
        });
});
