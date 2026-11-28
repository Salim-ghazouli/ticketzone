<?php

declare(strict_types=1);

namespace App\Http\Controllers\Payment;

use App\Http\Requests\Payment\ConfirmVoucherRequest;
use App\Http\Resources\Payment\CheckoutResultResource;
use App\Services\Payment\ConfirmVoucherService;

final readonly class ConfirmVoucherController
{
    public function __invoke(
        ConfirmVoucherRequest $request,
        ConfirmVoucherService $service,
    ): CheckoutResultResource {
        $result = $service->execute($request->toDto());

        return new CheckoutResultResource($result);
    }
}
