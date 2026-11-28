<?php

declare(strict_types=1);

namespace App\Http\Controllers\Ticket;

use App\Http\Resources\Ticket\CustomerTicketResource;
use App\Models\User;
use App\Services\Ticket\GetCustomerTicketService;
use Illuminate\Http\Request;

final readonly class ShowCustomerTicketController
{
    public function __invoke(
        Request $request,
        string $ticketId,
        GetCustomerTicketService $service,
    ): CustomerTicketResource {
        /** @var User $user */
        $user = $request->user();

        return new CustomerTicketResource($service->execute($ticketId, $user));
    }
}
