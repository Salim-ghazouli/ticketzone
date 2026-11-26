<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\Venue;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

final class VenueLayoutSeeder extends Seeder
{
    public function run(): void
    {
        $venue = Venue::query()->select(['id'])->orderBy('id')->first();

        if ($venue === null) {
            return;
        }

        $exists = DB::table('venue_layouts')
            ->where('venue_id', $venue->id)
            ->where('version', 1)
            ->exists();

        if ($exists) {
            return;
        }

        $now = CarbonImmutable::now('UTC');
        $layoutId = DB::table('venue_layouts')->insertGetId([
            'venue_id' => $venue->id,
            'version' => 1,
            'schema_version' => 1,
            'layout_schema_json' => json_encode([
                'stage' => ['position' => 'north', 'label' => 'Main Stage'],
                'sections' => ['VIP', 'MAIN'],
            ], JSON_THROW_ON_ERROR),
            'is_active' => true,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $seats = [];
        // Row A (VIP): 10 seats
        for ($i = 1; $i <= 10; $i++) {
            $seats[] = [
                'venue_layout_id' => $layoutId,
                'section_code' => 'VIP',
                'row_label' => 'A',
                'seat_index_in_row' => $i,
                'seat_number' => 'A' . $i,
                'x_coord' => (float) ($i * 40),
                'y_coord' => 50.0,
                'quality_score' => '95.000',
            ];
        }

        // Rows B & C (MAIN): 20 seats
        foreach (['B' => 100.0, 'C' => 150.0] as $rowLabel => $yCoord) {
            for ($i = 1; $i <= 10; $i++) {
                $seats[] = [
                    'venue_layout_id' => $layoutId,
                    'section_code' => 'MAIN',
                    'row_label' => $rowLabel,
                    'seat_index_in_row' => $i,
                    'seat_number' => $rowLabel . $i,
                    'x_coord' => (float) ($i * 40),
                    'y_coord' => $yCoord,
                    'quality_score' => '75.000',
                ];
            }
        }

        DB::table('seats')->insert($seats);
    }
}
