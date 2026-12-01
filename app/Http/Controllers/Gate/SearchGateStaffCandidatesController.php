<?php

declare(strict_types=1);

namespace App\Http\Controllers\Gate;

use App\Http\Requests\Gate\SearchGateStaffCandidatesRequest;
use App\Models\User;
use App\Services\Gate\SearchGateStaffCandidatesService;
use Illuminate\Http\JsonResponse;

final readonly class SearchGateStaffCandidatesController
{
    public function __invoke(
        SearchGateStaffCandidatesRequest $request,
        int $eventId,
        SearchGateStaffCandidatesService $service,
    ): JsonResponse {
        /** @var User $actor */
        $actor = $request->user();

        $result = $service->execute(
            eventId: $eventId,
            search: $request->searchTerm(),
            perPage: $request->perPage(),
            actor: $actor,
        );

        $paginator = $result['paginator'];
        $assignedIds = $result['assigned_ids'];

        $items = [];
        foreach ($paginator->items() as $staff) {
            $items[] = [
                'staff_user_id' => $staff->id,
                'name' => $staff->name,
                'phone' => $staff->phone,
                'is_assigned' => isset($assignedIds[$staff->id]),
            ];
        }

        return response()->json([
            'data' => $items,
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
                'last_page' => $paginator->lastPage(),
            ],
        ]);
    }
}
