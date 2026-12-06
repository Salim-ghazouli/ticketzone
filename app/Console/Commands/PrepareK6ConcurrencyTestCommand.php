<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Enums\EventSeatStatus;
use App\Enums\EventStatus;
use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

final class PrepareK6ConcurrencyTestCommand extends Command
{
    protected $signature = 'ticketzone:k6-prepare-e1 {--users=200 : Number of concurrent virtual users}';

    protected $description = 'Prepare 200 verified users, Sanctum tokens, and a target seat for k6 E1 concurrency test';

    public function handle(): int
    {
        if (app()->isProduction()) {
            $this->error('This load-test preparation command is strictly forbidden in production.');

            return self::FAILURE;
        }

        $userCount = max(1, (int) $this->option('users'));
        $now = CarbonImmutable::now('UTC');

        $tokens = $this->prepareVirtualUsersAndTokens($userCount, $now);
        [$eventId, $eventSeatId] = $this->createTargetEventAndSeat($now);

        $fixtureDir = base_path('load-tests/k6');
        if (! is_dir($fixtureDir)) {
            mkdir($fixtureDir, 0755, true);
        }

        $fixturePath = $fixtureDir . '/e1_fixture.json';
        $payload = [
            'run_id' => $now->format('YmdHis'),
            'event_id' => $eventId,
            'event_seat_id' => $eventSeatId,
            'tokens' => $tokens,
        ];

        file_put_contents($fixturePath, json_encode($payload, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR));

        $this->info(sprintf(
            'E1 fixture ready: event_id=%d, event_seat_id=%d, users=%d -> %s',
            $eventId,
            $eventSeatId,
            count($tokens),
            $fixturePath,
        ));

        return self::SUCCESS;
    }

    /**
     * @return list<string>
     */
    private function prepareVirtualUsersAndTokens(int $userCount, CarbonImmutable $now): array
    {
        $passwordHash = Hash::make('LoadTestPass123');
        $tokens = [];
        $expiresAt = $now->addHours(2);

        for ($i = 1; $i <= $userCount; $i++) {
            $phone = sprintf('+963990%06d', $i);

            /** @var User $user */
            $user = User::query()->firstOrCreate(
                ['phone' => $phone],
                [
                    'name' => 'K6 Load User ' . $i,
                    'phone_verified_at' => $now,
                    'password_hash' => $passwordHash,
                    'role' => UserRole::Customer,
                    'status' => UserStatus::Active,
                    'preferences_schema_version' => 1,
                ],
            );

            $user->tokens()->where('name', 'k6-e1-vu')->delete();
            $tokens[] = $user->createToken('k6-e1-vu', ['*'], $expiresAt)->plainTextToken;
        }

        return $tokens;
    }

    /**
     * @return array{0: int, 1: int}
     */
    private function createTargetEventAndSeat(CarbonImmutable $now): array
    {
        return DB::transaction(static function () use ($now): array {
            $ownerId = (int) DB::table('users')->orderBy('id')->value('id');

            $categoryId = (int) (DB::table('categories')->where('slug', 'k6-load-test')->value('id')
                ?? DB::table('categories')->insertGetId([
                    'name' => 'K6 Load Test',
                    'slug' => 'k6-load-test',
                    'created_at' => $now,
                    'updated_at' => $now,
                ]));

            $venueId = DB::table('venues')->insertGetId([
                'owner_user_id' => $ownerId,
                'name' => 'K6 Benchmark Hall ' . $now->timestamp,
                'city' => 'Damascus',
                'total_capacity' => 100,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            $layoutId = DB::table('venue_layouts')->insertGetId([
                'venue_id' => $venueId,
                'version' => 1,
                'schema_version' => 1,
                'layout_schema_json' => json_encode(['stage' => 'north'], JSON_THROW_ON_ERROR),
                'is_active' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            $seatId = DB::table('seats')->insertGetId([
                'venue_layout_id' => $layoutId,
                'section_code' => 'VIP',
                'row_label' => 'A',
                'seat_index_in_row' => 1,
                'seat_number' => 'A1',
                'x_coord' => 50.0,
                'y_coord' => 50.0,
                'quality_score' => '99.000',
            ]);

            $startsAt = $now->addDays(10);
            $eventId = DB::table('events')->insertGetId([
                'organizer_user_id' => $ownerId,
                'venue_id' => $venueId,
                'venue_layout_id' => $layoutId,
                'category_id' => $categoryId,
                'title' => 'K6 E1 Concurrency Benchmark ' . $now->format('His'),
                'starts_at' => $startsAt,
                'doors_open_at' => $startsAt->subHour(),
                'status' => EventStatus::Published->value,
                'resale_allowed' => false,
                'max_resale_markup_ratio' => '1.20',
                'resale_cutoff_minutes' => 120,
                'max_holds_per_user' => 4,
                'anti_orphan_enabled' => false,
                'snapshot_schema_version' => 1,
                'layout_snapshot_json' => json_encode(['stage' => 'north'], JSON_THROW_ON_ERROR),
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            $tierId = DB::table('event_ticket_tiers')->insertGetId([
                'event_id' => $eventId,
                'name' => 'VIP',
                'currency' => 'SYP',
                'price' => '100000.00',
                'assigned_gate' => 'Gate-1',
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            $eventSeatId = DB::table('event_seats')->insertGetId([
                'event_id' => $eventId,
                'seat_id' => $seatId,
                'tier_id' => $tierId,
                'row_label' => 'A',
                'seat_index_in_row' => 1,
                'price' => '100000.00',
                'status' => EventSeatStatus::Available->value,
                'held_by_user_id' => null,
                'hold_token' => null,
                'hold_expires_at' => null,
                'version' => 1,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            return [$eventId, $eventSeatId];
        });
    }
}
