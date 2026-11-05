<?php
// app/Providers/RepositoryServiceProvider.php
// Register App\Providers\RepositoryServiceProvider::class in bootstrap/providers.php

declare(strict_types=1);

namespace App\Providers;

use App\Repositories\Contracts\AuditLogRepositoryInterface;
use App\Repositories\Contracts\OtpCodeRepositoryInterface;
use App\Repositories\Contracts\UserRepositoryInterface;
use App\Repositories\Eloquent\EloquentAuditLogRepository;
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
        $this->app->bind(SmsSenderInterface::class, LogRedactedMockSmsSender::class);
    }
}
