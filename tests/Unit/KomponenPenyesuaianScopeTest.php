<?php

namespace Tests\Unit;

use App\Models\KomponenGajiModel;
use Tests\TestCase;

class KomponenPenyesuaianScopeTest extends TestCase
{
    public function test_scope_allows_only_active_editable_components(): void
    {
        $query = KomponenGajiModel::untukPenyesuaian();

        $this->assertStringContainsString('`aktif` = ?', $query->toSql());
        $this->assertStringContainsString('`type` = ?', $query->toSql());
        $this->assertSame([1, 'Editable'], $query->getBindings());
    }
}
