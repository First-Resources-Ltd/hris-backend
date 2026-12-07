<?php

namespace Tests\Feature;

use App\Http\Controllers\EmployeeController;
use App\Models\KomponenGajiModel;
use ReflectionMethod;
use Tests\TestCase;

/**
 * PCN salary rows accept Tunjangan Prestasi (I31). Reads only: the template and components come from the dev database.
 */
class PcnSalaryTunjanganPrestasiTest extends TestCase
{
    private const TYPE_ERROR = 'Salary component type only between Individual, Editable or Tunjangan Prestasi';

    /** @return array<int, string> */
    private function errors(string $kode_komponen_gaji): array
    {
        $row = [
            'kode_template_gaji' => 'TG001',
            'kode_komponen_gaji' => $kode_komponen_gaji,
            'prorate' => 'yes',
            'upah' => '1000000',
        ];

        $method = new ReflectionMethod(EmployeeController::class, 'validate_pcn_salary');

        return $method->invoke(new EmployeeController(), [$row], '', '', '')[0]['error'];
    }

    public function test_tunjangan_prestasi_is_not_refused_by_type(): void
    {
        $this->assertNotContains(self::TYPE_ERROR, $this->errors('I31'));
    }

    public function test_a_type_outside_the_update_list_is_still_refused(): void
    {
        /** @var ?KomponenGajiModel $other */
        $other = KomponenGajiModel::whereNotIn('type', KomponenGajiModel::UPDATE_SALARY_TYPES)->first();
        $this->assertNotNull($other, 'no component with another type in the dev database');

        $this->assertContains(self::TYPE_ERROR, $this->errors($other->kode));
    }
}
