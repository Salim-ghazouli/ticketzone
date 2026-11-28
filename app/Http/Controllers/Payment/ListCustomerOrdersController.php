<?php

declare(strict_types=1);

namespace App\Http\Controllers\Payment;

use App\Http\Requests\Payment\ListOrdersRequest;
use App\Http\Resources\Payment\OrderHistoryResource;
use App\Models\User;
use App\Services\Payment\ListCustomerOrdersService;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

final readonly class ListCustomerOrdersController
{
    public function __invoke(
        ListOrdersRequest $request,
        ListCustomerOrdersService $service,
    ): AnonymousResourceCollection {
        /** @var User $user */
        $user = $request->user();

        return OrderHistoryResource::collection(
            $service->execute((int) $user->id, $request->perPage()),
        );
    }
}
