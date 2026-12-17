<?php

namespace App\Exceptions;

use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

/**
 * Renders every API error with the same JSON shape:
 *
 *     { "message": "...", "code": "not_found", "errors": { ... } }
 *
 * `errors` is only present for validation failures. `code` is a stable, machine readable
 * identifier clients can branch on, while `message` is meant for humans.
 */
class ApiExceptionRenderer
{
    /**
     * @var array<int, string>
     */
    private const CODES = [
        400 => 'bad_request',
        401 => 'unauthenticated',
        402 => 'payment_required',
        403 => 'forbidden',
        404 => 'not_found',
        405 => 'method_not_allowed',
        409 => 'conflict',
        410 => 'gone',
        419 => 'session_expired',
        422 => 'validation_failed',
        429 => 'too_many_requests',
        500 => 'server_error',
        503 => 'service_unavailable',
    ];

    public function __invoke(Throwable $e, Request $request): ?JsonResponse
    {
        if (! $this->shouldHandle($request)) {
            return null;
        }

        return match (true) {
            $e instanceof ValidationException => $this->respond(
                422,
                $e->getMessage(),
                ['errors' => $e->errors()],
            ),
            $e instanceof AuthenticationException => $this->respond(401, 'Unauthenticated.'),
            $e instanceof HttpExceptionInterface => $this->fromHttpException($e),
            default => $this->fromUnexpected($e),
        };
    }

    public static function codeFor(int $status): string
    {
        return self::CODES[$status] ?? ($status >= 500 ? 'server_error' : 'http_error');
    }

    private function shouldHandle(Request $request): bool
    {
        return $request->is('api/*') || $request->expectsJson();
    }

    private function fromHttpException(HttpExceptionInterface $e): JsonResponse
    {
        $status = $e->getStatusCode();

        $message = match (true) {
            $e->getPrevious() instanceof ModelNotFoundException => 'Resource not found.',
            $status === 404 && $this->isGenericNotFound($e->getMessage()) => 'Resource not found.',
            $status === 429 => 'Too many requests. Please slow down and try again shortly.',
            $e->getMessage() !== '' => $e->getMessage(),
            default => 'Something went wrong.',
        };

        $extra = [];
        if ($status === 429 && isset($e->getHeaders()['Retry-After'])) {
            $extra['retry_after'] = (int) $e->getHeaders()['Retry-After'];
        }

        return $this->respond($status, $message, $extra, $e->getHeaders());
    }

    private function isGenericNotFound(string $message): bool
    {
        return $message === ''
            || $message === 'Not Found'
            || str_starts_with($message, 'The route ');
    }

    private function fromUnexpected(Throwable $e): ?JsonResponse
    {
        // Keep Laravel's detailed debug output while developing.
        if (config('app.debug')) {
            return null;
        }

        return $this->respond(500, 'Something went wrong on our side. Please try again.');
    }

    /**
     * @param  array<string, mixed>  $extra
     * @param  array<string, string>  $headers
     */
    private function respond(int $status, string $message, array $extra = [], array $headers = []): JsonResponse
    {
        return new JsonResponse([
            'message' => $message,
            'code' => self::codeFor($status),
            ...$extra,
        ], $status, $headers);
    }
}
