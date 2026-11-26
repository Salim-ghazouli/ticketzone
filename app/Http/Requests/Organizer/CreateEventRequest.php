<?php
// app/Http/Requests/Organizer/CreateEventRequest.php

declare(strict_types=1);

namespace App\Http\Requests\Organizer;

use App\DTOs\Organizer\CreateEventData;
use App\DTOs\Organizer\TierDefinitionData;
use App\Models\Event;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;

final class CreateEventRequest extends FormRequest
{
    public function authorize(): bool
    {
        /** @var User|null $user */
        $user = $this->user();

        return $user !== null && $user->can('create', Event::class);
    }

    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'venue_id' => ['required', 'integer', 'exists:venues,id'],
            'category_id' => ['required', 'integer', 'exists:categories,id'],
            'title' => ['required', 'string', 'min:3', 'max:200'],
            'description' => ['nullable', 'string', 'max:3000'],
            'starts_at' => ['required', 'date', 'after:now'],
            'doors_open_at' => ['required', 'date', 'before_or_equal:starts_at'],
            'resale_allowed' => ['sometimes', 'boolean'],
            'max_resale_markup_ratio' => ['sometimes', 'string', 'regex:/^\d(\.\d{1,2})?$/'],
            'resale_cutoff_minutes' => ['sometimes', 'integer', 'min:0', 'max:10080'],
            'max_holds_per_user' => ['sometimes', 'integer', 'min:1', 'max:20'],
            'tiers' => ['required', 'array', 'min:1', 'max:20'],
            'tiers.*.name' => ['required', 'string', 'min:1', 'max:80', 'distinct'],
            'tiers.*.currency' => ['sometimes', 'string', 'size:3'],
            'tiers.*.price' => ['required', 'string', 'regex:/^\d{1,10}(\.\d{1,2})?$/'],
            'tiers.*.max_resale_price' => ['nullable', 'string', 'regex:/^\d{1,10}(\.\d{1,2})?$/'],
            'tiers.*.assigned_gate' => ['required', 'string', 'min:1', 'max:40'],
        ];
    }

    public function toDto(): CreateEventData
    {
        /** @var array<string, mixed> $v */
        $v = $this->validated();
        /** @var User $user */
        $user = $this->user();

        $tiers = [];
        /** @var array<int, array<string, mixed>> $rawTiers */
        $rawTiers = $v['tiers'];
        foreach ($rawTiers as $t) {
            $tiers[] = new TierDefinitionData(
                name: trim((string) $t['name']),
                currency: strtoupper((string) ($t['currency'] ?? 'SYP')),
                price: (string) $t['price'],
                maxResalePrice: isset($t['max_resale_price']) ? (string) $t['max_resale_price'] : null,
                assignedGate: trim((string) $t['assigned_gate']),
            );
        }

        return new CreateEventData(
            organizerUserId: (int) $user->id,
            venueId: (int) $v['venue_id'],
            categoryId: (int) $v['category_id'],
            title: trim((string) $v['title']),
            description: isset($v['description']) ? trim((string) $v['description']) : null,
            startsAt: CarbonImmutable::parse((string) $v['starts_at'])->utc(),
            doorsOpenAt: CarbonImmutable::parse((string) $v['doors_open_at'])->utc(),
            resaleAllowed: (bool) ($v['resale_allowed'] ?? true),
            maxResaleMarkupRatio: (string) ($v['max_resale_markup_ratio'] ?? '1.20'),
            resaleCutoffMinutes: (int) ($v['resale_cutoff_minutes'] ?? 120),
            maxHoldsPerUser: (int) ($v['max_holds_per_user'] ?? 6),
            tiers: $tiers,
            ipAddress: $this->ip(),
        );
    }
}
