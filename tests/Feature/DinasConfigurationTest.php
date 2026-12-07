<?php

namespace Tests\Feature;

use App\Services\DinasConfigurationService;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;
use Illuminate\Database\Connection;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Mockery;

class DinasConfigurationTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        DinasConfigurationMemoryRow::$rows = [];
    }

    public function test_create_uses_server_audit_and_filters_request_fields(): void
    {
        $row = (new DinasConfigurationMemoryService())->create('special_access', [
            'requester_nik' => 'A', 'target_nik' => 'B', 'created_by' => 'FORGED', 'id' => 90,
        ], 'ADMIN');
        $this->assertSame('ADMIN', $row->created_by);
        $this->assertSame('ADMIN', $row->updated_by);
        $this->assertSame('B', $row->target_nik);
        $this->assertTrue($row->active);
        $this->assertSame(1, $row->id);
    }

    public function test_whitespace_cannot_bypass_the_self_permission_rule(): void
    {
        $this->expectException(ValidationException::class);
        (new DinasConfigurationMemoryService())->create('special_access', ['requester_nik' => ' A ', 'target_nik' => 'A'], 'ADMIN');
    }

    public function test_delete_deactivates_and_update_can_reactivate(): void
    {
        $service = new DinasConfigurationMemoryService();
        $row = $service->create('golden_ticket', ['nik' => 'A'], 'FIRST');
        $service->deactivate('golden_ticket', $row->id, 'SECOND');
        $this->assertFalse($row->active);
        $this->assertSame('FIRST', $row->created_by);
        $this->assertSame('SECOND', $row->updated_by);
        $service->update('golden_ticket', $row->id, ['active' => 1], 'THIRD');
        $this->assertTrue($row->active);
    }

    public function test_a_new_golden_ticket_defaults_to_dinas_only(): void
    {
        $row = (new DinasConfigurationMemoryService())->create('golden_ticket', ['nik' => 'A'], 'ADMIN');

        $this->assertTrue($row->for_dinas);
        $this->assertFalse($row->for_leave);
        $this->assertFalse($row->for_medical);
    }

    public function test_a_golden_ticket_takes_the_request_types_it_is_given(): void
    {
        $row = (new DinasConfigurationMemoryService())->create('golden_ticket', ['nik' => 'A', 'for_dinas' => 0, 'for_leave' => 1, 'for_medical' => true], 'ADMIN');

        $this->assertFalse($row->for_dinas);
        $this->assertTrue($row->for_leave);
        $this->assertTrue($row->for_medical);
    }

    public function test_a_golden_ticket_with_every_request_type_off_is_refused(): void
    {
        $this->expectException(ValidationException::class);

        (new DinasConfigurationMemoryService())->create('golden_ticket', ['nik' => 'A', 'for_dinas' => 0], 'ADMIN');
    }

    public function test_turning_off_the_last_request_type_is_refused(): void
    {
        $service = new DinasConfigurationMemoryService();
        $row = $service->create('golden_ticket', ['nik' => 'A', 'for_leave' => 1], 'ADMIN');
        $service->update('golden_ticket', $row->id, ['for_dinas' => 0], 'ADMIN');

        $this->expectException(ValidationException::class);

        $service->update('golden_ticket', $row->id, ['for_leave' => 0], 'ADMIN');
    }

    public function test_a_request_type_flag_must_be_a_boolean(): void
    {
        $this->expectException(ValidationException::class);

        (new DinasConfigurationMemoryService())->create('golden_ticket', ['nik' => 'A', 'for_leave' => 'maybe'], 'ADMIN');
    }

    public function test_special_access_ignores_golden_ticket_flags(): void
    {
        $row = (new DinasConfigurationMemoryService())->create('special_access', ['requester_nik' => 'A', 'target_nik' => 'B', 'for_leave' => 1], 'ADMIN');

        $this->assertNull($row->for_leave);
    }

    public function test_self_permission_is_refused_before_any_database_call(): void
    {
        $this->assertTrue(class_exists(DinasConfigurationService::class));
        $this->expectException(ValidationException::class);
        (new DinasConfigurationService())->create('special_access', ['requester_nik' => 'A', 'target_nik' => 'A'], 'ADMIN');
    }

    public function test_array_nik_is_refused_before_any_database_call(): void
    {
        $this->assertTrue(class_exists(DinasConfigurationService::class));
        $this->expectException(ValidationException::class);
        (new DinasConfigurationService())->create('golden_ticket', ['nik' => ['A']], 'ADMIN');
    }

    public function test_unknown_configuration_resource_is_not_a_table_name(): void
    {
        $this->assertTrue(class_exists(DinasConfigurationService::class));
        $this->expectException(\InvalidArgumentException::class);
        (new DinasConfigurationService())->listing('users', []);
    }
}

// Only the persistence boundary is replaced; validation, field selection and mutation remain real.
class DinasConfigurationMemoryService extends DinasConfigurationService
{
    protected function model_class(string $resource): string
    {
        parent::model_class($resource);

        return DinasConfigurationMemoryRow::class;
    }

    protected function employee_exists(string $nik): bool { return in_array($nik, ['A', 'B'], true); }

    protected function query(string $resource): Builder
    {
        $query = Mockery::mock(Builder::class);
        $query->shouldReceive('lockForUpdate')->andReturnSelf();
        $query->shouldReceive('find')->andReturnUsing(static fn (int $id): ?Model => DinasConfigurationMemoryRow::$rows[$id] ?? null);

        return $query;
    }
}

class DinasConfigurationMemoryRow extends Model
{
    public static array $rows = [];
    protected $guarded = [];
    protected $casts = ['active' => 'boolean', 'for_dinas' => 'boolean', 'for_leave' => 'boolean', 'for_medical' => 'boolean'];

    public function getConnection(): Connection
    {
        $connection = Mockery::mock(Connection::class);
        $connection->shouldReceive('transaction')->andReturnUsing(static fn (callable $work): mixed => $work());

        return $connection;
    }

    public function save(array $options = []): bool
    {
        $this->id ??= count(self::$rows) + 1;
        self::$rows[$this->id] = $this;

        return true;
    }
}
