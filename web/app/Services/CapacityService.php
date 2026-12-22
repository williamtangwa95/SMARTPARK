<?php

namespace App\Services;

use App\Models\ParkingCapacity;
use App\Models\ParkingSession;
use Illuminate\Support\Collection;

class CapacityService
{
    /**
     * Real-time occupancy derived strictly from active/pending-payment sessions.
     */
    public function getCategoryOccupancy(int $locationId, int $categoryId, bool $lockCapacityRow = false): array
    {
        $capacityQuery = ParkingCapacity::query()
            ->where('location_id', $locationId)
            ->where('vehicle_category_id', $categoryId);

        if ($lockCapacityRow) {
            $capacityQuery->lockForUpdate();
        }

        $capacity = $capacityQuery->first();
        $totalSpaces = $capacity ? (int) $capacity->total_spaces : 0;

        $occupiedSpaces = ParkingSession::query()
            ->where('location_id', $locationId)
            ->where('vehicle_category_id', $categoryId)
            ->whereIn('session_status', [
                ParkingSession::STATUS_ACTIVE,
                ParkingSession::STATUS_PENDING_PAYMENT,
            ])
            ->count();

        $availableSpaces = max(0, $totalSpaces - $occupiedSpaces);
        $occupancyPercent = $totalSpaces > 0
            ? round(($occupiedSpaces / $totalSpaces) * 100, 2)
            : ($occupiedSpaces > 0 ? 100.0 : 0.0);

        return [
            'location_id' => $locationId,
            'vehicle_category_id' => $categoryId,
            'capacity_configured' => $capacity !== null,
            'total_spaces' => $totalSpaces,
            'occupied_spaces' => $occupiedSpaces,
            'available_spaces' => $availableSpaces,
            'occupancy_percent' => $occupancyPercent,
            'is_full' => $capacity !== null && $occupiedSpaces >= $totalSpaces,
        ];
    }

    /**
     * Single-location occupancy summary in 2 constant queries (no N+1 per category).
     */
    public function getLocationOccupancySummary(int $locationId): Collection
    {
        return $this->getBulkLocationOccupancySummary([$locationId])->get($locationId, collect());
    }

    /**
     * Bulk occupancy summary across ANY number of branches (50+, 200+, etc.) in exactly 2 SQL queries.
     *
     * @param  array<int, int>  $locationIds
     * @return Collection<int, Collection<int, array<string, mixed>>>
     */
    public function getBulkLocationOccupancySummary(array $locationIds): Collection
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $locationIds))));
        if ($ids === []) {
            return collect();
        }

        // Query 1: All capacities + category names across all requested branches
        $capacities = ParkingCapacity::query()
            ->with('category:id,name')
            ->whereIn('location_id', $ids)
            ->get();

        // Query 2: Grouped live active session counts per (location_id, vehicle_category_id)
        $occupiedMap = ParkingSession::query()
            ->selectRaw('location_id, vehicle_category_id, COUNT(*) as occupied_count')
            ->whereIn('location_id', $ids)
            ->whereIn('session_status', [
                ParkingSession::STATUS_ACTIVE,
                ParkingSession::STATUS_PENDING_PAYMENT,
            ])
            ->groupBy('location_id', 'vehicle_category_id')
            ->get()
            ->mapWithKeys(fn ($row) => [
                "{$row->location_id}:{$row->vehicle_category_id}" => (int) $row->occupied_count,
            ]);

        $grouped = $capacities->groupBy('location_id')->map(function (Collection $locCaps) use ($occupiedMap) {
            return $locCaps->map(function (ParkingCapacity $cap) use ($occupiedMap) {
                $totalSpaces = (int) $cap->total_spaces;
                $occupiedSpaces = (int) ($occupiedMap["{$cap->location_id}:{$cap->vehicle_category_id}"] ?? 0);
                $availableSpaces = max(0, $totalSpaces - $occupiedSpaces);
                $occupancyPercent = $totalSpaces > 0
                    ? round(($occupiedSpaces / $totalSpaces) * 100, 2)
                    : ($occupiedSpaces > 0 ? 100.0 : 0.0);

                return [
                    'location_id' => $cap->location_id,
                    'vehicle_category_id' => $cap->vehicle_category_id,
                    'category_name' => $cap->category?->name ?? 'Unknown',
                    'capacity_configured' => true,
                    'total_spaces' => $totalSpaces,
                    'occupied_spaces' => $occupiedSpaces,
                    'available_spaces' => $availableSpaces,
                    'occupancy_percent' => $occupancyPercent,
                    'is_full' => $occupiedSpaces >= $totalSpaces,
                ];
            })->values();
        });

        // Guarantee every requested location_id has a Collection entry
        $result = collect();
        foreach ($ids as $id) {
            $result->put($id, $grouped->get($id, collect()));
        }

        return $result;
    }
}
