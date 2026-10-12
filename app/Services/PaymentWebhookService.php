<?php

namespace App\Services;

use App\Enums\SessionStatus;
use App\Models\Payment;
use App\Models\PaymentEvent;
use App\Models\TherapySession;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * Applies payment-provider webhooks. Providers retry deliveries and may send an event
 * more than once, so every event is applied at most once (idempotency by event id).
 */
class PaymentWebhookService
{
    public function __construct(private readonly BookingService $booking) {}

    /** HMAC-SHA256 of the raw body with the shared secret, compared in constant time. */
    public function signatureIsValid(string $rawBody, ?string $header, string $secret): bool
    {
        if ($header === null || $secret === '') {
            return false;
        }
        $expected = 'sha256='.hash_hmac('sha256', $rawBody, $secret);

        return hash_equals($expected, $header);
    }

    /**
     * @return array{status: int, message: string}
     */
    public function handle(array $event): array
    {
        return DB::transaction(function () use ($event) {
            try {
                // Recording the event first means a duplicate delivery fails right here,
                // before anything else is touched.
                PaymentEvent::create([
                    'event_id' => $event['id'],
                    'type' => $event['type'],
                    'payload' => $event,
                ]);
            } catch (UniqueConstraintViolationException) {
                return ['status' => 200, 'message' => 'Event already processed.'];
            }

            $data = $event['data'];
            $session = TherapySession::lockForUpdate()->find($data['session_id']);

            if ($session === null) {
                return ['status' => 404, 'message' => 'Unknown session.'];
            }

            return match ($event['type']) {
                'payment.succeeded' => $this->succeeded($session, $data),
                'payment.failed' => $this->failed($session),
                default => ['status' => 200, 'message' => 'Event type ignored.'],
            };
        });
    }

    private function succeeded(TherapySession $session, array $data): array
    {
        if ($session->status !== SessionStatus::PendingPayment) {
            return ['status' => 409, 'message' => 'Session is not awaiting payment.'];
        }
        // Never trust the amount blindly: it must match the price fixed at booking time.
        // Throwing rolls back the transaction, so the event is not recorded and a corrected
        // retry from the provider can still be processed.
        if ((int) $data['amount_minor'] !== $session->price_minor || $data['currency'] !== $session->currency) {
            throw new \DomainException('Amount or currency does not match the session price.');
        }

        Payment::create([
            'session_id' => $session->id,
            'provider_ref' => $data['provider_ref'],
            'amount_minor' => $data['amount_minor'],
            'currency' => $data['currency'],
        ]);
        $session->update(['status' => SessionStatus::Confirmed]);

        return ['status' => 200, 'message' => 'Session confirmed.'];
    }

    private function failed(TherapySession $session): array
    {
        if ($session->status === SessionStatus::PendingPayment) {
            $this->booking->release($session);
        }

        return ['status' => 200, 'message' => 'Payment failure recorded.'];
    }
}
