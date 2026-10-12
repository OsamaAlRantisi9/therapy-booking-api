<?php

namespace App\Console\Commands;

use App\Enums\SessionStatus;
use App\Models\TherapySession;
use App\Services\BookingService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * A booked-but-unpaid session holds its slot. If the client never pays, the slot must
 * go back on sale, otherwise abandoned checkouts would quietly empty a therapist's calendar.
 */
class ExpireUnpaidSessions extends Command
{
    public const HOLD_MINUTES = 15;

    protected $signature = 'sessions:expire-unpaid';

    protected $description = 'Cancel sessions still awaiting payment after the hold period and free their slots';

    public function handle(BookingService $booking): int
    {
        $expired = 0;

        TherapySession::where('status', SessionStatus::PendingPayment)
            ->where('created_at', '<=', now()->subMinutes(self::HOLD_MINUTES))
            ->pluck('id')
            ->each(function (int $id) use ($booking, &$expired) {
                DB::transaction(function () use ($id, $booking, &$expired) {
                    // Re-check under a lock: the payment webhook may have confirmed it meanwhile.
                    $session = TherapySession::lockForUpdate()->find($id);
                    if ($session?->status === SessionStatus::PendingPayment) {
                        $booking->release($session);
                        $expired++;
                    }
                });
            });

        $this->info("Expired {$expired} unpaid session(s).");

        return self::SUCCESS;
    }
}
