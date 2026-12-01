<?php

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
