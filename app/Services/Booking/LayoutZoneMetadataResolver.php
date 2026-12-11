<?php

declare(strict_types=1);

namespace App\Services\Booking;

final readonly class LayoutZoneMetadataResolver
{
    /**
     * Indexes zones by their code (matching seats.section_code) from layout_snapshot_json.
     *
     * @param array<string, mixed>|null $layoutSnapshot
     * @return array<string, array{floor: int, sale_mode: string}>
     */
    public function indexZones(?array $layoutSnapshot): array
    {
        if ($layoutSnapshot === null || ! isset($layoutSnapshot['zones']) || ! is_array($layoutSnapshot['zones'])) {
            return [];
        }

        $indexed = [];
        foreach ($layoutSnapshot['zones'] as $zone) {
            if (! is_array($zone) || ! isset($zone['code'])) {
                continue;
            }
            $code = (string) $zone['code'];
            $indexed[$code] = [
                'floor' => isset($zone['floor']) ? (int) $zone['floor'] : 0,
                'sale_mode' => isset($zone['sale_mode']) ? (string) $zone['sale_mode'] : 'chair',
            ];
        }

        return $indexed;
    }

    /**
     * @param array<string, array{floor: int, sale_mode: string}> $zoneIndex
     * @return array{floor: int, table_code: ?string, sale_mode: string}
     */
    public function resolveForSeat(array $zoneIndex, string $sectionCode, string $rowLabel): array
    {
        $zone = $zoneIndex[$sectionCode] ?? ['floor' => 0, 'sale_mode' => 'chair'];
        $saleMode = $zone['sale_mode'];
        $tableCode = in_array($saleMode, ['table', 'both'], true) ? $rowLabel : null;

        return [
            'floor' => $zone['floor'],
            'table_code' => $tableCode,
            'sale_mode' => $saleMode,
        ];
    }
}
