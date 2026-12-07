<?php

namespace Tests\Feature;

use App\Http\Controllers\DinasEmployeeRequestController;
use Illuminate\Http\Request;
use RuntimeException;
use Tests\TestCase;
use Throwable;

class DinasEmployeeValidationTest extends TestCase
{
    public function test_create_rejects_array_inputs_through_json_false(): void
    {
        foreach ([['nik' => ['A']], ['employee_travels' => ['1']]] as $input) {
            $controller = $this->controller(false);
            try {
                $controller->create(new Request($input));
                $this->fail('Malformed input accepted');
            } catch (Throwable $e) {
                $this->assertSame(422, $e->getCode(), get_class($e).': '.$e->getMessage());
            }
        }
    }

    public function test_hotel_lookup_rejects_an_array_nik_through_json_false(): void
    {
        $controller = $this->controller(false);
        try {
            $controller->hotels(new Request(['nik' => ['A']]));
            $this->fail('Malformed target accepted');
        } catch (Throwable $e) {
            $this->assertSame(422, $e->getCode());
        }
    }

    public function test_list_filters_are_validated_before_identity_or_database_access(): void
    {
        foreach ([['limit' => 0], ['limit' => 101], ['text' => ['x']], ['page' => 0], ['from' => 'bad-date'], ['from' => '2026-11-05', 'to' => '2026-11-04']] as $input) {
            $controller = $this->controller(true);
            try {
                $controller->list(new Request($input));
                $this->fail('Malformed filter accepted');
            } catch (Throwable $e) {
                $this->assertSame(422, $e->getCode(), get_class($e).': '.$e->getMessage());
            }
        }
    }

    private function controller(bool $stopIdentity): DinasEmployeeRequestController
    {
        return new class($stopIdentity) extends DinasEmployeeRequestController {
            public function __construct(private bool $stopIdentity) {}
            public function getNik(mixed $token): string
            {
                if ($this->stopIdentity) {
                    throw new RuntimeException('Identity reached before filter validation', 499);
                }

                return 'ACTOR';
            }
            public function jsonFalse(mixed $param = false, mixed $code = false): never { throw new RuntimeException('Validation refused', $code ?: 400); }
        };
    }
}
