<?php

namespace Tests\Unit;

use App\Models\KomponenGajiModel;
use Tests\TestCase;

class UpdateSalaryTypesTest extends TestCase
{
    public function test_personal_salary_update_accepts_individual_editable_and_tunjangan_prestasi(): void
    {
        $this->assertSame(['Individual', 'Editable', 'Tunjangan Prestasi'], KomponenGajiModel::UPDATE_SALARY_TYPES);
    }

    public function test_other_types_stay_refused(): void
    {
        foreach (['Formula', 'Items by Criteria', 'Daily'] as $type) {
            $this->assertNotContains($type, KomponenGajiModel::UPDATE_SALARY_TYPES);
        }
    }
}
