<?php

namespace App\Http\Controllers;

use App\Models\AnprScan;
use App\Models\ParkingLocation;
use App\Models\Vehicle;
use App\Services\PaymentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class WebhookController extends Controller
{
    public function __construct(
        private readonly PaymentService $paymentService
    ) {}

    public function snippe(Request $request): JsonResponse
    {
        $rawBody = $request->getContent();
        $signature = $request->header('X-Snippe-Signature');
        $payload = $request->json()->all() ?: $request->all();

        $result = $this->paymentService->handleSnippeWebhook($payload, $signature, $rawBody);

        return response()->json([
            'ok' => true,
            'processed' => $result['processed'],
            'already_processed' => $result['already_processed'],
            'status' => $result['transaction']->status,
        ]);
    }

    /**
     * Receive real-time Entry / Exit ANPR camera events from the Python microservice
     * so attendants on the Dashboard receive instant Arrival & Exit Checkout popups.
     */
    public function anpr(Request $request): JsonResponse
    {
        $expectedKey = (string) config('smartpark.anpr.api_key', '');
        $webhookSecret = (string) config('smartpark.anpr.webhook_secret', '');
        $rawBody = $request->getContent();

        if ($webhookSecret !== '') {
            $providedSig = (string) $request->header('X-ANPR-Signature', '');
            $expectedSig = hash_hmac('sha256', $rawBody, $webhookSecret);
            abort_unless($providedSig !== '' && hash_equals($expectedSig, $providedSig), 401, 'Invalid ANPR webhook signature.');
        } elseif ($expectedKey !== '') {
            $providedKey = (string) $request->header('X-API-Key', '');
            abort_unless($providedKey !== '' && hash_equals($expectedKey, $providedKey), 401, 'Invalid ANPR API key.');
        }

        $data = $request->validate([
            'event_id' => ['nullable', 'string', 'max:64'],
            'location_id' => ['required', 'integer', 'exists:parking_locations,id'],
            'gate_type' => ['required', 'in:entry,exit,manual'],
            'raw_ocr_text' => ['nullable', 'string', 'max:64'],
            'normalized_plate' => ['nullable', 'string', 'max:32'],
            'confidence' => ['nullable', 'numeric'],
            'needs_manual_verification' => ['nullable', 'boolean'],
            'candidates' => ['nullable', 'array'],
            'recognized_at' => ['nullable', 'string'],
        ]);

        $location = ParkingLocation::findOrFail((int) $data['location_id']);
        $eventId = $data['event_id'] ?: (string) Str::uuid();

        $existing = AnprScan::where('event_id', $eventId)->first();
        if ($existing) {
            return response()->json(['ok' => true, 'already_processed' => true, 'scan_id' => $existing->id]);
        }

        $normalized = Vehicle::normalizePlate($data['normalized_plate'] ?? $data['raw_ocr_text'] ?? null);
        $threshold = (float) config('smartpark.anpr.confidence_threshold', 85.0);
        $confidence = isset($data['confidence']) ? (float) $data['confidence'] : null;
        $needsReview = (bool) ($data['needs_manual_verification'] ?? false)
            || ! $normalized
            || $confidence === null
            || $confidence < $threshold;

        $scan = AnprScan::create([
            'event_id' => $eventId,
            'business_id' => $location->business_id,
            'location_id' => $location->id,
            'gate_type' => $data['gate_type'],
            'raw_ocr_text' => $data['raw_ocr_text'] ?? null,
            'normalized_plate' => $normalized ?: null,
            'confidence' => $confidence,
            'candidates_json' => $data['candidates'] ?? [],
            'recognized_at' => $data['recognized_at'] ?? now(),
            'verification_status' => $needsReview ? 'needs_review' : 'verified',
        ]);

        return response()->json(['ok' => true, 'already_processed' => false, 'scan_id' => $scan->id], 201);
    }
}
