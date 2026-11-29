<?php

declare(strict_types=1);

namespace App\Http\Requests\Gate;

use App\DTOs\Gate\SyncGateScansData;
use App\DTOs\Gate\SyncScanItemData;
use App\Enums\GateScanResult;
use App\Models\GateDevice;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class SyncGateScansRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $token = $this->header('X-Gate-Device-Token');

        if (is_string($token) && trim($token) !== '') {
            $this->merge(['device_token' => trim($token)]);
        }
    }

    public function authorize(): bool
    {
        /** @var User|null $user */
        $user = $this->user();

        return $user !== null && $user->can('operate', GateDevice::class);
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        $maxBatch = (int) config('ticketzone.gate.max_sync_batch_size', 500);

        return [
            'device_token' => ['required', 'string', 'min:32', 'max:128'],
            'event_id' => ['required', 'integer', 'min:1'],
            'scans' => ['required', 'array', 'min:1', 'max:' . $maxBatch],
            'scans.*.scan_uuid' => ['required', 'uuid', 'distinct'],
            'scans.*.ticket_id' => ['required', 'uuid'],
            'scans.*.scanned_version' => ['required', 'integer', 'min:1'],
            'scans.*.local_result' => ['required', 'string', Rule::enum(GateScanResult::class)],
            'scans.*.scanned_at' => ['required', 'date'],
        ];
    }

    public function toDto(): SyncGateScansData
    {
        /** @var array{device_token: string, event_id: int|string, scans: list<array<string, mixed>>} $v */
        $v = $this->validated();
        /** @var User $user */
        $user = $this->user();

        $items = [];
        foreach ($v['scans'] as $scan) {
            $items[] = new SyncScanItemData(
                scanUuid: (string) $scan['scan_uuid'],
                ticketId: (string) $scan['ticket_id'],
                scannedVersion: (int) $scan['scanned_version'],
                localResult: GateScanResult::from((string) $scan['local_result']),
                scannedAt: CarbonImmutable::parse((string) $scan['scanned_at'])->utc(),
            );
        }

        // Process chronologically so earliest offline scan wins ticket consumption
        usort($items, static fn (SyncScanItemData $a, SyncScanItemData $b): int => $a->scannedAt <=> $b->scannedAt);

        return new SyncGateScansData(
            eventId: (int) $v['event_id'],
            staffUserId: (int) $user->id,
            plainDeviceToken: $v['device_token'],
            scans: $items,
            ipAddress: $this->ip(),
        );
    }
}
