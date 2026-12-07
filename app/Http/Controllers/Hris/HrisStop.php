<?php

namespace App\Http\Controllers\Hris;

use RuntimeException;

/** Stops a change: the transaction is rolled back and the user gets this message. */
class HrisStop extends RuntimeException
{
    public function __construct(public readonly int $status, public readonly string $errorCode, string $message)
    {
        parent::__construct($message);
    }
}
