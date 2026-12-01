<?php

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

                // Escape hatch: allow booking if no clean alternative exists in the row (e.g. 2 of 3, or 1 of 2)
                if ($suggestion === []) {
                    continue;
                }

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

            $candidateIds = array_map(static fn(array $s): int => $s['event_seat_id'], $window);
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
