<?php

namespace App\Http\Controllers;

use App\Services\PaymentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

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
}
