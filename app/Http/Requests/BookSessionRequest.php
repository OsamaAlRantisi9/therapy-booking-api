<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class BookSessionRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'slot_id' => ['required', 'integer', 'exists:availability_slots,id'],
            'client_id' => ['required', 'integer', 'exists:clients,id'],
        ];
    }
}
