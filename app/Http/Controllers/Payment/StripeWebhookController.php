<?php

declare(strict_types=1);

namespace App\Http\Controllers\Payment;

use App\Services\Payment\HandleStripeWebhookService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final readonly class StripeWebhookController
{
    public function __invoke(
        Request $request,
        HandleStripeWebhookService $service,
    ): JsonResponse {
        $outcome = $service->handle(
            rawPayload: (string) $request->getContent(),
            signatureHeader: $request->header('Stripe-Signature'),
            ipAddress: $request->ip(),
        );

        return response()->json([
            'data' => [
                'received' => true,
                'outcome' => $outcome,
            ],
        ]);
    }
}
