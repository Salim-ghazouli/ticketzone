<?php

declare(strict_types=1);

namespace App\Http\Requests\Venue;

use App\DTOs\Venue\SeatDefinitionData;
use App\DTOs\Venue\UpdateVenueLayoutData;
use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;

final class UpdateVenueLayoutRequest extends FormRequest
{
    public function authorize(): bool
    {
        /** @var User|null $user */
        $user = $this->user();

        return $user !== null
            && ! $user->isSuspended()
            && in_array($user->role, [UserRole::Organizer, UserRole::VenueOwner, UserRole::Admin], true);
    }

    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'schema_version' => ['sometimes', 'integer', 'min:1', 'max:100'],
            'layout_schema_json' => ['required', 'array'],
            'is_active' => ['sometimes', 'boolean'],
            'seats' => ['required', 'array', 'min:1', 'max:5000'],
            'seats.*.section_code' => ['required', 'string', 'min:1', 'max:40'],
            'seats.*.row_label' => ['required', 'string', 'min:1', 'max:20'],
            'seats.*.seat_index_in_row' => ['required', 'integer', 'min:0'],
            'seats.*.seat_number' => ['required', 'string', 'min:1', 'max:20'],
            'seats.*.x_coord' => ['required', 'numeric', 'min:0'],
            'seats.*.y_coord' => ['required', 'numeric', 'min:0'],
            'seats.*.quality_score' => ['sometimes', 'string', 'regex:/^\d{1,3}(\.\d{1,3})?$/'],
        ];
    }

    public function toDto(): UpdateVenueLayoutData
    {
        /** @var array<string, mixed> $v */
        $v = $this->validated();
        /** @var User $user */
        $user = $this->user();

        $seats = [];
        /** @var list<array<string, mixed>> $rawSeats */
        $rawSeats = $v['seats'];
        foreach ($rawSeats as $s) {
            $seats[] = new SeatDefinitionData(
                sectionCode: trim((string) $s['section_code']),
                rowLabel: trim((string) $s['row_label']),
                seatIndexInRow: (int) $s['seat_index_in_row'],
                seatNumber: trim((string) $s['seat_number']),
                xCoord: (float) $s['x_coord'],
                yCoord: (float) $s['y_coord'],
                qualityScore: (string) ($s['quality_score'] ?? '50.000'),
            );
        }

        return new UpdateVenueLayoutData(
            layoutId: (int) $this->route('layoutId'),
            actorUserId: (int) $user->id,
            schemaVersion: (int) ($v['schema_version'] ?? 2),
            layoutSchema: $v['layout_schema_json'],
            isActive: (bool) ($v['is_active'] ?? true),
            seats: $seats,
            ipAddress: $this->ip(),
        );
    }
}
