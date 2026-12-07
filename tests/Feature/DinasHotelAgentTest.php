<?php

namespace Tests\Feature;

use App\Models\TrnDinasHotelModel;
use App\Models\TrnDinasHotelPassengerModel;
use App\Services\DinasBookingService;
use Illuminate\Support\Facades\DB;
use Illuminate\Database\Schema\Blueprint;
use Tests\Support\DinasDatabaseTestCase;

class DinasHotelAgentTest extends DinasDatabaseTestCase
{
    public function test_hotel_booking_keeps_agent_independently_of_booking_medium(): void
    {
        [$transport, $passenger] = $this->bookedTransport();
        $this->table('trn_dinas_hotel', ['id_destination', 'id_current_booking_round', 'booking_at', 'booking_by', 'booking_file_path', 'kode_travel_agent', 'travel_agent_text', 'kode_dinas_media', 'tanggal_pesan', 'no_gl', 'no_gl_urut', 'canceled_at', 'canceled_by', 'canceled_reason', 'updated_by']);
        $this->table('trn_dinas_hotel_passenger', ['id_hotel', 'id_passenger', 'issued_at']);
        $this->table('trn_dinas_hotel_room', ['id_hotel']);
        DB::connection('ess_transaction')->getSchemaBuilder()->table('trn_dinas_booking_round', function (Blueprint $table): void {
            foreach (['kode_dinas_media', 'no_gl', 'no_gl_urut'] as $field) {
                $table->text($field)->nullable();
            }
        });
        DB::table('mst_transport_operator')->insert(['kode' => 'AGENT', 'nama' => 'Travel Agent', 'active' => 1]);
        $row = new TrnDinasHotelModel();
        $row->forceFill(['id_destination' => $transport->id_destination])->save();
        $link = new TrnDinasHotelPassengerModel();
        $link->forceFill(['id_hotel' => $row->id, 'id_passenger' => $passenger->id_passenger])->save();
        $service = new DinasBookingService();
        $service->book($row, 'hotel.pdf', 'OM', null, 'AGENT', '2026-11-05', 'AGODA');
        $this->assertSame('AGENT', $row->fresh()->kode_travel_agent);
        $this->assertSame('AGENT', $row->fresh()->current_round->kode_travel_agent);
        $this->assertSame('AGODA', $row->fresh()->kode_dinas_media);
    }
}
