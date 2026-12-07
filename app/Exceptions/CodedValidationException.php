<?php

namespace App\Exceptions;

use Illuminate\Validation\ValidationException;

/**
 * A validation failure (422) with a stable code that API clients act on, e.g.
 * "two_factor_required". The body carries "error" next to "message" and "errors".
 */
class CodedValidationException extends ValidationException
{
    public string $errorCode = '';

    /**
     * @param  array<string, string|list<string>>  $messages  Messages per field.
     */
    public static function withCode(string $errorCode, array $messages, ?string $message = null): static
    {
        $exception = static::withMessages($messages);
        $exception->errorCode = $errorCode;
        $exception->message = $message ?? __('comelo.errors.'.$errorCode);

        return $exception;
    }
}
