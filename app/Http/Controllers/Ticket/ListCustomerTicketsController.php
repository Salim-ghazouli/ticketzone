<?php

declare(strict_types=1);

namespace App\Http\Controllers\Ticket;

use App\Http\Requests\Payment\ListOrdersRequest;
use App\Http\Resources\Ticket\CustomerTicketResource;
use App\Models\User;
use App\Services\Ticket\ListCustomerTicketsService;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

final readonly class ListCustomerTicketsController
{
    public function __invoke(
        ListOrdersRequest $request,
        ListCustomerTicketsService $service,
    ): AnonymousResourceCollection {
        /** @var User $user */
        $user = $request->user();

        return CustomerTicketResource::collection(
            $service->execute((int) $user->id, $request->perPage()),
        );
    }
}
