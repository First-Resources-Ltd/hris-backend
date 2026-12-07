<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

class DinasConfigurationSqlTest extends TestCase
{
    public function test_shared_configuration_tables_have_unique_directional_permissions(): void
    {
        $sql = file_get_contents(__DIR__.'/../../docs/sql/2026-11-04-dinas-target-access-golden-ticket.sql');
        $this->assertStringContainsString('UNIQUE KEY uq_dinas_target_access (requester_nik, target_nik)', $sql);
        $this->assertStringContainsString('UNIQUE KEY uq_dinas_golden_ticket (nik)', $sql);
        $this->assertStringContainsString('active tinyint(1) unsigned NOT NULL DEFAULT 1', $sql);
        $this->assertStringContainsString('REFERENCES __HR_MASTER__.mst_biodata (nik)', $sql);
    }

    public function test_seed_provisions_sixteen_actions_without_granting_a_user_or_role(): void
    {
        $sql = file_get_contents(__DIR__.'/../../docs/sql/2026-11-04-dinas-access-catalog-seed.sql');
        $this->assertSame(16, substr_count($sql, 'INSERT IGNORE INTO mst_action'));
        $this->assertDoesNotMatchRegularExpression('/INSERT\s+(?:IGNORE\s+)?INTO\s+[`]?trn_(?:user|role)_/i', $sql);
        foreach (['view', 'create', 'edit', 'delete'] as $action) {
            $this->assertSame(4, substr_count($sql, "SELECT f.id, '$action',"));
        }
    }
}
