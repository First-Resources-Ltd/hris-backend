<?php

namespace Tests\Feature;

use App\Models\TrnDinasFileModel;
use App\Services\DinasCancellationService;
use App\Services\DinasFileService;
use App\Services\DinasRefusal;
use App\Services\DinasTripFormatter;
use Illuminate\Support\Facades\DB;
use Tests\Support\DinasDatabaseTestCase;

// In-memory: Payment Method and several files on the supplier cancellation form (handover 2026-11-11, refund form).
class DinasSupplierCancellationFormTest extends DinasDatabaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->seedOm();
        $this->table('mst_dinas_metode_pembayaran', ['kode', 'nama', 'active']);
        DB::table('mst_dinas_metode_pembayaran')->insert([
            ['kode' => 'CASH', 'nama' => 'Cash', 'active' => 1],
            ['kode' => 'OLD', 'nama' => 'Old', 'active' => 0],
        ]);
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

    /** @return array{0: \App\Models\TrnDinasBookingCancellationModel, 1: \App\Models\TrnDinasBookingRoundModel, 2: \App\Models\TrnDinasTransportPassengerModel} */
    private function wholeTripRequest(bool $issued = true): array
    {
        [, $passenger, $round] = $this->bookedTransport();
        if ($issued) {
            $passenger->forceFill(['issued_at' => '2026-11-05 10:00:00', 'harga' => 500])->save();
        }
        $request = (new DinasCancellationService())->request_booking_cancellation($round, 'Cancel trip', 'OM');
        $request->forceFill(['id_cancellation' => 99])->save();

        return [$request, $round, $passenger];
    }

    public function test_payment_method_is_saved_with_the_completed_cancellation(): void
    {
        [$request, , $passenger] = $this->wholeTripRequest();

        (new DinasCancellationService())->complete_booking_cancellation($request, 'Done', 'OM', 'money', 'cancel.pdf', [$passenger->id => 50], 'CASH');

        $this->assertSame('CASH', $request->fresh()->kode_dinas_metode_pembayaran);
    }

    public function test_an_issued_whole_trip_cancellation_needs_a_payment_method(): void
    {
        [$request, $round, $passenger] = $this->wholeTripRequest();

        $code = $this->refusal_code(fn () => (new DinasCancellationService())->complete_booking_cancellation($request, 'Done', 'OM', 'money', 'cancel.pdf', [$passenger->id => 50]));

        $this->assertSame('refund_option_and_file_required', $code);
        $this->assertNull($round->fresh()->canceled_at);
    }

    public function test_an_unknown_or_inactive_payment_method_is_refused(): void
    {
        [$request, , $passenger] = $this->wholeTripRequest();
        $service = new DinasCancellationService();

        $this->assertSame('finance_master_invalid', $this->refusal_code(fn () => $service->complete_booking_cancellation($request, 'Done', 'OM', 'money', 'cancel.pdf', [$passenger->id => 50], 'NOPE')));
        $this->assertSame('finance_master_invalid', $this->refusal_code(fn () => $service->complete_booking_cancellation($request->fresh(), 'Done', 'OM', 'money', 'cancel.pdf', [$passenger->id => 50], 'OLD')));
    }

    public function test_a_booked_item_without_a_ticket_needs_no_payment_method(): void
    {
        [$request, $round] = $this->wholeTripRequest(false);

        (new DinasCancellationService())->complete_booking_cancellation($request, 'Done', 'OM');

        $this->assertNotNull($round->fresh()->canceled_at);
        $this->assertNull($request->fresh()->kode_dinas_metode_pembayaran);
    }

    public function test_a_repeat_with_a_different_payment_method_is_refused_as_decided_differently(): void
    {
        [$request, , $passenger] = $this->wholeTripRequest();
        $service = new DinasCancellationService();
        $service->complete_booking_cancellation($request, 'Done', 'OM', 'money', 'cancel.pdf', [$passenger->id => 50], 'CASH');
        DB::table('mst_dinas_metode_pembayaran')->insert(['kode' => 'CARD', 'nama' => 'Card', 'active' => 1]);

        $code = $this->refusal_code(fn () => $service->complete_booking_cancellation($request->fresh(), 'Done', 'OM', 'money', 'cancel.pdf', null, 'CARD'));

        $this->assertSame('supplier_cancellation_decided_differently', $code);
    }

    public function test_the_cancellation_card_returns_the_payment_name_and_every_file(): void
    {
        [$request, $round, $passenger] = $this->wholeTripRequest();
        (new DinasCancellationService())->complete_booking_cancellation($request, 'Done', 'OM', 'money', 'a.pdf', [$passenger->id => 50], 'CASH');
        $files = new DinasFileService();
        $files->record($round->id_dinas, (int) $round->id, TrnDinasFileModel::OWNER_CANCELLATION, (int) $request->id, 1, 'a.pdf', 'first.pdf', 'OM');
        $files->record($round->id_dinas, (int) $round->id, TrnDinasFileModel::OWNER_CANCELLATION, (int) $request->id, 2, 'b.pdf', 'second.pdf', 'OM');

        $card = (new DinasTripFormatter())->cancellation_card($round->transport->leg->dinas, $request->fresh());

        $this->assertSame('CASH', $card['kode_dinas_metode_pembayaran']);
        $this->assertSame('Cash', $card['nama_dinas_metode_pembayaran']);
        $this->assertSame(['a.pdf', 'b.pdf'], array_column($card['files'], 'file_path'));
        $this->assertSame(['first.pdf', 'second.pdf'], array_column($card['files'], 'file_name'));
    }
}
