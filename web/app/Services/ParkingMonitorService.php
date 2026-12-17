<?php

namespace App\Services;

use App\Models\CameraVehicleCount;
use App\Models\ParkingCamera;
use App\Models\ParkingSession;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class ParkingMonitorService
{
    private function client()
    {
        $headers = [];
        $apiKey = (string) config('smartpark.anpr.api_key', '');
        if ($apiKey !== '') {
            $headers['X-API-Key'] = $apiKey;
        }

        return Http::baseUrl((string) config('smartpark.anpr.base_url'))
            ->timeout((int) config('smartpark.anpr.timeout_seconds', 25))
            ->withHeaders($headers);
    }

    /**
     * Scan a single monitoring camera (either via its configured RTSP/HTTP stream URL
     * or via an uploaded test image) and persist the real vehicle count + annotated snapshot.
     *
     * Never fabricates or simulates counts when the camera or engine is unreachable.
     */
    public function scanCamera(
        ParkingCamera $camera,
        ?User $actor = null,
        ?UploadedFile $testImage = null
    ): array {
        if ($testImage === null && empty($camera->stream_url)) {
            $error = 'No stream URL configured on this camera. Add an RTSP/HTTP URL or upload a test frame.';
            $camera->update([
                'last_status' => ParkingCamera::STATUS_OFFLINE,
                'last_error' => $error,
                'last_checked_at' => now(),
            ]);

            return [
                'ok' => false,
                'error' => $error,
                'camera' => $camera->fresh(),
            ];
        }

        try {
            if ($testImage !== null) {
                $response = $this->client()
                    ->attach('image', fopen($testImage->getRealPath(), 'r'), $testImage->getClientOriginalName() ?: 'camera_frame.jpg')
                    ->post('/api/monitoring/count', [
                        'conf_threshold' => (string) ($camera->confidence_threshold ?: 0.30),
                    ]);
            } else {
                $response = $this->client()->post('/api/monitoring/count', [
                    'stream_url' => $camera->stream_url,
                    'conf_threshold' => (float) ($camera->confidence_threshold ?: 0.30),
                ]);
            }
        } catch (\Throwable $e) {
            $error = 'Could not reach vehicle counting service: '.$e->getMessage();
            $camera->update([
                'last_status' => ParkingCamera::STATUS_OFFLINE,
                'last_error' => $error,
                'last_checked_at' => now(),
            ]);

            return [
                'ok' => false,
                'error' => $error,
                'camera' => $camera->fresh(),
            ];
        }

        if (! $response->successful()) {
            $error = (string) ($response->json('error') ?? ('Monitoring service returned HTTP '.$response->status()));
            $camera->update([
                'last_status' => ParkingCamera::STATUS_OFFLINE,
                'last_error' => $error,
                'last_checked_at' => now(),
            ]);

            return [
                'ok' => false,
                'error' => $error,
                'camera' => $camera->fresh(),
            ];
        }

        $data = $response->json() ?? [];
        $detectedTotal = max(0, (int) ($data['total_vehicles'] ?? 0));
        $breakdown = is_array($data['breakdown'] ?? null)
            ? $data['breakdown']
            : ['car' => 0, 'motorcycle' => 0, 'bus' => 0, 'truck' => 0];
        $processingMs = isset($data['processing_time_ms']) ? (float) $data['processing_time_ms'] : null;

        $storedSnapshot = null;
        if (! empty($data['snapshot_base64'])) {
            $binary = base64_decode((string) $data['snapshot_base64'], true);
            if ($binary !== false) {
                $disk = config('smartpark.uploads.disk', 'public');
                $storedSnapshot = "monitoring/{$camera->business_id}/{$camera->location_id}/cam_{$camera->id}_".Str::random(10).'.jpg';
                Storage::disk($disk)->put($storedSnapshot, $binary);
            }
        }

        $camera->update([
            'last_vehicle_count' => $detectedTotal,
            'last_breakdown_json' => $breakdown,
            'last_snapshot_path' => $storedSnapshot ?? $camera->last_snapshot_path,
            'last_checked_at' => now(),
            'last_status' => ParkingCamera::STATUS_ONLINE,
            'last_error' => null,
        ]);

        // Aggregate across ALL active monitoring cameras at this branch
        $locationCameraTotal = (int) ParkingCamera::query()
            ->where('location_id', $camera->location_id)
            ->where('camera_role', ParkingCamera::ROLE_MONITORING)
            ->where('is_active', true)
            ->whereNotNull('last_vehicle_count')
            ->sum('last_vehicle_count');

        $systemActiveCount = ParkingSession::query()
            ->where('location_id', $camera->location_id)
            ->whereIn('session_status', [ParkingSession::STATUS_ACTIVE, ParkingSession::STATUS_PENDING_PAYMENT])
            ->count();

        $variance = $locationCameraTotal - $systemActiveCount;

        $record = CameraVehicleCount::create([
            'business_id' => $camera->business_id,
            'location_id' => $camera->location_id,
            'parking_camera_id' => $camera->id,
            'detected_total' => $detectedTotal,
            'breakdown_json' => $breakdown,
            'system_active_count' => $systemActiveCount,
            'location_camera_total' => $locationCameraTotal,
            'variance' => $variance,
            'snapshot_path' => $storedSnapshot,
            'processing_time_ms' => $processingMs,
            'triggered_by' => $actor?->id,
            'captured_at' => now(),
        ]);

        return [
            'ok' => true,
            'camera' => $camera->fresh(),
            'count_record' => $record,
            'detected_total' => $detectedTotal,
            'breakdown' => $breakdown,
            'location_camera_total' => $locationCameraTotal,
            'system_active_count' => $systemActiveCount,
            'variance' => $variance,
            'snapshot_url' => $storedSnapshot ? Storage::disk(config('smartpark.uploads.disk', 'public'))->url($storedSnapshot) : null,
            'processing_time_ms' => $processingMs,
        ];
    }

    /**
     * Compute overall & per-branch Actual (Camera Live Count) vs System (Active Parked Sessions) summary.
     */
    public function getReconciliationSummary(array $locationIds): array
    {
        $safeIds = $locationIds ?: [-1];

        $cameras = ParkingCamera::query()
            ->whereIn('location_id', $safeIds)
            ->where('camera_role', ParkingCamera::ROLE_MONITORING)
            ->get();

        $activeCountsByLocation = ParkingSession::query()
            ->selectRaw('location_id, COUNT(*) as active_count')
            ->whereIn('location_id', $safeIds)
            ->whereIn('session_status', [ParkingSession::STATUS_ACTIVE, ParkingSession::STATUS_PENDING_PAYMENT])
            ->groupBy('location_id')
            ->pluck('active_count', 'location_id');

        $byLocation = [];
        foreach ($locationIds as $locId) {
            $locCameras = $cameras->where('location_id', $locId);
            $activeCams = $locCameras->where('is_active', true);
            $checkedCams = $activeCams->filter(fn (ParkingCamera $c) => $c->last_vehicle_count !== null);

            $systemActive = (int) ($activeCountsByLocation[$locId] ?? 0);
            $cameraActual = $checkedCams->isNotEmpty()
                ? (int) $checkedCams->sum('last_vehicle_count')
                : null;
            $variance = $cameraActual !== null ? ($cameraActual - $systemActive) : null;

            $status = $this->classifyStatus($activeCams->count(), $checkedCams->count(), $variance);

            $byLocation[$locId] = [
                'location_id' => $locId,
                'total_cameras' => $locCameras->count(),
                'active_cameras' => $activeCams->count(),
                'checked_cameras' => $checkedCams->count(),
                'online_cameras' => $activeCams->where('last_status', ParkingCamera::STATUS_ONLINE)->count(),
                'camera_actual' => $cameraActual,
                'system_active' => $systemActive,
                'variance' => $variance,
                'status' => $status,
                'last_checked_at' => $checkedCams->max('last_checked_at'),
            ];
        }

        $totalActiveCams = $cameras->where('is_active', true)->count();
        $totalCheckedCams = $cameras->where('is_active', true)->filter(fn ($c) => $c->last_vehicle_count !== null)->count();
        $overallSystemActive = (int) $activeCountsByLocation->sum();
        $overallCameraActual = $totalCheckedCams > 0
            ? (int) $cameras->where('is_active', true)->whereNotNull('last_vehicle_count')->sum('last_vehicle_count')
            : null;
        $overallVariance = $overallCameraActual !== null ? ($overallCameraActual - $overallSystemActive) : null;

        return [
            'total_cameras' => $cameras->count(),
            'active_cameras' => $totalActiveCams,
            'checked_cameras' => $totalCheckedCams,
            'online_cameras' => $cameras->where('is_active', true)->where('last_status', ParkingCamera::STATUS_ONLINE)->count(),
            'camera_actual' => $overallCameraActual,
            'system_active' => $overallSystemActive,
            'variance' => $overallVariance,
            'status' => $this->classifyStatus($totalActiveCams, $totalCheckedCams, $overallVariance),
            'last_checked_at' => $cameras->where('is_active', true)->max('last_checked_at'),
            'by_location' => $byLocation,
        ];
    }

    private function classifyStatus(int $activeCams, int $checkedCams, ?int $variance): string
    {
        if ($activeCams === 0) {
            return 'no_cameras';
        }
        if ($checkedCams === 0 || $variance === null) {
            return 'unchecked';
        }
        if ($variance === 0) {
            return 'matched';
        }

        return $variance > 0 ? 'unregistered_detected' : 'fewer_detected';
    }
}
