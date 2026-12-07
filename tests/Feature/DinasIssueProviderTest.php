<?php

namespace Tests\Feature;

use App\Services\DinasBookingService;
use App\Services\DinasRefusal;
use Illuminate\Support\Facades\DB;
use Tests\Support\DinasDatabaseTestCase;

// In-memory: Provider typed at Issue for Bus, Train, Ship and Taxi rows (handover 2026-11-11, Provider at Issue).
class DinasIssueProviderTest extends DinasDatabaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->seedOm();
    }

    private function refusal_code(callable $work): ?string
    {
        try {
            $work();
        } catch (DinasRefusal $refusal) {
            return $refusal->refusal_code;
        }

        return null;
    }

    /** @return array{0: \App\Models\TrnDinasTransportModel, 1: \App\Models\TrnDinasTransportPassengerModel, 2: \App\Models\TrnDinasBookingRoundModel} */
    private function confirmed(string $type, ?string $operator_text): array
    {
        [$row, $link, $round] = $this->bookedTransport();
        $row->forceFill(['kode_transport_type' => $type, 'operator_text' => $operator_text])->save();
        $round->forceFill(['confirmation_status' => 'confirmed', 'operator_text' => $operator_text])->save();

        return [$row, $link, $round];
    }

    public function test_issue_saves_the_typed_provider_on_the_row_and_the_round_for_a_bus(): void
    {
        [$row, $link, $round] = $this->confirmed('BUS', 'Old Bus Co');

        (new DinasBookingService())->issue($link, 'nomor_tiket', 'T-1', 100, 'ticket.pdf', 'OM', [], null, null, '  New Bus Co  ');

        $this->assertSame('New Bus Co', $row->fresh()->operator_text);
        $this->assertNull($row->fresh()->kode_operator);
        $this->assertSame('New Bus Co', $round->fresh()->operator_text);
    }

    public function test_issue_with_an_empty_or_unchanged_provider_keeps_the_current_one(): void
    {
        [$row, $link] = $this->confirmed('BUS', 'Old Bus Co');
        $service = new DinasBookingService();

        $service->issue($link, 'nomor_tiket', 'T-1', 100, 'ticket.pdf', 'OM', [], null, null, '');
        $this->assertSame('Old Bus Co', $row->fresh()->operator_text);

        // The form prefills the Book value; sending it back unchanged must not be checked again.
        DB::table('mst_transport_operator')->insert(['kode' => 'OLD', 'nama' => 'Old Bus Co', 'active' => 1]);
        $service->issue($link->fresh(), 'nomor_tiket', 'T-1', 100, 'ticket.pdf', 'OM', [], null, null, 'Old Bus Co');
        $this->assertSame('Old Bus Co', $row->fresh()->operator_text);
    }

    public function test_issue_ignores_a_provider_text_on_an_airplane_row(): void
    {
        [$row, $link] = $this->confirmed('AIRPLANE', null);

        (new DinasBookingService())->issue($link, 'nomor_tiket', 'T-1', 100, 'ticket.pdf', 'OM', [], null, null, 'Some Airline');

        $this->assertNull($row->fresh()->operator_text);
    }

    public function test_issue_refuses_a_provider_name_already_in_the_master_list(): void
    {
        [, $link] = $this->confirmed('BUS', null);
        DB::table('mst_transport_operator')->insert(['kode' => 'REG', 'nama' => 'Registered Bus', 'active' => 1]);

        $code = $this->refusal_code(fn () => (new DinasBookingService())->issue($link, 'nomor_tiket', 'T-1', 100, 'ticket.pdf', 'OM', [], null, null, 'Registered Bus'));

        $this->assertSame('provider_already_registered', $code);
    }

    public function test_issue_with_the_prefilled_master_operator_name_keeps_the_operator(): void
    {
        DB::table('mst_transport_operator')->insert(['kode' => 'KAI', 'nama' => 'KAI', 'active' => 1]);
        [$row, $link] = $this->confirmed('TRAIN', null);
        $row->forceFill(['kode_operator' => 'KAI'])->save();

        (new DinasBookingService())->issue($link, 'nomor_tiket', 'T-1', 100, 'ticket.pdf', 'OM', [], null, null, 'KAI');

        $this->assertSame('KAI', $row->fresh()->kode_operator);
        $this->assertNull($row->fresh()->operator_text);
    }

    public function test_issue_with_the_prefilled_requested_operator_name_keeps_the_row_as_it_is(): void
    {
        DB::table('mst_transport_operator')->insert(['kode' => 'BLU', 'nama' => 'Blue Bus', 'active' => 1]);
        [$row, $link] = $this->confirmed('BUS', null);
        $row->forceFill(['kode_operator_requested' => 'BLU'])->save();

        (new DinasBookingService())->issue($link, 'nomor_tiket', 'T-1', 100, 'ticket.pdf', 'OM', [], null, null, 'Blue Bus');

        $this->assertNull($row->fresh()->operator_text);
    }
}
