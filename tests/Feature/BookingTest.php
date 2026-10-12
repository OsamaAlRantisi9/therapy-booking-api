<?php

namespace Tests\Feature;

use App\Enums\SessionStatus;
use App\Models\AvailabilitySlot;
use App\Models\Client;
use App\Models\Therapist;
use App\Models\TherapySession;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BookingTest extends TestCase
{
    use RefreshDatabase;

    public function test_lists_only_free_future_slots(): void
    {
        $therapist = Therapist::factory()->create();
        $free = AvailabilitySlot::factory()->for($therapist)->create();
        AvailabilitySlot::factory()->for($therapist)->create(['is_booked' => true]);
        AvailabilitySlot::factory()->for($therapist)->startingIn('-2 hours')->create();

        $this->getJson("/api/therapists/{$therapist->id}/slots")
            ->assertOk()
            ->assertJsonCount(1)
            ->assertJsonPath('0.id', $free->id);
    }

    public function test_booking_a_free_slot_holds_it_and_copies_the_price(): void
    {
        $slot = AvailabilitySlot::factory()->create();
        $client = Client::factory()->create();

        $this->postJson('/api/sessions', ['slot_id' => $slot->id, 'client_id' => $client->id])
            ->assertCreated()
            ->assertJsonPath('status', 'pending_payment')
            ->assertJsonPath('price_minor', $slot->therapist->rate_minor)
            ->assertJsonPath('currency', 'JOD');

        $this->assertTrue($slot->fresh()->is_booked);
    }

    public function test_a_slot_cannot_be_booked_twice(): void
    {
        $slot = AvailabilitySlot::factory()->create();
        [$first, $second] = Client::factory()->count(2)->create();

        $this->postJson('/api/sessions', ['slot_id' => $slot->id, 'client_id' => $first->id])->assertCreated();
        $this->postJson('/api/sessions', ['slot_id' => $slot->id, 'client_id' => $second->id])
            ->assertStatus(409);

        $this->assertSame(1, TherapySession::count());
    }

    public function test_a_slot_that_already_started_cannot_be_booked(): void
    {
        $slot = AvailabilitySlot::factory()->startingIn('-10 minutes')->create();

        $this->postJson('/api/sessions', ['slot_id' => $slot->id, 'client_id' => Client::factory()->create()->id])
            ->assertStatus(422);
    }

    public function test_the_database_rejects_a_second_active_session_for_the_same_slot(): void
    {
        // Even if application code had a bug, the unique index on the generated
        // active_slot_id column refuses a second active session for one slot.
        $slot = AvailabilitySlot::factory()->create(['is_booked' => true]);
        $row = ['slot_id' => $slot->id, 'status' => SessionStatus::PendingPayment, 'price_minor' => 1, 'currency' => 'JOD'];
        TherapySession::create($row + ['client_id' => Client::factory()->create()->id]);

        $this->expectException(QueryException::class);
        TherapySession::create($row + ['client_id' => Client::factory()->create()->id]);
    }

    public function test_cancelling_early_frees_the_slot_so_it_can_be_booked_again(): void
    {
        $slot = AvailabilitySlot::factory()->create();
        [$first, $second] = Client::factory()->count(2)->create();
        $id = $this->postJson('/api/sessions', ['slot_id' => $slot->id, 'client_id' => $first->id])->json('id');

        $this->postJson("/api/sessions/{$id}/cancel")
            ->assertOk()
            ->assertJsonPath('status', 'cancelled')
            ->assertJsonPath('refund_due', false);

        $this->postJson('/api/sessions', ['slot_id' => $slot->id, 'client_id' => $second->id])->assertCreated();
    }

    public function test_cancelling_within_24_hours_is_refused(): void
    {
        $slot = AvailabilitySlot::factory()->startingIn('+3 hours')->create();
        $id = $this->postJson('/api/sessions', ['slot_id' => $slot->id, 'client_id' => Client::factory()->create()->id])
            ->json('id');

        $this->postJson("/api/sessions/{$id}/cancel")->assertStatus(422);
        $this->assertTrue($slot->fresh()->is_booked);
    }

    public function test_cancelling_a_paid_session_flags_a_refund(): void
    {
        $slot = AvailabilitySlot::factory()->create(['is_booked' => true]);
        $session = TherapySession::create([
            'slot_id' => $slot->id,
            'client_id' => Client::factory()->create()->id,
            'status' => SessionStatus::Confirmed,
            'price_minor' => 25000,
            'currency' => 'JOD',
        ]);

        $this->postJson("/api/sessions/{$session->id}/cancel")
            ->assertOk()
            ->assertJsonPath('refund_due', true);
    }

    public function test_unpaid_bookings_expire_and_release_their_slots(): void
    {
        $slot = AvailabilitySlot::factory()->create();
        $this->postJson('/api/sessions', ['slot_id' => $slot->id, 'client_id' => Client::factory()->create()->id]);

        $this->travel(16)->minutes();
        $this->artisan('sessions:expire-unpaid')->assertSuccessful();

        $this->assertFalse($slot->fresh()->is_booked);
        $this->assertSame(SessionStatus::Cancelled, TherapySession::first()->status);
    }

    public function test_invalid_input_returns_422(): void
    {
        $this->postJson('/api/sessions', ['slot_id' => 999, 'client_id' => 'abc'])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['slot_id', 'client_id']);
    }
}
