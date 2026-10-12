<?php

namespace App\Models;

use App\Enums\SessionStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class TherapySession extends Model
{
    protected $fillable = ['slot_id', 'client_id', 'status', 'price_minor', 'currency', 'refund_due', 'cancelled_at'];

    // active_slot_id is a database-generated column and is deliberately not fillable.

    protected function casts(): array
    {
        return [
            'status' => SessionStatus::class,
            'refund_due' => 'boolean',
            'cancelled_at' => 'datetime',
        ];
    }

    public function slot(): BelongsTo
    {
        return $this->belongsTo(AvailabilitySlot::class, 'slot_id');
    }

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class, 'session_id');
    }
}
