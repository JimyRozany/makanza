<?php

namespace App\Exceptions;

use Exception;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class ApiException extends Exception
{
    protected string $errorCode;

    protected array $errors = [];

    protected int $statusCode;

    public function __construct(string $errorCode, string $message, int $statusCode = 422, array $errors = [])
    {
        parent::__construct($message, $statusCode);
        $this->errorCode = $errorCode;
        $this->statusCode = $statusCode;
        $this->errors = $errors;
    }

    public function getErrorCode(): string
    {
        return $this->errorCode;
    }

    public function getErrors(): array
    {
        return $this->errors;
    }

    public function getStatusCode(): int
    {
        return $this->statusCode;
    }

    public function render(Request $request): JsonResponse
    {
        $requestId = $request->attributes->get('request_id')
            ?: $request->header('X-Request-Id')
            ?: (string) Str::uuid();

        $payload = [
            'message' => $this->getMessage(),
            'code' => $this->errorCode,
        ];

        if (! empty($this->errors)) {
            $payload['errors'] = $this->errors;
        }

        $payload['request_id'] = $requestId;

        return response()->json($payload, $this->statusCode, [
            'X-Request-Id' => $requestId,
        ]);
    }
}
