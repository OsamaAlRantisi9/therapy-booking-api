<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\BookSessionRequest;
use App\Models\Client;
use App\Models\TherapySession;
use App\Services\BookingService;
use Illuminate\Http\JsonResponse;

class SessionController extends Controller
{
    public function __construct(private readonly BookingService $booking) {}

    public function store(BookSessionRequest $request): JsonResponse
    {
        $session = $this->booking->book(
            $request->integer('slot_id'),
            Client::findOrFail($request->integer('client_id')),
        );

        return response()->json($this->present($session), 201);
    }

    public function show(TherapySession $session): JsonResponse
    {
        return response()->json($this->present($session));
    }

    public function cancel(TherapySession $session): JsonResponse
    {
        return response()->json($this->present($this->booking->cancel($session)));
    }

    private function present(TherapySession $session): array
    {
        $session->loadMissing('slot');

        return [
            'id' => $session->id,
            'slot_id' => $session->slot_id,
            'client_id' => $session->client_id,
            'status' => $session->status->value,
            'price_minor' => $session->price_minor,
            'currency' => $session->currency,
            'starts_at' => $session->slot->starts_at->toIso8601String(),
            'refund_due' => $session->refund_due,
        ];
    }
}
