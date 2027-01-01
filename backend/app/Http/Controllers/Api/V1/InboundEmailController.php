<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Services\InboundEmailService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Receives emails from the mail provider. The provider posts each email as JSON and signs the
 * raw body with the shared secret in the X-HelpNest-Signature header (hex HMAC-SHA256).
 */
class InboundEmailController extends Controller
{
    public const SIGNATURE_HEADER = 'X-HelpNest-Signature';

    public function __construct(private readonly InboundEmailService $inbound) {}

    public function __invoke(Request $request): JsonResponse
    {
        $secret = (string) config('helpnest.inbound_email.secret');

        if ($secret === '') {
            return response()->json(['message' => 'Inbound email is not set up.'], 503);
        }

        $expected = hash_hmac('sha256', $request->getContent(), $secret);

        if (! hash_equals($expected, (string) $request->header(self::SIGNATURE_HEADER))) {
            return response()->json(['message' => 'The signature does not match.'], 401);
        }

        $email = $request->validate([
            'to' => ['required', 'array', 'min:1', 'max:50'],
            'to.*' => ['required', 'string', 'max:320'],
            'from' => ['required', 'array'],
            'from.email' => ['required', 'email'],
            'from.name' => ['nullable', 'string', 'max:120'],
            'subject' => ['nullable', 'string', 'max:998'],
            'text' => ['required', 'string'],
            'message_id' => ['nullable', 'string', 'max:998'],
            'in_reply_to' => ['nullable', 'string', 'max:998'],
            'references' => ['nullable', 'array', 'max:100'],
            'references.*' => ['string', 'max:998'],
        ]);

        $result = $this->inbound->receive($email);
        $ticket = $result['ticket'];

        // 202 for anything the provider should not retry, ignored emails included.
        return response()->json(array_filter([
            'status' => $result['status'],
            'reason' => $result['reason'] ?? null,
            'ticket' => $ticket ? ['number' => $ticket->number, 'reference' => $ticket->reference] : null,
        ]), 202);
    }
}
