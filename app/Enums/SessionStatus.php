<?php

namespace App\Enums;

enum SessionStatus: string
{
    case PendingPayment = 'pending_payment';
    case Confirmed = 'confirmed';
    case Cancelled = 'cancelled';

    /** Statuses that keep the slot taken (mirrors the active_slot_id generated column). */
    public function holdsSlot(): bool
    {
        return in_array($this, [self::PendingPayment, self::Confirmed], true);
    }
}
