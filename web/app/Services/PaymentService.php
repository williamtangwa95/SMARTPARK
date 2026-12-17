<?php

namespace App\Services;

use App\Models\ParkingSession;
use App\Models\Payment;
use App\Models\PaymentTransaction;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class PaymentService
{
    public function __construct(
        private readonly BillingEngine $billingEngine,
        private readonly AuditLogService $auditLogService,
    ) {}

    /**
     * Record a verified cash payment using server-side calculated fee.
     */
    public function recordCashPayment(
        ParkingSession $session,
        User $attendant,
        ?float $amountTendered = null,
        ?CarbonInterface $exitTime = null,
    ): Payment {
        return DB::transaction(function () use ($session, $attendant, $amountTendered, $exitTime) {
            /** @var ParkingSession $locked */
            $locked = ParkingSession::query()->whereKey($session->id)->lockForUpdate()->firstOrFail();

            if ($locked->payment_status === ParkingSession::PAYMENT_PAID) {
                throw ValidationException::withMessages(['payment' => 'This parking session is already paid.']);
            }

            $calc = $this->billingEngine->calculate($locked, $exitTime);
            $expectedAmount = (float) $calc['total_amount'];

            if ($amountTendered !== null && $amountTendered < $expectedAmount) {
                throw ValidationException::withMessages([
                    'amount' => "Amount collected ({$amountTendered}) is less than the required parking fee ({$expectedAmount}).",
                ]);
            }

            $payment = Payment::create([
                'business_id' => $locked->business_id,
                'location_id' => $locked->location_id,
                'parking_session_id' => $locked->id,
                'amount' => $expectedAmount,
                'method' => Payment::METHOD_CASH,
                'status' => Payment::STATUS_COMPLETED,
                'reference' => 'CASH-'.now()->format('YmdHis').'-'.strtoupper(Str::random(4)),
                'collected_by' => $attendant->id,
                'paid_at' => now(),
            ]);

            $locked->update([
                'billable_hours' => $calc['billable_hours'],
                'total_amount' => $expectedAmount,
                'payment_status' => ParkingSession::PAYMENT_PAID,
            ]);

            $this->auditLogService->log(
                action: 'payment.collected',
                actor: $attendant,
                auditable: $payment,
                newValues: [
                    'method' => Payment::METHOD_CASH,
                    'amount' => $expectedAmount,
                    'reference' => $payment->reference,
                    'session_id' => $locked->id,
                ],
                businessId: $locked->business_id,
                locationId: $locked->location_id,
            );

            return $payment;
        });
    }

    /**
     * Initiate a Snippe mobile money payment. Stays PENDING until verified by webhook.
     */
    public function initiateSnippePayment(
        ParkingSession $session,
        User $attendant,
        string $phoneNumber,
        ?string $idempotencyKey = null,
        ?CarbonInterface $exitTime = null,
    ): PaymentTransaction {
        return DB::transaction(function () use ($session, $attendant, $phoneNumber, $idempotencyKey, $exitTime) {
            /** @var ParkingSession $locked */
            $locked = ParkingSession::query()->whereKey($session->id)->lockForUpdate()->firstOrFail();

            if ($locked->payment_status === ParkingSession::PAYMENT_PAID) {
                throw ValidationException::withMessages(['payment' => 'This parking session is already paid.']);
            }

            $calc = $this->billingEngine->calculate($locked, $exitTime);
            $expectedAmount = (float) $calc['total_amount'];

            $idemKey = $idempotencyKey ?: ('SP-'.$locked->id.'-'.Str::uuid());
            $existingTx = PaymentTransaction::where('idempotency_key', $idemKey)->first();
            if ($existingTx) {
                return $existingTx;
            }

            $externalRef = 'SNP-'.now()->format('YmdHis').'-'.strtoupper(Str::random(6));

            $payment = Payment::create([
                'business_id' => $locked->business_id,
                'location_id' => $locked->location_id,
                'parking_session_id' => $locked->id,
                'amount' => $expectedAmount,
                'method' => Payment::METHOD_MOBILE_MONEY,
                'status' => Payment::STATUS_PENDING,
                'reference' => $externalRef,
                'collected_by' => $attendant->id,
            ]);

            $requestPayload = [
                'reference' => $externalRef,
                'amount' => $expectedAmount,
                'currency' => $locked->business?->currency ?? config('smartpark.default_currency', 'TZS'),
                'phone_number' => $phoneNumber,
                'callback_url' => config('smartpark.snippe.callback_url') ?: route('webhooks.snippe'),
                'metadata' => [
                    'session_id' => $locked->id,
                    'ticket_number' => $locked->ticket_number,
                    'location_id' => $locked->location_id,
                ],
            ];

            // Call Snippe API if merchant API key is configured; otherwise leave cleanly pending
            $apiKey = (string) config('smartpark.snippe.api_key', '');
            if ($apiKey !== '' && config('smartpark.snippe.enabled', true)) {
                try {
                    Http::baseUrl((string) config('smartpark.snippe.base_url'))
                        ->timeout((int) config('smartpark.snippe.timeout_seconds', 20))
                        ->withToken($apiKey)
                        ->withHeaders(['Idempotency-Key' => $idemKey])
                        ->post('/v1/payments/mobile-money', $requestPayload);
                } catch (\Throwable) {
                    // Keep pending transaction recorded for retry/status reconciliation
                }
            }

            $tx = PaymentTransaction::create([
                'business_id' => $locked->business_id,
                'payment_id' => $payment->id,
                'parking_session_id' => $locked->id,
                'provider' => 'snippe',
                'external_reference' => $externalRef,
                'idempotency_key' => $idemKey,
                'phone_number' => $phoneNumber,
                'amount' => $expectedAmount,
                'status' => 'pending',
                'request_payload' => $requestPayload,
            ]);

            $locked->update([
                'billable_hours' => $calc['billable_hours'],
                'total_amount' => $expectedAmount,
                'payment_status' => ParkingSession::PAYMENT_PENDING,
                'session_status' => ParkingSession::STATUS_PENDING_PAYMENT,
            ]);

            $this->auditLogService->log(
                action: 'payment.mobile_money_initiated',
                actor: $attendant,
                auditable: $tx,
                newValues: ['external_reference' => $externalRef, 'amount' => $expectedAmount, 'phone' => $phoneNumber],
                businessId: $locked->business_id,
                locationId: $locked->location_id,
            );

            return $tx;
        });
    }

    /**
     * Verify and process a Snippe payment webhook idempotently.
     */
    public function handleSnippeWebhook(array $payload, ?string $signature, string $rawBody): array
    {
        $secret = (string) config('smartpark.snippe.webhook_secret', '');
        if ($secret !== '') {
            $expectedSig = hash_hmac('sha256', $rawBody, $secret);
            if (! $signature || ! hash_equals($expectedSig, $signature)) {
                abort(401, 'Invalid Snippe webhook signature.');
            }
        }

        $reference = (string) ($payload['reference'] ?? $payload['external_reference'] ?? '');
        $status = strtolower((string) ($payload['status'] ?? ''));
        $paidAmount = isset($payload['amount']) ? (float) $payload['amount'] : null;

        if ($reference === '') {
            abort(422, 'Missing transaction reference.');
        }

        return DB::transaction(function () use ($reference, $status, $paidAmount, $payload) {
            /** @var PaymentTransaction|null $tx */
            $tx = PaymentTransaction::query()
                ->where('external_reference', $reference)
                ->lockForUpdate()
                ->first();

            if (! $tx) {
                abort(404, 'Payment transaction not found.');
            }

            // Idempotency guard: duplicate webhook on already-verified tx must NOT re-process
            if ($tx->status === 'verified') {
                return ['processed' => false, 'already_processed' => true, 'transaction' => $tx];
            }

            if (in_array($status, ['success', 'succeeded', 'completed', 'paid'], true)) {
                if ($paidAmount === null || abs($paidAmount - (float) $tx->amount) > 0.01) {
                    abort(422, 'Webhook amount does not match expected transaction amount.');
                }

                $tx->update([
                    'status' => 'verified',
                    'callback_payload' => $payload,
                    'verified_at' => now(),
                ]);

                $tx->payment()->update([
                    'status' => Payment::STATUS_COMPLETED,
                    'paid_at' => now(),
                ]);

                $tx->session()->update([
                    'payment_status' => ParkingSession::PAYMENT_PAID,
                ]);

                $this->auditLogService->log(
                    action: 'payment.mobile_money_verified',
                    actor: null,
                    auditable: $tx,
                    newValues: ['external_reference' => $reference, 'amount' => $paidAmount],
                    businessId: $tx->business_id,
                    locationId: $tx->session?->location_id,
                );

                return ['processed' => true, 'already_processed' => false, 'transaction' => $tx->fresh()];
            }

            // Failed / cancelled callback
            $tx->update([
                'status' => 'failed',
                'callback_payload' => $payload,
            ]);
            $tx->payment()->update(['status' => Payment::STATUS_FAILED]);
            $tx->session()->update([
                'payment_status' => ParkingSession::PAYMENT_UNPAID,
                'session_status' => ParkingSession::STATUS_ACTIVE,
            ]);

            return ['processed' => true, 'already_processed' => false, 'transaction' => $tx->fresh()];
        });
    }

    public function reversePayment(Payment $payment, User $authorizer, string $reason): Payment
    {
        $old = ['status' => $payment->status];
        $payment->update([
            'status' => Payment::STATUS_REVERSED,
            'reversal_reason' => trim($reason),
            'reversed_by' => $authorizer->id,
        ]);

        $this->auditLogService->log(
            action: 'payment.reversed',
            actor: $authorizer,
            auditable: $payment,
            oldValues: $old,
            newValues: ['status' => Payment::STATUS_REVERSED],
            reason: trim($reason),
            businessId: $payment->business_id,
            locationId: $payment->location_id,
        );

        return $payment->fresh();
    }
}
