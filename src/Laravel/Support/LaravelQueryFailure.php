<?php

declare(strict_types=1);

namespace Nexia\Laravel\Support;

use Exception;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

/** @internal Sanitize identity and reference read failures without exposing upstream details. */
final class LaravelQueryFailure
{
    public const RUNTIME_STATUS = [
        'RUNTIME_RESOURCE_READ_NOT_GRANTED' => 503,
        'RUNTIME_REFERENCE_DEADLINE_EXCEEDED' => 504,
        'RUNTIME_REFERENCE_CYCLE' => 508,
        'RUNTIME_REFERENCE_DEPTH_EXCEEDED' => 508,
    ];

    public static function statusCode(int $status): string
    {
        return match ($status) {
            400, 422 => 'INVALID_QUERY', 401 => 'UPSTREAM_AUTHENTICATION_FAILED', 403 => 'FORBIDDEN',
            404 => 'NOT_FOUND', 408, 504 => 'TIMEOUT', 413 => 'TOO_LARGE', 429 => 'RATE_LIMITED',
            default => 'QUERY_FAILED',
        };
    }

    /** @return array{string, ?int} */
    public static function forQuery(Exception $error): array
    {
        $local = self::fromException($error);
        if ($local !== null) {
            return $local;
        }

        $properties = get_object_vars($error);
        $status = $error instanceof HttpExceptionInterface ? $error->getStatusCode() : ($properties['upstreamStatus'] ?? null);
        if (is_int($status) && $status >= 400 && $status <= 599) {
            return [self::statusCode($status), $status === 401 ? 502 : $status];
        }
        $code = $properties['failureCode'] ?? null;
        if (is_string($code) && isset(self::RUNTIME_STATUS[$code])) {
            return [$code, self::RUNTIME_STATUS[$code]];
        }

        return [$error instanceof InvalidArgumentException ? 'INVALID_ARGUMENT' : 'QUERY_FAILED', null];
    }

    /** @return array{string, int}|null Local failures only, also used by 0.x clients. */
    public static function fromException(Exception $error): ?array
    {
        if ($error instanceof AuthorizationException) {
            $status = $error->status();
            $status = is_int($status) && $status >= 400 && $status <= 599 ? $status : 403;
            return [$status === 401 ? 'UNAUTHENTICATED' : self::statusCode($status), $status];
        }

        return match (true) {
            $error instanceof AuthenticationException => ['UNAUTHENTICATED', 401],
            $error instanceof ModelNotFoundException => ['NOT_FOUND', 404],
            $error instanceof ValidationException => ['INVALID_QUERY', 422],
            default => null,
        };
    }
}
