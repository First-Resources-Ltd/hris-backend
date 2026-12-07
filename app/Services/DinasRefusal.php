<?php

// Keep in sync with api-employee-self-service/app/Services/DinasRefusal.php

namespace App\Services;

use RuntimeException;

// A dinas request refused by a rule or a state check. Thrown inside a transaction so it rolls back; the message goes to the user,
// $data (optional) is merged into the error response next to the message, e.g. the bookings that block a cancellation.
// $refusal_code (optional) is the stable name FE can match on; the message may be in either language and its wording may change.
// It is not called $code because Exception already has an integer $code.
class DinasRefusal extends RuntimeException
{
    public function __construct(string $message = '', public array $data = [], public ?string $refusal_code = null)
    {
        parent::__construct($message);
    }

    /**
     * A refusal with a code and a translated message. $code 'refund_amount_required' reads domain.dinas_refund_amount_required.
     *
     * @param array<string, mixed> $replace values for the :placeholders in the message
     * @param array<string, mixed> $data extra response fields
     */
    public static function key(string $code, array $replace = [], array $data = []): self
    {
        return new self(__('domain.dinas_'.$code, $replace), $data, $code);
    }

    /**
     * The error response body: message, then code when the refusal has one, then $data.
     *
     * @return array<string, mixed>
     */
    public function payload(): array
    {
        return ['message' => $this->getMessage()] + ($this->refusal_code === null ? [] : ['code' => $this->refusal_code]) + $this->data;
    }
}
