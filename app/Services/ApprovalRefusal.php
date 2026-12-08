<?php

namespace App\Services;

use RuntimeException;

// A leave / permission / medical decision refused by a rule or a state check. The message is already translated and safe to show to
// the person deciding. $status is the HTTP status the API answers with, $refusal_code the optional stable name the client can match on.
class ApprovalRefusal extends RuntimeException
{
    public function __construct(string $message, public int $status = 400, public ?string $refusal_code = null)
    {
        parent::__construct($message);
    }

    /**
     * The error response body: message, then code when the refusal has one.
     *
     * @return array<string, string>
     */
    public function payload(): array
    {
        return ['message' => $this->getMessage()] + ($this->refusal_code === null ? [] : ['code' => $this->refusal_code]);
    }
}
