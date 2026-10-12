<?php

namespace App\Services;

use App\Enums\SessionStatus;
use App\Exceptions\BookingException;
use App\Models\AvailabilitySlot;
use App\Models\Client;
use App\Models\TherapySession;
use Illuminate\Support\Facades\DB;

class BookingService
{
    public const CANCELLATION_WINDOW_HOURS = 24;

    public function book(int $slotId, Client $client): TherapySession
    {
        return DB::transaction(function () use ($slotId, $client) {
            // Check and claim in ONE statement:
            //   UPDATE availability_slots SET is_booked = 1 WHERE id = ? AND is_booked = 0 AND starts_at > now
            // Two requests can both READ the slot as free, but only one UPDATE can match
            // "is_booked = 0"; the other updates 0 rows. A SELECT-then-INSERT would let both through.
            $claimed = AvailabilitySlot::whereKey($slotId)
                ->where('is_booked', false)
                ->where('starts_at', '>', now())
                ->update(['is_booked' => true]);

            $slot = AvailabilitySlot::with('therapist')->findOrFail($slotId);

            if ($claimed === 0) {
                throw $slot->is_booked ? BookingException::slotTaken() : BookingException::slotStarted();
            }

            return TherapySession::create([
                'slot_id' => $slot->id,
                'client_id' => $client->id,
                'status' => SessionStatus::PendingPayment,
                'price_minor' => $slot->therapist->rate_minor,
                'currency' => $slot->therapist->currency,
            ]);
        });
    }

    public function cancel(TherapySession $session): TherapySession
    {
        return DB::transaction(function () use ($session) {
            // Lock the row so a payment webhook and a cancellation cannot interleave.
            $session = TherapySession::with('slot')->lockForUpdate()->findOrFail($session->id);

            if ($session->status === SessionStatus::Cancelled) {
                throw BookingException::alreadyCancelled();
            }
            if ($session->slot->starts_at->lessThanOrEqualTo(now()->addHours(self::CANCELLATION_WINDOW_HOURS))) {
                throw BookingException::tooLateToCancel(self::CANCELLATION_WINDOW_HOURS);
            }

            $this->release($session, refundDue: $session->status === SessionStatus::Confirmed);

            return $session->refresh();
        });
    }

    /** Cancels the session and frees its slot. Must run inside a transaction. */
    public function release(TherapySession $session, bool $refundDue = false): void
    {
        $session->update([
            'status' => SessionStatus::Cancelled,
            'cancelled_at' => now(),
            'refund_due' => $refundDue,
        ]);
        $session->slot()->update(['is_booked' => false]);
    }
}
