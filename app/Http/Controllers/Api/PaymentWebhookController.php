<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\PaymentWebhookService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PaymentWebhookController extends Controller
{
    public function __invoke(Request $request, PaymentWebhookService $webhooks): JsonResponse
    {
        // Verify the signature against the RAW body: re-encoding the parsed JSON could
        // change the bytes and break the HMAC.
        if (! $webhooks->signatureIsValid(
            $request->getContent(),
            $request->header('X-Signature'),
            (string) config('services.payments.webhook_secret'),
        )) {
            return response()->json(['message' => 'Invalid signature.'], 401);
        }

        $event = $request->validate([
            'id' => ['required', 'string', 'max:100'],
            'type' => ['required', 'string', 'max:50'],
            'data.session_id' => ['required', 'integer'],
            'data.amount_minor' => ['required_if:type,payment.succeeded', 'integer', 'min:0'],
            'data.currency' => ['required_if:type,payment.succeeded', 'string', 'size:3'],
            'data.provider_ref' => ['required_if:type,payment.succeeded', 'string', 'max:100'],
        ]);

        try {
            $result = $webhooks->handle($event);
        } catch (\DomainException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json(['message' => $result['message']], $result['status']);
    }
}
