<?php

namespace Tests\Feature;

use App\Models\TrnDinasChangeLogModel;
use App\Models\TrnDinasNewApprovalModel;
use App\Services\DinasRowChangeRequestService;
use App\Services\DinasBookingRoundService;
use App\Services\DinasRefusal;
use Tests\Support\DinasDatabaseTestCase;

class DinasBookedChangeTest extends DinasDatabaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->table('trn_dinas_change_log', ['id_dinas', 'item_type', 'item_id', 'action', 'changes', 'reason', 'reapproval', 'seen_by_om_at', 'seen_by_om_by', 'created_by', 'notification_pending']);
    }

    public function test_booked_edits_keep_live_values_and_latest_request_wins(): void
    {
        [$row] = $this->bookedTransport();
        $row->deskripsi = 'Original';
        $row->save();
        $service = new DinasRowChangeRequestService();
        $first = $service->request($row, ['deskripsi' => 'Requested'], 'EMP');
        $second = $service->request($row, ['deskripsi' => 'Latest'], 'EMP');
        $this->assertSame('Original', $row->fresh()->deskripsi);
        $this->assertSame($first->id, $second->id);
        $this->assertSame('Latest', $second->requested_values['deskripsi']);
    }

    public function test_pending_edit_blocks_issue_of_the_previously_confirmed_offer(): void
    {
        [$row, $passenger, $round] = $this->bookedTransport();
        $round->confirmation_status = 'confirmed';
        $round->save();
        (new DinasRowChangeRequestService())->request($row, ['deskripsi' => 'Requested'], 'EMP');
        $this->expectException(DinasRefusal::class);
        app()->setLocale('en');
        $this->expectExceptionMessage('change');
        (new DinasBookingRoundService())->refuse_unless_confirmed($row, $round->id, 1, $passenger, 100);
    }

    public function test_any_issued_passenger_prevents_booked_edits(): void
    {
        [$row, $passenger] = $this->bookedTransport();
        $passenger->issued_at = '2026-11-05 10:00:00';
        $passenger->save();
        $this->expectException(DinasRefusal::class);
        (new DinasRowChangeRequestService())->request($row, ['deskripsi' => 'Requested'], 'EMP');
    }

    public function test_saving_a_booked_item_without_changes_creates_no_request_and_does_not_block_issue(): void
    {
        [$row, $passenger, $round] = $this->bookedTransport();
        $row->deskripsi = 'Same';
        $row->save();
        $round->confirmation_status = 'confirmed';
        $round->save();
        $service = new DinasRowChangeRequestService();

        $this->assertNull($service->request($row->fresh(), ['deskripsi' => 'Same'], 'EMP'));
        $this->assertNull($service->pending($row));
        $this->assertSame(0, TrnDinasChangeLogModel::count());
        (new DinasBookingRoundService())->refuse_unless_confirmed($row->fresh(), $round->id, 1, $passenger, 100);
    }

    public function test_withdrawing_edit_keeps_original_values_and_requires_fresh_confirmation(): void
    {
        [$row, , $round] = $this->bookedTransport();
        $round->confirmation_status = 'confirmed';
        $round->save();
        $service = new DinasRowChangeRequestService();
        $request = $service->request($row, ['deskripsi' => 'Requested'], 'EMP');
        $service->close($row, 'EMP', 'Keep the original booking');
        $this->assertNull($row->fresh()->deskripsi);
        $this->assertSame('withdrawn', $request->fresh()->status);
        $this->assertNull($service->pending($row));
        $this->assertSame('pending', $round->fresh()->confirmation_status);
        $this->assertSame(2, $round->fresh()->offer_version);
    }

    public function test_booked_edit_is_logged_as_an_edit_with_only_the_fields_that_changed(): void
    {
        [$row] = $this->bookedTransport();
        $row->forceFill(['deskripsi' => 'Original', 'kode_transport_type' => 'AIRPLANE', 'departure_at' => '2027-01-01 09:00:00'])->save();
        $approval = new TrnDinasNewApprovalModel();
        $approval->forceFill(['step' => 'superior', 'action' => 'approved']);
        $row->leg->dinas->setRelation('approvals', collect([$approval]));

        // The app sends the whole form; only the description really differs from the booking.
        (new DinasRowChangeRequestService())->request($row, ['deskripsi' => 'New', 'kode_transport_type' => 'AIRPLANE', 'departure_at' => '2027-01-01 09:00:00'], 'EMP');

        $log = TrnDinasChangeLogModel::firstOrFail();
        $this->assertSame('edit', $log->action);
        $this->assertSame(['deskripsi'], array_keys($log->changes));
        $this->assertSame(['old' => 'Original', 'new' => 'New'], $log->changes['deskripsi']);
    }

    public function test_second_booked_edit_logs_only_what_changed_since_the_first_request(): void
    {
        [$row] = $this->bookedTransport();
        $row->forceFill(['deskripsi' => 'Original'])->save();
        $approval = new TrnDinasNewApprovalModel();
        $approval->forceFill(['step' => 'superior', 'action' => 'approved']);
        $row->leg->dinas->setRelation('approvals', collect([$approval]));
        $service = new DinasRowChangeRequestService();
        $service->request($row, ['deskripsi' => 'First'], 'EMP');
        $service->request($row, ['deskripsi' => 'Second'], 'EMP');

        $logs = TrnDinasChangeLogModel::orderBy('id')->get();
        $this->assertCount(2, $logs);
        $this->assertSame(['old' => 'Original', 'new' => 'First'], $logs[0]->changes['deskripsi']);
        $this->assertSame(['old' => 'First', 'new' => 'Second'], $logs[1]->changes['deskripsi']);
        $this->assertSame('edit', $logs[1]->action);
    }
}
