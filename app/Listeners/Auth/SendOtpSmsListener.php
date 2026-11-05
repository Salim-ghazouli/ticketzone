<?php
// app/Listeners/Auth/SendOtpSmsListener.php
// Auto-discovered by Laravel 12 via type-hinted handle(OtpGenerated $event)

declare(strict_types=1);

namespace App\Listeners\Auth;

use App\Events\Auth\OtpGenerated;
use App\Services\Notifications\Contracts\SmsSenderInterface;
use Illuminate\Contracts\Queue\ShouldQueue;

final  class SendOtpSmsListener implements ShouldQueue
{

    public string $queue = 'notifications';
   
    public function __construct(
        private SmsSenderInterface $smsSender,
    ) {}

    public function handle(OtpGenerated $event): void
    {
        $this->smsSender->sendOtp($event->phone, $event->plainOtpCode);
    }
}
