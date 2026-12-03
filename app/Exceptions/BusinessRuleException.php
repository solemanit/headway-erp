<?php

namespace App\Exceptions;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use RuntimeException;

/**
 * Thrown by services when a domain/business rule is violated
 * (e.g. "Payment exceeds outstanding balance", "Accounting period is closed").
 *
 * Renders the standard API error envelope. Default status 422; use 409 for
 * state conflicts (e.g. acting on an already-cancelled invoice).
 */
class BusinessRuleException extends RuntimeException
{
    /**
     * @param  array<string, list<string>|string>  $errors  Optional field => message(s) map.
     */
    public function __construct(
        string $message,
        protected int $status = 422,
        protected array $errors = [],
        protected ?string $errorCode = null,
    ) {
        parent::__construct($message);
    }

    public function status(): int
    {
        return $this->status;
    }

    /** @return array<string, list<string>> */
    public function errors(): array
    {
        return array_map(fn ($messages) => (array) $messages, $this->errors);
    }

    public function errorCode(): ?string
    {
        return $this->errorCode;
    }

    public function render(Request $request): JsonResponse
    {
        $payload = [
            'success' => false,
            'message' => $this->getMessage(),
        ];

        if ($this->errorCode !== null) {
            $payload['code'] = $this->errorCode;
        }

        if ($this->errors !== []) {
            $payload['errors'] = $this->errors();
        }

        return response()->json($payload, $this->status);
    }
}
