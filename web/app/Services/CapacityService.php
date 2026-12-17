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

    public function getLocationOccupancySummary(int $locationId): Collection
    {
        $capacities = ParkingCapacity::query()
            ->with('category')
            ->where('location_id', $locationId)
            ->get();

        return $capacities->map(function (ParkingCapacity $cap) use ($locationId) {
            $stats = $this->getCategoryOccupancy($locationId, $cap->vehicle_category_id);
            $stats['category_name'] = $cap->category?->name ?? 'Unknown';

            return $stats;
        });
    }
}
