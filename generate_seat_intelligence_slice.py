import os

files = {
    "tests/Unit/Services/Gate/OfflineTicketVerifierTest.php": r"""<?php

declare(strict_types=1);

use App\Services\Gate\OfflineTicketVerifier;
use App\Services\Ticket\TicketQrSigner;
use Illuminate\Config\Repository as ConfigRepository;
use Illuminate\Support\Str;

it('verifies valid offline QR and rejects tampered signatures or stale versions after resale', function (): void {
    $kp = sodium_crypto_sign_keypair();
    $pubB64 = base64_encode(sodium_crypto_sign_publickey($kp));

    $config = new ConfigRepository([
        'ticketzone' => [
            'signing' => [
                'active_kid' => 'tz-offline-v1',
                'private_key_base64' => base64_encode(sodium_crypto_sign_secretkey($kp)),
                'public_key_base64' => $pubB64,
            ],
        ],
    ]);

    $signer = new TicketQrSigner($config);
    $verifier = new OfflineTicketVerifier($signer);

    $ticketId = (string) Str::uuid();
    $v1Payload = $signer->buildCanonicalPayload($ticketId, 1, 10, 'tz-offline-v1');
    $v1Sig = $signer->signPayload($v1Payload);

    $manifest = [
        'event_id' => 10,
        'signing_keys' => [['kid' => 'tz-offline-v1', 'public_key' => $pubB64, 'status' => 'active']],
        'tickets' => [[
            'ticket_id' => $ticketId,
            'version' => 1,
            'status' => 'valid',
            'assigned_gate' => 'Gate-A',
            'kid' => 'tz-offline-v1',
        ]],
    ];

    expect($verifier->verify($v1Payload, $v1Sig, $manifest)->accepted)->toBeTrue();

    $dup = $verifier->verify($v1Payload, $v1Sig, $manifest, [$ticketId => true]);
    expect($dup->accepted)->toBeFalse()->and($dup->reasonCode)->toBe('ALREADY_SCANNED_LOCALLY');

    $manifest['tickets'][0]['version'] = 2;
    $stale = $verifier->verify($v1Payload, $v1Sig, $manifest);
    expect($stale->accepted)->toBeFalse()->and($stale->reasonCode)->toBe('STALE_TICKET_VERSION');

    $bad = $verifier->verify($v1Payload, base64_encode(str_repeat('x', 64)), $manifest);
    expect($bad->accepted)->toBeFalse()->and($bad->reasonCode)->toBe('INVALID_SIGNATURE');
});
""",

    "app/DTOs/Booking/SuggestBestSeatsData.php": r"""<?php

declare(strict_types=1);

namespace App\DTOs\Booking;

final readonly class SuggestBestSeatsData
{
    public function __construct(
        public int $eventId,
        public int $tierId,
        public int $seatCount,
    ) {
    }
}
""",

    "app/DTOs/Booking/SuggestedSeatsResultData.php": r"""<?php

declare(strict_types=1);

namespace App\DTOs\Booking;

final readonly class SuggestedSeatsResultData
{
    /**
     * @param list<array<string, mixed>> $seats
     */
    public function __construct(
        public int $eventId,
        public int $tierId,
        public string $sectionCode,
        public string $rowLabel,
        public string $averageQualityScore,
        public string $currency,
        public string $totalPrice,
        public bool $avoidsOrphanSeat,
        public array $seats,
    ) {
    }
}
""",

    "app/Http/Requests/Booking/SuggestBestSeatsRequest.php": r"""<?php

declare(strict_types=1);

namespace App\Http\Requests\Booking;

use App\DTOs\Booking\SuggestBestSeatsData;
use App\Models\Event;
use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

final class SuggestBestSeatsRequest extends FormRequest
{
    public function authorize(): bool
    {
        /** @var User|null $viewer */
        $viewer = $this->user('sanctum');

        return Gate::forUser($viewer)->allows('viewAny', Event::class);
    }

    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        $maxCount = (int) config('ticketzone.booking.max_suggest_seats', 10);

        return [
            'tier_id' => ['required', 'integer', 'min:1'],
            'seat_count' => ['required', 'integer', 'min:1', 'max:' . $maxCount],
        ];
    }

    public function toDto(): SuggestBestSeatsData
    {
        /** @var array{tier_id: int|string, seat_count: int|string} $v */
        $v = $this->validated();

        return new SuggestBestSeatsData(
            eventId: (int) $this->route('eventId'),
            tierId: (int) $v['tier_id'],
            seatCount: (int) $v['seat_count'],
        );
    }
}
""",

    "app/Services/Booking/AntiOrphanSeatService.php": r"""<?php

declare(strict_types=1);

namespace App\Services\Booking;

use App\Exceptions\Domain\OrphanSeatViolationException;

final readonly class AntiOrphanSeatService
{
    /**
     * Validates that selecting $selectedSeatIds does not create a NEW isolated single available seat.
     *
     * @param array<string, list<array{event_seat_id: int, row_label: string, seat_index_in_row: int, is_available: bool}>> $rowsByKey
     * @param list<int> $selectedSeatIds
     */
    public function assertNoNewOrphanSeats(array $rowsByKey, array $selectedSeatIds): void
    {
        $selectedLookup = array_flip($selectedSeatIds);

        foreach ($rowsByKey as $rowSeats) {
            $rowSelectedIds = $this->extractSelectedIdsInRow($rowSeats, $selectedLookup);

            if ($rowSelectedIds === []) {
                continue;
            }

            if ($this->createsNewOrphanInRow($rowSeats, $selectedLookup)) {
                $rowLabel = $rowSeats[0]['row_label'];
                $suggestion = $this->findShiftSuggestion($rowSeats, $rowSelectedIds);

                throw OrphanSeatViolationException::withSuggestions($rowLabel, $suggestion);
            }
        }
    }

    /**
     * @param list<array{event_seat_id: int, row_label: string, seat_index_in_row: int, is_available: bool}> $rowSeats
     * @param array<int, int> $selectedLookup
     */
    public function createsNewOrphanInRow(array $rowSeats, array $selectedLookup): bool
    {
        $beforeRuns = $this->computeAvailableRunLengths($rowSeats, []);
        $afterRuns = $this->computeAvailableRunLengths($rowSeats, $selectedLookup);

        foreach ($afterRuns as $seatId => $afterLength) {
            if ($afterLength === 1 && ($beforeRuns[$seatId] ?? 0) > 1) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param list<array{event_seat_id: int, row_label: string, seat_index_in_row: int, is_available: bool}> $rowSeats
     * @param array<int, int> $selectedLookup
     * @return list<int>
     */
    private function extractSelectedIdsInRow(array $rowSeats, array $selectedLookup): array
    {
        $ids = [];
        foreach ($rowSeats as $seat) {
            if (isset($selectedLookup[$seat['event_seat_id']])) {
                $ids[] = $seat['event_seat_id'];
            }
        }

        return $ids;
    }

    /**
     * Maps each remaining available event_seat_id to the length of its contiguous available run.
     *
     * @param list<array{event_seat_id: int, row_label: string, seat_index_in_row: int, is_available: bool}> $rowSeats
     * @param array<int, int> $selectedLookup
     * @return array<int, int>
     */
    private function computeAvailableRunLengths(array $rowSeats, array $selectedLookup): array
    {
        $runs = [];
        $currentRun = [];
        $prevIndex = null;

        foreach ($rowSeats as $seat) {
            $id = $seat['event_seat_id'];
            $idx = $seat['seat_index_in_row'];
            $available = $seat['is_available'] && ! isset($selectedLookup[$id]);

            if (! $available) {
                $this->flushRun($runs, $currentRun);
                $prevIndex = null;
                continue;
            }

            if ($prevIndex !== null && $idx !== ($prevIndex + 1)) {
                $this->flushRun($runs, $currentRun);
            }

            $currentRun[] = $id;
            $prevIndex = $idx;
        }

        $this->flushRun($runs, $currentRun);

        return $runs;
    }

    /**
     * @param array<int, int> $runs
     * @param list<int> $currentRun
     */
    private function flushRun(array &$runs, array &$currentRun): void
    {
        $len = count($currentRun);
        foreach ($currentRun as $seatId) {
            $runs[$seatId] = $len;
        }
        $currentRun = [];
    }

    /**
     * Attempts shifting the selection by -1 or +1 seat (or nearest clean contiguous block) in the same row.
     *
     * @param list<array{event_seat_id: int, row_label: string, seat_index_in_row: int, is_available: bool}> $rowSeats
     * @param list<int> $rowSelectedIds
     * @return list<int>
     */
    private function findShiftSuggestion(array $rowSeats, array $rowSelectedIds): array
    {
        $count = count($rowSelectedIds);
        $total = count($rowSeats);
        $firstPos = 0;

        foreach ($rowSeats as $pos => $seat) {
            if ($seat['event_seat_id'] === $rowSelectedIds[0]) {
                $firstPos = $pos;
                break;
            }
        }

        $candidateStarts = [$firstPos - 1, $firstPos + 1];
        for ($i = 0; $i <= ($total - $count); $i++) {
            $candidateStarts[] = $i;
        }

        foreach (array_unique($candidateStarts) as $start) {
            if ($start < 0 || ($start + $count) > $total) {
                continue;
            }

            $window = array_slice($rowSeats, $start, $count);
            if (! $this->isContiguousAvailableWindow($window)) {
                continue;
            }

            $candidateIds = array_map(static fn (array $s): int => $s['event_seat_id'], $window);
            if (! $this->createsNewOrphanInRow($rowSeats, array_flip($candidateIds))) {
                return $candidateIds;
            }
        }

        return [];
    }

    /**
     * @param list<array{event_seat_id: int, row_label: string, seat_index_in_row: int, is_available: bool}> $window
     */
    private function isContiguousAvailableWindow(array $window): bool
    {
        $prevIdx = null;
        foreach ($window as $seat) {
            if (! $seat['is_available']) {
                return false;
            }
            if ($prevIdx !== null && $seat['seat_index_in_row'] !== ($prevIdx + 1)) {
                return false;
            }
            $prevIdx = $seat['seat_index_in_row'];
        }

        return true;
    }
}
""",

    "app/Services/Booking/SuggestBestSeatsService.php": r"""<?php

declare(strict_types=1);

namespace App\Services\Booking;

use App\DTOs\Booking\SuggestBestSeatsData;
use App\DTOs\Booking\SuggestedSeatsResultData;
use App\Exceptions\Domain\BusinessRuleViolationException;
use App\Exceptions\Domain\EventNotFoundException;
use App\Repositories\Contracts\SeatHoldRepositoryInterface;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

final readonly class SuggestBestSeatsService
{
    public function __construct(
        private SeatHoldRepositoryInterface $seatHolds,
        private AntiOrphanSeatService $antiOrphan,
    ) {
    }

    public function execute(SuggestBestSeatsData $data): SuggestedSeatsResultData
    {
        if ($this->seatHolds->findBookableEventById($data->eventId) === null) {
            throw EventNotFoundException::forId($data->eventId);
        }

        $now = CarbonImmutable::now('UTC');
        $availableSeats = $this->seatHolds->getAvailableSeatsForTier($data->eventId, $data->tierId, $now);

        if ($availableSeats->count() < $data->seatCount) {
            throw BusinessRuleViolationException::withCode(
                'NO_CONTIGUOUS_SEATS_AVAILABLE',
                'Not enough contiguous seats are available in the requested tier.',
            );
        }

        $best = $this->findBestContiguousCandidate($availableSeats, $data->seatCount);

        if ($best === null) {
            throw BusinessRuleViolationException::withCode(
                'NO_CONTIGUOUS_SEATS_AVAILABLE',
                'No contiguous block of seats matches the requested count in this tier.',
            );
        }

        return $this->buildResultDto($data, $best);
    }

    /**
     * @param Collection<int, object> $availableSeats
     * @return array{seats: list<object>, avg_score: string, avoids_orphan: bool}|null
     */
    private function findBestContiguousCandidate(Collection $availableSeats, int $seatCount): ?array
    {
        $byRow = $this->groupSeatsByRow($availableSeats);
        $bestClean = null;
        $bestFallback = null;

        foreach ($byRow as $rowObjects) {
            $rowMeta = $this->toOrphanRowMeta($rowObjects);
            $windows = $this->extractContiguousWindows($rowObjects, $seatCount);

            foreach ($windows as $window) {
                $avgScore = $this->calculateAverageQuality($window);
                $ids = array_map(static fn (object $s): int => (int) $s->event_seat_id, $window);
                $avoidsOrphan = ! $this->antiOrphan->createsNewOrphanInRow($rowMeta, array_flip($ids));

                $candidate = ['seats' => $window, 'avg_score' => $avgScore, 'avoids_orphan' => $avoidsOrphan];

                if ($avoidsOrphan && $this->isBetterCandidate($candidate, $bestClean)) {
                    $bestClean = $candidate;
                } elseif (! $avoidsOrphan && $this->isBetterCandidate($candidate, $bestFallback)) {
                    $bestFallback = $candidate;
                }
            }
        }

        return $bestClean ?? $bestFallback;
    }

    /**
     * @param Collection<int, object> $seats
     * @return array<string, list<object>>
     */
    private function groupSeatsByRow(Collection $seats): array
    {
        $grouped = [];
        foreach ($seats as $seat) {
            $key = $seat->section_code . '::' . $seat->row_label;
            $grouped[$key][] = $seat;
        }

        return $grouped;
    }

    /**
     * @param list<object> $rowObjects
     * @return list<array{event_seat_id: int, row_label: string, seat_index_in_row: int, is_available: bool}>
     */
    private function toOrphanRowMeta(array $rowObjects): array
    {
        return array_map(static fn (object $s): array => [
            'event_seat_id' => (int) $s->event_seat_id,
            'row_label' => (string) $s->row_label,
            'seat_index_in_row' => (int) $s->seat_index_in_row,
            'is_available' => true,
        ], $rowObjects);
    }

    /**
     * @param list<object> $rowObjects
     * @return list<list<object>>
     */
    private function extractContiguousWindows(array $rowObjects, int $seatCount): array
    {
        $windows = [];
        $total = count($rowObjects);

        for ($i = 0; $i <= ($total - $seatCount); $i++) {
            $slice = array_slice($rowObjects, $i, $seatCount);
            if ($this->areObjectsContiguous($slice)) {
                $windows[] = $slice;
            }
        }

        return $windows;
    }

    /**
     * @param list<object> $slice
     */
    private function areObjectsContiguous(array $slice): bool
    {
        $prev = null;
        foreach ($slice as $seat) {
            $idx = (int) $seat->seat_index_in_row;
            if ($prev !== null && $idx !== ($prev + 1)) {
                return false;
            }
            $prev = $idx;
        }

        return true;
    }

    /**
     * @param list<object> $window
     */
    private function calculateAverageQuality(array $window): string
    {
        $sum = '0.000';
        foreach ($window as $seat) {
            /** @var numeric-string $score */
            $score = (string) $seat->quality_score;
            $sum = bcadd($sum, $score, 3);
        }

        return bcdiv($sum, (string) count($window), 3);
    }

    /**
     * @param array{seats: list<object>, avg_score: string, avoids_orphan: bool} $candidate
     * @param array{seats: list<object>, avg_score: string, avoids_orphan: bool}|null $currentBest
     */
    private function isBetterCandidate(array $candidate, ?array $currentBest): bool
    {
        if ($currentBest === null) {
            return true;
        }

        /** @var numeric-string $candScore */
        $candScore = $candidate['avg_score'];
        /** @var numeric-string $bestScore */
        $bestScore = $currentBest['avg_score'];

        return bccomp($candScore, $bestScore, 3) > 0;
    }

    /**
     * @param array{seats: list<object>, avg_score: string, avoids_orphan: bool} $best
     */
    private function buildResultDto(SuggestBestSeatsData $data, array $best): SuggestedSeatsResultData
    {
        $totalPrice = '0.00';
        $currency = (string) $best['seats'][0]->currency;
        $mapped = [];

        foreach ($best['seats'] as $s) {
            /** @var numeric-string $price */
            $price = (string) $s->price;
            $totalPrice = bcadd($totalPrice, $price, 2);
            $mapped[] = [
                'event_seat_id' => (int) $s->event_seat_id,
                'seat_number' => (string) $s->seat_number,
                'row_label' => (string) $s->row_label,
                'seat_index_in_row' => (int) $s->seat_index_in_row,
                'x_coord' => (float) $s->x_coord,
                'y_coord' => (float) $s->y_coord,
                'quality_score' => (string) $s->quality_score,
                'price' => $price,
            ];
        }

        return new SuggestedSeatsResultData(
            eventId: $data->eventId,
            tierId: $data->tierId,
            sectionCode: (string) $best['seats'][0]->section_code,
            rowLabel: (string) $best['seats'][0]->row_label,
            averageQualityScore: $best['avg_score'],
            currency: $currency,
            totalPrice: $totalPrice,
            avoidsOrphanSeat: $best['avoids_orphan'],
            seats: $mapped,
        );
    }
}
""",

    "app/Http/Resources/Booking/SuggestedSeatsResource.php": r"""<?php

declare(strict_types=1);

namespace App\Http\Resources\Booking;

use App\DTOs\Booking\SuggestedSeatsResultData;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @property SuggestedSeatsResultData $resource
 */
final class SuggestedSeatsResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'event_id' => $this->resource->eventId,
            'tier_id' => $this->resource->tierId,
            'section_code' => $this->resource->sectionCode,
            'row_label' => $this->resource->rowLabel,
            'average_quality_score' => $this->resource->averageQualityScore,
            'currency' => $this->resource->currency,
            'total_price' => $this->resource->totalPrice,
            'avoids_orphan_seat' => $this->resource->avoidsOrphanSeat,
            'seats' => $this->resource->seats,
        ];
    }
}
""",

    "app/Http/Controllers/Booking/SuggestBestSeatsController.php": r"""<?php

declare(strict_types=1);

namespace App\Http\Controllers\Booking;

use App\Http\Requests\Booking\SuggestBestSeatsRequest;
use App\Http\Resources\Booking\SuggestedSeatsResource;
use App\Services\Booking\SuggestBestSeatsService;

final readonly class SuggestBestSeatsController
{
    public function __invoke(
        SuggestBestSeatsRequest $request,
        SuggestBestSeatsService $service,
    ): SuggestedSeatsResource {
        return new SuggestedSeatsResource($service->execute($request->toDto()));
    }
}
""",

    "tests/Unit/Services/Booking/AntiOrphanSeatServiceTest.php": r"""<?php

declare(strict_types=1);

use App\Exceptions\Domain\OrphanSeatViolationException;
use App\Services\Booking\AntiOrphanSeatService;

it('rejects selections that create a new orphan seat and suggests shifting by one seat', function (): void {
    $service = new AntiOrphanSeatService();

    // Row A has 4 available seats: IDs 101, 102, 103, 104 (indices 1..4)
    $rows = [
        'VIP::A' => [
            ['event_seat_id' => 101, 'row_label' => 'A', 'seat_index_in_row' => 1, 'is_available' => true],
            ['event_seat_id' => 102, 'row_label' => 'A', 'seat_index_in_row' => 2, 'is_available' => true],
            ['event_seat_id' => 103, 'row_label' => 'A', 'seat_index_in_row' => 3, 'is_available' => true],
            ['event_seat_id' => 104, 'row_label' => 'A', 'seat_index_in_row' => 4, 'is_available' => true],
        ],
    ];

    // Selecting seat 102 leaves 101 isolated -> must throw 422 with shift suggestion [101]
    try {
        $service->assertNoNewOrphanSeats($rows, [102]);
        test()->fail('Expected OrphanSeatViolationException was not thrown.');
    } catch (OrphanSeatViolationException $e) {
        expect($e->httpStatus())->toBe(422)
            ->and($e->errorCode())->toBe('ORPHAN_SEAT_VIOLATION')
            ->and($e->details()['row_label'])->toBe('A')
            ->and($e->details()['suggested_event_seat_ids'])->toBe([101]);
    }

    // Selecting [101, 102] leaves [103, 104] (length 2) -> valid!
    $service->assertNoNewOrphanSeats($rows, [101, 102]);
    expect(true)->toBeTrue();
});

it('does not penalize users for pre-existing orphan seats elsewhere in the row', function (): void {
    $service = new AntiOrphanSeatService();

    // Seat 1 is already a pre-existing orphan (seat 2 is sold); seats 3,4,5 are available
    $rows = [
        'MAIN::B' => [
            ['event_seat_id' => 201, 'row_label' => 'B', 'seat_index_in_row' => 1, 'is_available' => true],
            ['event_seat_id' => 202, 'row_label' => 'B', 'seat_index_in_row' => 2, 'is_available' => false],
            ['event_seat_id' => 203, 'row_label' => 'B', 'seat_index_in_row' => 3, 'is_available' => true],
            ['event_seat_id' => 204, 'row_label' => 'B', 'seat_index_in_row' => 4, 'is_available' => true],
            ['event_seat_id' => 205, 'row_label' => 'B', 'seat_index_in_row' => 5, 'is_available' => true],
        ],
    ];

    // Selecting [203, 204, 205] leaves zero new orphans -> must pass
    $service->assertNoNewOrphanSeats($rows, [203, 204, 205]);
    expect(true)->toBeTrue();
});
""",

    "tests/Feature/Booking/SeatIntelligenceFlowTest.php": r"""<?php

declare(strict_types=1);

use App\Models\Event;
use App\Models\EventTicketTier;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;

it('suggests highest quality contiguous seats that avoid creating orphans and enforces UC-C15 during hold', function (): void {
    $event = Event::factory()->create(['max_holds_per_user' => 6]);
    $tier = EventTicketTier::factory()->create([
        'event_id' => $event->id,
        'name' => 'VIP',
        'price' => '50000.00',
        'currency' => 'SYP',
    ]);

    // Row A has 4 seats: center seats (A2, A3) have 99.000 quality, edges (A1, A4) have 85.000.
    // Picking [A2, A3] would leave A1 and A4 orphaned, so UC-C14 must prefer [A1, A2] or [A3, A4]!
    $scores = [1 => '85.000', 2 => '99.000', 3 => '99.000', 4 => '85.000'];
    $eventSeatIds = [];

    foreach ($scores as $index => $score) {
        $seatId = DB::table('seats')->insertGetId([
            'venue_layout_id' => $event->venue_layout_id,
            'section_code' => 'VIP',
            'row_label' => 'A',
            'seat_index_in_row' => $index,
            'seat_number' => 'A' . $index,
            'x_coord' => (float) ($index * 40),
            'y_coord' => 50.0,
            'quality_score' => $score,
        ]);

        $eventSeatIds[$index] = DB::table('event_seats')->insertGetId([
            'event_id' => $event->id,
            'seat_id' => $seatId,
            'tier_id' => $tier->id,
            'row_label' => 'A',
            'seat_index_in_row' => $index,
            'price' => '50000.00',
            'status' => 'available',
            'version' => 1,
            'created_at' => CarbonImmutable::now('UTC'),
            'updated_at' => CarbonImmutable::now('UTC'),
        ]);
    }

    // 1. UC-C14: Suggest 2 best seats -> avoids orphan by recommending [A1, A2] (avg 92.000)
    $suggestRes = $this->getJson("/api/v1/events/{$event->id}/seats/suggest?tier_id={$tier->id}&seat_count=2");
    $suggestRes->assertOk()
        ->assertJsonPath('data.avoids_orphan_seat', true)
        ->assertJsonPath('data.average_quality_score', '92.000')
        ->assertJsonPath('data.total_price', '100000.00')
        ->assertJsonPath('data.seats.0.event_seat_id', $eventSeatIds[1])
        ->assertJsonPath('data.seats.1.event_seat_id', $eventSeatIds[2]);

    // 2. UC-C15: Manually trying to hold [A2, A3] is rejected with 422 + shift suggestion
    $customer = User::factory()->create();
    Sanctum::actingAs($customer);

    $orphanRes = $this->withHeader('Idempotency-Key', 'orphan-test-001')
        ->postJson("/api/v1/events/{$event->id}/holds", [
            'event_seat_ids' => [$eventSeatIds[2], $eventSeatIds[3]],
        ]);

    $orphanRes->assertStatus(422)
        ->assertJsonPath('error.code', 'ORPHAN_SEAT_VIOLATION')
        ->assertJsonPath('error.details.suggested_event_seat_ids', [$eventSeatIds[1], $eventSeatIds[2]]);

    // 3. Holding the suggested [A1, A2] succeeds cleanly
    $this->withHeader('Idempotency-Key', 'orphan-test-002')
        ->postJson("/api/v1/events/{$event->id}/holds", [
            'event_seat_ids' => [$eventSeatIds[1], $eventSeatIds[2]],
        ])->assertCreated();
});
""",

}

for path, content in files.items():
    os.makedirs(os.path.dirname(path), exist_ok=True)
    with open(path, "w", encoding="utf-8", newline="\n") as f:
        f.write(content)
    print(f"Created/Updated: {path}")

print(f"\nDone! Processed {len(files)} files successfully.")
