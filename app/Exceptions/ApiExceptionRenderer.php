<?php

namespace App\Exceptions;

use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

/**
 * Renders exceptions of api/* requests as the contract's Error body
 * ({"error": "<code>", "message": "<text>"}). Validation failures keep Laravel's
 * format, with "error" added when the failure has a stable code.
 */
class ApiExceptionRenderer
{
    /**
     * Error codes by HTTP status.
     */
    private const CODES = [
        401 => 'unauthenticated',
        403 => 'forbidden',
        404 => 'not_found',
        405 => 'method_not_allowed',
        429 => 'too_many_requests',
    ];

    public function __invoke(Throwable $e, Request $request): ?JsonResponse
    {
        if (! $request->is('api/*')) {
            return null;
        }

        if ($e instanceof CodedValidationException) {
            return new JsonResponse([
                'error' => $e->errorCode,
                'message' => $e->getMessage(),
                'errors' => $e->errors(),
            ], $e->status);
        }

        // Laravel renders these itself: validation in its format, prepared responses as they are.
        if ($e instanceof ValidationException || $e instanceof HttpResponseException) {
            return null;
        }

        if ($e instanceof AuthenticationException) {
            return $this->error(401, 'unauthenticated');
        }

        if ($e instanceof CodedHttpException) {
            return $this->error($e->getStatusCode(), $e->errorCode, $e->getMessage(), $e->getHeaders());
        }

        if ($e instanceof HttpExceptionInterface) {
            $status = $e->getStatusCode();
            $code = self::CODES[$status] ?? ($status >= 500 ? 'server_error' : 'bad_request');

            return $this->error($status, $code, headers: $e->getHeaders());
        }

        return $this->error(500, 'server_error');
    }

    /**
     * @param  array<string, string>  $headers
     */
    private function error(int $status, string $code, ?string $message = null, array $headers = []): JsonResponse
    {
        $key = 'comelo.errors.'.$code;

        return new JsonResponse([
            'error' => $code,
            'message' => $message ?? (trans()->has($key) ? __($key) : (JsonResponse::$statusTexts[$status] ?? 'Error')),
        ], $status, $headers);
    }
}
