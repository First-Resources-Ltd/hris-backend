<?php

namespace App\Exceptions;

use RuntimeException;

//# A document number cannot be made (no policy, missing company initial, number longer than the column).
//# The message is meant for the user, so the save shows it instead of a generic failure
class PenomoranException extends RuntimeException
{
}
