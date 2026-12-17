<?php

namespace App\Services;

use App\Models\ParkingSession;
use Carbon\Carbon;
use Carbon\CarbonInterface;

class BillingEngine
{
    /**
     * Calculate billable hours and total fee server-side.
     *
     * Rules:
     * - Consistent business timezone (default Africa/Dar_es_Salaam).
     * - No grace period.
     * - Every started hour is billed as a full hour: ceil(duration_minutes / 60).
     * - Minimum 1 billable hour once a valid session exists (including 0-minute duration).
     * - Always uses the entry_hourly_rate snapshotted at session creation.
     */
    public function calculate(ParkingSession $session, ?CarbonInterface $exitTime = null): array
    {
        $appTimezone = (string) config('app.timezone', 'Africa/Dar_es_Salaam');
        $timezone = $session->business?->timezone ?? config('smartpark.default_timezone', 'Africa/Dar_es_Salaam');

        $entry = Carbon::parse($session->entry_time, $appTimezone)->setTimezone($timezone)->startOfSecond();
        $exit = ($exitTime ? Carbon::parse($exitTime) : now())->setTimezone($timezone)->startOfSecond();

        $durationSeconds = max(0, (int) $entry->diffInSeconds($exit, false));
        $durationMinutesExact = $durationSeconds / 60.0;
        $totalWholeMinutes = (int) floor($durationSeconds / 60);
        $hoursPart = intdiv($totalWholeMinutes, 60);
        $minsPart = $totalWholeMinutes % 60;

        // Every started hour counts as a full hour; minimum 1 hour
        $billableHours = $durationSeconds === 0
            ? 1
            : (int) max(1, (int) ceil($durationMinutesExact / 60.0));

        $hourlyRate = (float) $session->entry_hourly_rate;
        $totalAmount = round($billableHours * $hourlyRate, 2);

        return [
            'timezone' => $timezone,
            'entry_time' => $entry,
            'exit_time' => $exit,
            'duration_seconds' => $durationSeconds,
            'duration_minutes' => (int) round($durationMinutesExact),
            'duration_formatted' => $hoursPart > 0
                ? "{$hoursPart} hr {$minsPart} min"
                : "{$minsPart} min",
            'billable_hours' => $billableHours,
            'entry_hourly_rate' => $hourlyRate,
            'total_amount' => $totalAmount,
        ];
    }
}
