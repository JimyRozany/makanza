<?php

namespace App\Support;

use App\Exceptions\ApiException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\HttpKernel\Exception\TooManyRequestsHttpException;
use Throwable;

class ApiExceptionHandler
{
    /**
     * Render an exception into an API JSON response.
     */
    public static function render(Throwable $e, Request $request): JsonResponse
    {
        if ($e instanceof ApiException) {
            return $e->render($request);
        }

        $requestId = $request->attributes->get('request_id')
            ?: $request->header('X-Request-Id')
            ?: (string) Str::uuid();

        $status = 500;
        $code = 'server_error';
        $message = 'Server error.';
        $errors = null;

        if ($e instanceof ValidationException) {
            $status = 422;
            $code = 'validation_failed';
            $message = $e->getMessage() ?: 'The given data was invalid.';
            $errors = $e->errors();
        } elseif ($e instanceof AuthenticationException) {
            $status = 401;
            $code = 'unauthenticated';
            $message = $e->getMessage() ?: 'Unauthenticated.';
        } elseif ($e instanceof AccessDeniedHttpException) {
            $status = 403;
            $code = 'forbidden';
            $message = $e->getMessage() ?: 'Forbidden.';
        } elseif ($e instanceof ModelNotFoundException || $e instanceof NotFoundHttpException) {
            $status = 404;
            $code = 'not_found';
            $message = 'Resource not found.';
        } elseif ($e instanceof TooManyRequestsHttpException) {
            $status = 429;
            $code = 'too_many_requests';
            $message = 'Too many requests.';
        } elseif ($e instanceof ConflictHttpException) {
            $status = 409;
            $code = 'conflict';
            $message = $e->getMessage() ?: 'Conflict.';
        } elseif ($e instanceof HttpExceptionInterface) {
            $status = $e->getStatusCode();
            $message = $e->getMessage() ?: 'An HTTP error occurred.';
            $code = match ($status) {
                401 => 'unauthenticated',
                403 => 'forbidden',
                404 => 'not_found',
                409 => 'conflict',
                422 => 'validation_failed',
                429 => 'too_many_requests',
                default => 'http_error',
            };
        } else {
            // General 500 error
            if (config('app.debug')) {
                $message = $e->getMessage() ?: 'Server error.';
            } else {
                $message = 'Server error.';
            }
        }

        $payload = [
            'message' => $message,
            'code' => $code,
        ];

        if ($errors !== null) {
            $payload['errors'] = $errors;
        }

        $payload['request_id'] = $requestId;

        return response()->json($payload, $status, [
            'X-Request-Id' => $requestId,
        ]);
    }
}
