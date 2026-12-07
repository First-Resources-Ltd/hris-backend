<?php

namespace Tests\Feature;

use App\Models\GoldenTicketModel;
use App\Services\GoldenTicketService;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Tests\Support\DinasDatabaseTestCase;

// In-memory database: no configured server is contacted.
class GoldenTicketFlagTest extends DinasDatabaseTestCase
{
    private function ticket(string $nik, int $active, int $dinas, int $leave, int $medical): void
    {
        DB::table((new GoldenTicketModel())->getTable())->insert([
            'nik' => $nik, 'active' => $active, 'for_dinas' => $dinas, 'for_leave' => $leave, 'for_medical' => $medical,
        ]);
    }

    public function test_a_flag_covers_only_its_own_request_type(): void
    {
        $this->ticket('LEAVER', 1, 0, 1, 0);
        $service = new GoldenTicketService();

        $this->assertTrue($service->has_ticket('LEAVER', 'leave'));
        $this->assertFalse($service->has_ticket('LEAVER', 'dinas'));
        $this->assertFalse($service->has_ticket('LEAVER', 'medical'));
    }

    public function test_an_inactive_ticket_covers_nothing(): void
    {
        $this->ticket('OFF', 0, 1, 1, 1);
        $service = new GoldenTicketService();

        foreach (['dinas', 'leave', 'medical'] as $type) {
            $this->assertFalse($service->has_ticket('OFF', $type));
        }
    }

    public function test_an_employee_without_a_row_or_an_empty_nik_has_no_ticket(): void
    {
        $service = new GoldenTicketService();

        $this->assertFalse($service->has_ticket('NOBODY', 'leave'));
        $this->assertFalse($service->has_ticket('', 'leave'));
    }

    public function test_an_unknown_type_is_refused_instead_of_becoming_a_column_name(): void
    {
        $this->expectException(InvalidArgumentException::class);

        (new GoldenTicketService())->has_ticket('LEAVER', 'active = 1 OR 1');
    }
}
