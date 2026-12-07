<?php

namespace Tests\Feature;

use App\Services\DinasBookingRoundService;
use App\Services\DinasBookingService;
use App\Services\DinasRefusal;
use App\Services\DinasTripFormatter;
use ReflectionMethod;
use ReflectionProperty;
use Tests\Support\DinasDatabaseTestCase;
use App\Http\Controllers\DinasEmployeeBookingController;
use Illuminate\Http\Request;
use RuntimeException;

class DinasPriceAtIssueTest extends DinasDatabaseTestCase
{
    public function test_confirmation_endpoint_refuses_missing_version_instead_of_accepting_unseen_replacement(): void
    {
        [$row, , $round] = $this->bookedTransport();
        $round->offer_version = 2;
        $round->save();
        $controller = new class extends DinasEmployeeBookingController {
            public function getNik(mixed $token): string { return 'EMP'; }
            public function jsonFalse(mixed $param = false, mixed $code = false): never { throw new DinasRefusal(is_array($param) ? $param['message'] : (string) $param); }
            public function jsonTrue(mixed $param = false, mixed $code = false): never { throw new RuntimeException('Unexpected confirmation'); }
        };
        $this->expectException(DinasRefusal::class);
        $controller->confirm_transport(new Request(['id' => $row->id, 'id_round' => $round->id, 'decision' => 'accept']));
    }

    public function test_requester_can_confirm_booking_without_a_price(): void
    {
        [$row, $passenger, $round] = $this->bookedTransport();
        $confirmed = (new DinasBookingRoundService())->confirm($row, $round->id, 1, true, null, 'EMP');

        $this->assertSame('confirmed', $confirmed->confirmation_status);
        $this->assertNull($passenger->fresh()->harga);
        $this->assertSame(1, $confirmed->events()->where('tipe', 'confirmed')->count());
    }

    public function test_actual_issue_price_can_differ_from_optional_legacy_quote(): void
    {
        [$row, $passenger, $round] = $this->bookedTransport();
        $passenger->harga = 100;
        $passenger->save();
        $round->confirmation_status = 'confirmed';
        $round->save();
        (new DinasBookingRoundService())->refuse_unless_confirmed($row, $round->id, 1, $passenger, 250);
        (new DinasBookingService())->issue($passenger, 'nomor_tiket', 'TICKET', 250, 'ticket.pdf', 'OM', []);

        $this->assertSame(250, $passenger->fresh()->harga);
        $this->assertSame('TICKET', $passenger->fresh()->nomor_tiket);
    }

    public function test_price_free_offer_advertises_confirmation_capability(): void
    {
        [$row] = $this->bookedTransport();
        $formatter = new DinasTripFormatter();
        (new ReflectionProperty($formatter, 'actor'))->setValue($formatter, 'EMP');
        $capabilities = (new ReflectionMethod($formatter, 'booking_capabilities'))->invoke($formatter, $row, $row->leg->dinas);

        $this->assertTrue($capabilities['can_confirm']);
    }

    public function test_issuing_still_rejects_stale_offer_version(): void
    {
        [$row, $passenger, $round] = $this->bookedTransport();
        $round->confirmation_status = 'confirmed';
        $round->save();
        try {
            (new DinasBookingRoundService())->refuse_unless_confirmed($row, $round->id, 2, $passenger, 250);
            $this->fail('expected booking_round_stale');
        } catch (DinasRefusal $refusal) {
            $this->assertSame('booking_round_stale', $refusal->refusal_code);
        }
    }
}
