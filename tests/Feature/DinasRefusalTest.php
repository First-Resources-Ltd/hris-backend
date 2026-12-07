<?php

namespace Tests\Feature;

use App\Services\DinasRefusal;
use Tests\TestCase;

class DinasRefusalTest extends TestCase
{
    public function test_a_keyed_refusal_carries_its_code_and_a_translated_message(): void
    {
        app()->setLocale('en');
        $refusal = DinasRefusal::key('refund_option_invalid', [], ['id' => [12]]);

        $this->assertSame('refund_option_invalid', $refusal->refusal_code);
        $this->assertSame(['message' => 'Refund option must be money or voucher', 'code' => 'refund_option_invalid', 'id' => [12]], $refusal->payload());

        app()->setLocale('id');
        $this->assertSame('Opsi pengembalian harus uang atau voucher', DinasRefusal::key('refund_option_invalid')->getMessage());
    }

    public function test_a_plain_refusal_has_no_code_field(): void
    {
        $this->assertSame(['message' => 'Plain', 'id_cancellation' => 3], (new DinasRefusal('Plain', ['id_cancellation' => 3]))->payload());
    }
}
