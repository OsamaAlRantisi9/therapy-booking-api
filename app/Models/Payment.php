<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Payment extends Model
{
    protected $fillable = ['session_id', 'provider_ref', 'amount_minor', 'currency'];
}
