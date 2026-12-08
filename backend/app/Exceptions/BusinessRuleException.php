<?php

namespace App\Exceptions;

use Illuminate\Http\JsonResponse;
use RuntimeException;

class BusinessRuleException extends RuntimeException
{
    /**
     * @param  array<string, mixed>  $extra
     */
    public function __construct(
        string $message,
        public readonly string $errorCode,
        public readonly int $statusCode = 422,
        public readonly ?string $field = null,
        public readonly array $extra = [],
    ) {
        parent::__construct($message);
    }

    public function toResponse(): JsonResponse
    {
        $payload = array_merge([
            'message' => $this->getMessage(),
            'code' => $this->errorCode,
        ], $this->extra);

        if ($this->field !== null) {
            $payload['field'] = $this->field;
        }

        return response()->json($payload, $this->statusCode);
    }
}
