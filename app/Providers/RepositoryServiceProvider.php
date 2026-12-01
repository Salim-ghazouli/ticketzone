<?php
// app/Providers/RepositoryServiceProvider.php (تحديث الربط)

declare(strict_types=1);

namespace App\Providers;

use App\Repositories\Contracts\AuditLogRepositoryInterface;
use App\Repositories\Contracts\CategoryRepositoryInterface;
use App\Repositories\Contracts\EventRepositoryInterface;
use App\Repositories\Contracts\OtpCodeRepositoryInterface;
use App\Repositories\Contracts\UserRepositoryInterface;
use App\Repositories\Eloquent\EloquentAuditLogRepository;
use App\Repositories\Eloquent\EloquentCategoryRepository;
use App\Repositories\Eloquent\EloquentEventRepository;
use App\Repositories\Eloquent\EloquentOtpCodeRepository;
use App\Repositories\Eloquent\EloquentUserRepository;
use App\Services\Notifications\Contracts\SmsSenderInterface;
use App\Services\Notifications\LogRedactedMockSmsSender;
use Illuminate\Support\ServiceProvider;

final class RepositoryServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(UserRepositoryInterface::class, EloquentUserRepository::class);
        $this->app->bind(OtpCodeRepositoryInterface::class, EloquentOtpCodeRepository::class);
        $this->app->bind(AuditLogRepositoryInterface::class, EloquentAuditLogRepository::class);
        $this->app->bind(CategoryRepositoryInterface::class, EloquentCategoryRepository::class);
        $this->app->bind(EventRepositoryInterface::class, EloquentEventRepository::class);
        $this->app->bind(SmsSenderInterface::class, LogRedactedMockSmsSender::class);
        $this->app->bind(
            \App\Repositories\Contracts\VenueLayoutRepositoryInterface::class,
            \App\Repositories\Eloquent\EloquentVenueLayoutRepository::class,
        );
        $this->app->bind(
            \App\Repositories\Contracts\OrganizerEventRepositoryInterface::class,
            \App\Repositories\Eloquent\EloquentOrganizerEventRepository::class,
        );
        $this->app->bind(
            \App\Repositories\Contracts\SeatHoldRepositoryInterface::class,
            \App\Repositories\Eloquent\EloquentSeatHoldRepository::class,
        );
        $this->app->bind(
            \App\Repositories\Contracts\OrderRepositoryInterface::class,
            \App\Repositories\Eloquent\EloquentOrderRepository::class,
        );
        $this->app->bind(
            \App\Repositories\Contracts\PaymentRepositoryInterface::class,
            \App\Repositories\Eloquent\EloquentPaymentRepository::class,
        );
        $this->app->bind(
            \App\Repositories\Contracts\LedgerRepositoryInterface::class,
            \App\Repositories\Eloquent\EloquentLedgerRepository::class,
        );
        $this->app->bind(
            \App\Repositories\Contracts\TicketRepositoryInterface::class,
            \App\Repositories\Eloquent\EloquentTicketRepository::class,
        );
        $this->app->bind(
            \App\Repositories\Contracts\GateDeviceRepositoryInterface::class,
            \App\Repositories\Eloquent\EloquentGateDeviceRepository::class,
        );
        $this->app->bind(
            \App\Repositories\Contracts\GateManifestRepositoryInterface::class,
            \App\Repositories\Eloquent\EloquentGateManifestRepository::class,
        );
        $this->app->bind(
            \App\Repositories\Contracts\GateScanRepositoryInterface::class,
            \App\Repositories\Eloquent\EloquentGateScanRepository::class,
        );
        $this->app->bind(
            \App\Repositories\Contracts\EventGateStaffRepositoryInterface::class,
            \App\Repositories\Eloquent\EloquentEventGateStaffRepository::class,
        );
        // داخل register() في app/Providers/RepositoryServiceProvider.php
        $this->app->bind(
            \App\Repositories\Contracts\ResaleListingRepositoryInterface::class,
            \App\Repositories\Eloquent\EloquentResaleListingRepository::class,
        );
        $this->app->bind(
            \App\Repositories\Contracts\WaitlistRepositoryInterface::class,
            \App\Repositories\Eloquent\EloquentWaitlistRepository::class,
        );
        $this->app->bind(
            \App\Repositories\Contracts\NotificationOutboxRepositoryInterface::class,
            \App\Repositories\Eloquent\EloquentNotificationOutboxRepository::class,
        );
    }
}
