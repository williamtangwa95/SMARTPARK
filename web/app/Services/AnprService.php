<?php

namespace App\Services;

use App\Models\AnprScan;
use App\Models\ParkingLocation;
use App\Models\User;
use App\Models\Vehicle;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

class AnprService
{
    public function __construct(
        private readonly AuditLogService $auditLogService
    ) {}

    private function client()
    {
        $headers = [];
        $apiKey = (string) config('smartpark.anpr.api_key', '');
        if ($apiKey !== '') {
            $headers['X-API-Key'] = $apiKey;
        }

        return Http::baseUrl((string) config('smartpark.anpr.base_url'))
            ->timeout((int) config('smartpark.anpr.timeout_seconds', 20))
            ->withHeaders($headers);
    }

    public function health(): array
    {
        try {
            $resp = $this->client()->get('/health');

            return [
                'reachable' => $resp->successful(),
                'status_code' => $resp->status(),
                'data' => $resp->json() ?? [],
            ];
        } catch (\Throwable $e) {
            return [
                'reachable' => false,
                'status_code' => 0,
                'error' => $e->getMessage(),
            ];
        }
    }

    public function diagnostics(): array
    {
        try {
            $resp = $this->client()->get('/api/diagnostics');

            return [
                'reachable' => $resp->successful(),
                'status_code' => $resp->status(),
                'data' => $resp->json() ?? [],
            ];
        } catch (\Throwable $e) {
            return [
                'reachable' => false,
                'status_code' => 0,
                'error' => $e->getMessage(),
            ];
        }
    }

    /**
     * Send an image to the Python PaddleOCR ANPR microservice and persist an AnprScan record.
     *
     * Never trusts OCR output automatically when confidence is below threshold or ambiguous.
     */
    public function scanForGate(
        UploadedFile $image,
        ParkingLocation $location,
        string $gateType = 'entry',
        ?User $actor = null
    ): AnprScan {
        $endpoint = match ($gateType) {
            'entry' => '/api/gates/entry/recognize',
            'exit' => '/api/gates/exit/recognize',
            default => '/api/recognize',
        };

        $response = $this->client()
            ->attach('image', fopen($image->getRealPath(), 'r'), $image->getClientOriginalName() ?: 'capture.jpg')
            ->post($endpoint, [
                'location_id' => (string) $location->id,
                'gate_type' => $gateType,
                'notify_webhook' => 'false',
            ]);

        if (! $response->successful()) {
            $msg = $response->json('error') ?? ('ANPR service returned HTTP '.$response->status());
            throw new RuntimeException("ANPR recognition failed: {$msg}");
        }

        $data = $response->json() ?? [];
        $threshold = (float) config('smartpark.anpr.confidence_threshold', 85.0);
        $confidence = isset($data['confidence']) ? (float) $data['confidence'] : null;
        $rawText = isset($data['raw_ocr_text']) ? (string) $data['raw_ocr_text'] : null;
        $normalized = Vehicle::normalizePlate($data['normalized_plate'] ?? $rawText);

        $needsReview = (bool) ($data['needs_manual_verification'] ?? false);
        if (! $normalized || $confidence === null || $confidence < $threshold) {
            $needsReview = true;
        }

        // Save local snapshot copy on Laravel storage for audit/receipt reference
        $storedSnapshot = $image->store("anpr/{$location->business_id}/{$location->id}", config('smartpark.uploads.disk', 'public'));

        return AnprScan::create([
            'event_id' => $data['event_id'] ?? (string) Str::uuid(),
            'business_id' => $location->business_id,
            'location_id' => $location->id,
            'gate_type' => $gateType,
            'raw_ocr_text' => $rawText,
            'normalized_plate' => $normalized ?: null,
            'confidence' => $confidence,
            'candidates_json' => $data['candidates'] ?? [],
            'snapshot_path' => $storedSnapshot,
            'recognized_at' => $data['recognized_at'] ?? now(),
            'verification_status' => $needsReview ? 'needs_review' : 'verified',
            'verified_by' => $needsReview ? null : $actor?->id,
        ]);
    }

    /**
     * Request the Python ANPR service to grab a live frame from an external IP / RTSP / HTTP camera.
     */
    public function scanFromStream(
        string $streamUrl,
        ParkingLocation $location,
        string $gateType = 'entry',
        ?User $actor = null
    ): AnprScan {
        $gateSegment = in_array($gateType, ['entry', 'exit', 'manual'], true) ? $gateType : 'entry';

        $response = $this->client()->post("/api/gates/{$gateSegment}/recognize-stream", [
            'stream_url' => $streamUrl,
            'location_id' => (string) $location->id,
        ]);

        if (! $response->successful()) {
            $msg = $response->json('error') ?? ('ANPR stream scan failed with HTTP '.$response->status());
            throw new RuntimeException($msg);
        }

        $data = $response->json() ?? [];
        $threshold = (float) config('smartpark.anpr.confidence_threshold', 85.0);
        $confidence = isset($data['confidence']) ? (float) $data['confidence'] : null;
        $rawText = isset($data['raw_ocr_text']) ? (string) $data['raw_ocr_text'] : null;
        $normalized = Vehicle::normalizePlate($data['normalized_plate'] ?? $rawText);

        $needsReview = (bool) ($data['needs_manual_verification'] ?? false);
        if (! $normalized || $confidence === null || $confidence < $threshold) {
            $needsReview = true;
        }

        $storedSnapshot = null;
        if (! empty($data['snapshot_base64'])) {
            $binary = base64_decode((string) $data['snapshot_base64'], true);
            if ($binary !== false) {
                $disk = config('smartpark.uploads.disk', 'public');
                $storedSnapshot = "anpr/{$location->business_id}/{$location->id}/cctv_".Str::random(12).'.jpg';
                Storage::disk($disk)->put($storedSnapshot, $binary);
            }
        }

        return AnprScan::create([
            'event_id' => $data['event_id'] ?? (string) Str::uuid(),
            'business_id' => $location->business_id,
            'location_id' => $location->id,
            'gate_type' => $gateSegment,
            'raw_ocr_text' => $rawText,
            'normalized_plate' => $normalized ?: null,
            'confidence' => $confidence,
            'candidates_json' => $data['candidates'] ?? [],
            'snapshot_path' => $storedSnapshot,
            'recognized_at' => $data['recognized_at'] ?? now(),
            'verification_status' => $needsReview ? 'needs_review' : 'verified',
            'verified_by' => $needsReview ? null : $actor?->id,
        ]);
    }

    /**
     * Record attendant/manager manual verification or plate correction (audited).
     */
    public function verifyOrCorrect(AnprScan $scan, User $actor, string $finalPlate): AnprScan
    {
        $normalizedFinal = Vehicle::normalizePlate($finalPlate);
        $wasCorrected = $normalizedFinal !== (string) $scan->normalized_plate;

        $old = [
            'normalized_plate' => $scan->normalized_plate,
            'verification_status' => $scan->verification_status,
        ];

        $scan->update([
            'corrected_plate' => $wasCorrected ? $finalPlate : null,
            'verification_status' => $wasCorrected ? 'corrected' : 'verified',
            'verified_by' => $actor->id,
        ]);

        if ($wasCorrected) {
            $this->auditLogService->log(
                action: 'anpr.plate_corrected',
                actor: $actor,
                auditable: $scan,
                oldValues: $old,
                newValues: [
                    'corrected_plate' => $finalPlate,
                    'normalized_final' => $normalizedFinal,
                    'verification_status' => 'corrected',
                ],
                businessId: $scan->business_id,
                locationId: $scan->location_id,
            );
        }

        return $scan->fresh();
    }
}
