<?php

declare(strict_types=1);

namespace App\Services\Booking;

use App\DTOs\Booking\SuggestBestSeatsData;
use App\DTOs\Booking\SuggestedSeatsResultData;
use App\Exceptions\Domain\BusinessRuleViolationException;
use App\Exceptions\Domain\EventNotFoundException;
use App\Repositories\Contracts\SeatHoldRepositoryInterface;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Config\Repository as ConfigRepository;
use Illuminate\Support\Collection;

final readonly class SuggestBestSeatsService
{
    public function __construct(
        private SeatHoldRepositoryInterface $seatHolds,
        private AntiOrphanSeatService $antiOrphan,
        private ConfigRepository $config,
    ) {}

    public function execute(SuggestBestSeatsData $data): SuggestedSeatsResultData
    {
        $event = $this->seatHolds->findBookableEventById($data->eventId);

        if ($event === null) {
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

        $enforceAntiOrphan = (bool) $this->config->get('ticketzone.booking.anti_orphan_enabled', true)
            && (bool) $event->anti_orphan_enabled;

        $best = $this->findBestContiguousCandidate($availableSeats, $data->seatCount, $enforceAntiOrphan);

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
    private function findBestContiguousCandidate(
        Collection $availableSeats,
        int $seatCount,
        bool $enforceAntiOrphan,
    ): ?array {
        $byRow = $this->groupSeatsByRow($availableSeats);
        $bestClean = null;
        $bestFallback = null;

        foreach ($byRow as $rowObjects) {
            $rowMeta = $this->toOrphanRowMeta($rowObjects);
            $windows = $this->extractContiguousWindows($rowObjects, $seatCount);

            foreach ($windows as $window) {
                $avgScore = $this->calculateAverageQuality($window);
                $ids = array_map(static fn(object $s): int => (int) $s->event_seat_id, $window);
                $avoidsOrphan = ! $this->antiOrphan->createsNewOrphanInRow($rowMeta, array_flip($ids));

                $candidate = ['seats' => $window, 'avg_score' => $avgScore, 'avoids_orphan' => $avoidsOrphan];

                if (! $enforceAntiOrphan) {
                    if ($this->isBetterCandidate($candidate, $bestClean)) {
                        $bestClean = $candidate;
                    }
                    continue;
                }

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
        return array_map(static fn(object $s): array => [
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
