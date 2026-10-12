<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Therapist extends Model
{
    use HasFactory;

    protected $fillable = ['name', 'specialty', 'rate_minor', 'currency'];

    public function slots(): HasMany
    {
        return $this->hasMany(AvailabilitySlot::class);
    }
}
