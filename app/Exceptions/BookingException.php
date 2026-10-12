<?php

namespace App\Exceptions;

use Illuminate\Http\JsonResponse;
use RuntimeException;

/** A business-rule failure that maps to a clear HTTP status and message. */
class BookingException extends RuntimeException
{
    public function __construct(string $message, public readonly int $status)
    {
        parent::__construct($message);
    }

    public static function slotTaken(): self
    {
        return new self('This slot has just been booked by someone else.', 409);
    }

    public static function slotStarted(): self
    {
        return new self('This slot has already started.', 422);
    }

    public static function tooLateToCancel(int $hours): self
    {
        return new self("Sessions can only be cancelled more than {$hours} hours in advance.", 422);
    }

    public static function alreadyCancelled(): self
    {
        return new self('This session is already cancelled.', 409);
    }

    public function render(): JsonResponse
    {
        return response()->json(['message' => $this->getMessage()], $this->status);
    }
}
