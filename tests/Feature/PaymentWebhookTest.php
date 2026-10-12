<?php

namespace Tests\Feature;

use App\Enums\SessionStatus;
use App\Models\AvailabilitySlot;
use App\Models\Client;
use App\Models\Payment;
use App\Models\TherapySession;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class PaymentWebhookTest extends TestCase
{
    use RefreshDatabase;

    private const SECRET = 'test-webhook-secret';

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.payments.webhook_secret' => self::SECRET]);
    }

    private function pendingSession(): TherapySession
    {
        $slot = AvailabilitySlot::factory()->create(['is_booked' => true]);

        return TherapySession::create([
            'slot_id' => $slot->id,
            'client_id' => Client::factory()->create()->id,
            'status' => SessionStatus::PendingPayment,
            'price_minor' => 25000,
            'currency' => 'JOD',
        ]);
    }

    /** Sends the event the way a provider does: raw JSON body plus an HMAC of exactly those bytes. */
    private function deliver(array $event, ?string $secret = self::SECRET): TestResponse
    {
        $body = json_encode($event);

        return $this->call('POST', '/api/webhooks/payments', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_ACCEPT' => 'application/json',
            'HTTP_X_SIGNATURE' => 'sha256='.hash_hmac('sha256', $body, $secret),
        ], $body);
    }

    private function succeeded(TherapySession $session, string $eventId = 'evt_1', int $amount = 25000): array
    {
        return [
            'id' => $eventId,
            'type' => 'payment.succeeded',
            'data' => [
                'session_id' => $session->id,
                'amount_minor' => $amount,
                'currency' => 'JOD',
                'provider_ref' => 'pay_'.$eventId,
            ],
        ];
    }

    public function test_rejects_a_bad_signature(): void
    {
        $session = $this->pendingSession();

        $this->deliver($this->succeeded($session), secret: 'wrong-secret')->assertStatus(401);
        $this->assertSame(SessionStatus::PendingPayment, $session->fresh()->status);
    }

    public function test_a_successful_payment_confirms_the_session(): void
    {
        $session = $this->pendingSession();

        $this->deliver($this->succeeded($session))->assertOk();

        $this->assertSame(SessionStatus::Confirmed, $session->fresh()->status);
        $this->assertDatabaseHas('payments', ['session_id' => $session->id, 'amount_minor' => 25000]);
    }

    public function test_the_same_event_delivered_twice_is_applied_once(): void
    {
        $session = $this->pendingSession();
        $event = $this->succeeded($session);

        $this->deliver($event)->assertOk();
        $this->deliver($event)->assertOk()->assertJsonPath('message', 'Event already processed.');

        $this->assertSame(1, Payment::count());
    }

    public function test_an_amount_that_does_not_match_the_price_is_rejected(): void
    {
        $session = $this->pendingSession();

        $this->deliver($this->succeeded($session, amount: 100))->assertStatus(422);

        $this->assertSame(SessionStatus::PendingPayment, $session->fresh()->status);
        $this->assertSame(0, Payment::count());
    }

    public function test_a_failed_payment_cancels_the_session_and_frees_the_slot(): void
    {
        $session = $this->pendingSession();

        $this->deliver(['id' => 'evt_f', 'type' => 'payment.failed', 'data' => ['session_id' => $session->id]])
            ->assertOk();

        $this->assertSame(SessionStatus::Cancelled, $session->fresh()->status);
        $this->assertFalse($session->slot->fresh()->is_booked);
    }
}
