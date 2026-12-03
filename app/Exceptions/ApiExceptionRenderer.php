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
 * Renders every exception raised under /api/* (or JSON requests) using the
 * standard error envelope: { success: false, message, errors?, code? }.
 * Stack traces/internal messages are only included when APP_DEBUG is true.
 */
class ApiExceptionRenderer
{
    public static function shouldRender(Request $request): bool
    {
        return $request->is('api/*') || $request->expectsJson();
    }

    public static function render(Throwable $e, Request $request): ?JsonResponse
    {
        if (! self::shouldRender($request) || $e instanceof HttpResponseException) {
            return null;
        }

        if ($e instanceof BusinessRuleException) {
            return $e->render($request);
        }

        if ($e instanceof ValidationException) {
            return self::json($e->getMessage() ?: 'The given data was invalid.', $e->status, ['errors' => $e->errors()]);
        }

        if ($e instanceof AuthenticationException) {
            return self::json('Unauthenticated.', 401);
        }

        if ($e instanceof HttpExceptionInterface) {
            $status = $e->getStatusCode();
            $message = match ($status) {
                403 => $e->getMessage() !== '' ? $e->getMessage() : 'This action is unauthorized.',
                404 => 'Resource not found.',
                405 => 'Method not allowed.',
                419 => 'CSRF token mismatch. Please refresh and try again.',
                429 => 'Too many requests. Please slow down and try again shortly.',
                503 => 'Service temporarily unavailable.',
                default => $e->getMessage() !== '' ? $e->getMessage() : 'Request could not be processed.',
            };

            return self::json($message, $status, [], $e->getHeaders());
        }

        $extra = [];
        if (config('app.debug')) {
            $extra['debug'] = [
                'exception' => $e::class,
                'message' => $e->getMessage(),
                'file' => $e->getFile(),
                'line' => $e->getLine(),
            ];
        }

        return self::json('Server error. Please try again later.', 500, $extra);
    }

    /**
     * @param  array<string, mixed>  $extra
     * @param  array<string, string>  $headers
     */
    private static function json(string $message, int $status, array $extra = [], array $headers = []): JsonResponse
    {
        return response()->json(array_merge(['success' => false, 'message' => $message], $extra), $status, $headers);
    }
}
