<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('therapists', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('specialty');
            // Money is stored in minor units (fils, cents) to avoid floating-point errors.
            $table->unsignedInteger('rate_minor');
            $table->char('currency', 3);
            $table->timestamps();
        });

        Schema::create('clients', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('email')->unique();
            $table->timestamps();
        });

        Schema::create('availability_slots', function (Blueprint $table) {
            $table->id();
            $table->foreignId('therapist_id')->constrained();
            $table->dateTime('starts_at');
            $table->dateTime('ends_at');
            // Flipped from false to true by one conditional UPDATE (see BookingService).
            $table->boolean('is_booked')->default(false);
            $table->timestamps();

            // The "free slots for a therapist" query filters on these columns.
            $table->index(['therapist_id', 'is_booked', 'starts_at']);
        });

        Schema::create('therapy_sessions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('slot_id')->constrained('availability_slots');
            $table->foreignId('client_id')->constrained();
            $table->string('status', 20);
            // Price is copied at booking time, so a later rate change never alters an existing booking.
            $table->unsignedInteger('price_minor');
            $table->char('currency', 3);
            $table->boolean('refund_due')->default(false);
            $table->timestamp('cancelled_at')->nullable();
            $table->timestamps();

            // Last line of defence against double booking: a slot can have at most one ACTIVE session.
            // MySQL has no partial indexes, so a generated column holds slot_id only while the session
            // is active (NULL otherwise) and carries the unique index. Cancelled rows stay for history.
            $table->unsignedBigInteger('active_slot_id')->nullable()
                ->storedAs("CASE WHEN status IN ('pending_payment', 'confirmed') THEN slot_id END");
            $table->unique('active_slot_id');
        });

        Schema::create('payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('session_id')->constrained('therapy_sessions');
            $table->string('provider_ref')->unique();
            $table->unsignedInteger('amount_minor');
            $table->char('currency', 3);
            $table->timestamps();
        });

        // Every webhook event we have processed. The unique event_id makes processing idempotent:
        // payment providers retry deliveries, and the same event must never be applied twice.
        Schema::create('payment_events', function (Blueprint $table) {
            $table->id();
            $table->string('event_id')->unique();
            $table->string('type');
            $table->json('payload');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payment_events');
        Schema::dropIfExists('payments');
        Schema::dropIfExists('therapy_sessions');
        Schema::dropIfExists('availability_slots');
        Schema::dropIfExists('clients');
        Schema::dropIfExists('therapists');
    }
};
