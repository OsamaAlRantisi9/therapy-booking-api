<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Therapist;
use Illuminate\Http\JsonResponse;

class TherapistController extends Controller
{
    public function index(): JsonResponse
    {
        return response()->json(
            Therapist::orderBy('name')->get(['id', 'name', 'specialty', 'rate_minor', 'currency'])
        );
    }

    /** Free future slots for one therapist, soonest first. */
    public function slots(Therapist $therapist): JsonResponse
    {
        return response()->json(
            $therapist->slots()->bookable()->orderBy('starts_at')->limit(100)
                ->get(['id', 'therapist_id', 'starts_at', 'ends_at'])
        );
    }
}
