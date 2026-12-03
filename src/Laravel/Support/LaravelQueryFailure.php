<?php

declare(strict_types=1);

namespace Nexia\Laravel\Support;

use Exception;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Validation\ValidationException;

/** @internal Translate Laravel query failures before applying upstream transport error rules. */
final class LaravelQueryFailure
{
    /** @return array{string, int}|null */
    public static function fromException(Exception $error): ?array
    {
        if ($error instanceof AuthorizationException) {
            $status = $error->status();
            $status = is_int($status) && $status >= 400 && $status <= 599 ? $status : 403;
            $code = match ($status) {
                400, 422 => 'INVALID_QUERY', 401 => 'UNAUTHENTICATED', 403 => 'FORBIDDEN',
                404 => 'NOT_FOUND', 408, 504 => 'TIMEOUT', 413 => 'TOO_LARGE', 429 => 'RATE_LIMITED',
                default => 'QUERY_FAILED',
            };

            return [$code, $status];
        }

        return match (true) {
            $error instanceof AuthenticationException => ['UNAUTHENTICATED', 401],
            $error instanceof ModelNotFoundException => ['NOT_FOUND', 404],
            $error instanceof ValidationException => ['INVALID_QUERY', 422],
            default => null,
        };
    }
}
