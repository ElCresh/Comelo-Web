<?php

namespace App\Exceptions;

use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * An HTTP error with a stable code that API clients act on, e.g. "registration_closed".
 *
 * The message defaults to the line comelo.errors.<code> in the current locale.
 */
class CodedHttpException extends HttpException
{
    /**
     * @param  array<string, string>  $headers
     */
    public function __construct(
        int $statusCode,
        public readonly string $errorCode,
        ?string $message = null,
        array $headers = [],
    ) {
        parent::__construct($statusCode, $message ?? __('comelo.errors.'.$errorCode), null, $headers);
    }
}
