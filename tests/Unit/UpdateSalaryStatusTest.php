<?php

namespace Tests\Unit;

use App\Http\Controllers\EmployeeController;
use App\Models\TrnUpdateGajiModel;
use ReflectionClass;
use Tests\TestCase;

class UpdateSalaryStatusTest extends TestCase
{
    private function statusOf(array $attributes): string
    {
        $update = new TrnUpdateGajiModel();
        $update->setRawAttributes($attributes, true);

        $controller = (new ReflectionClass(EmployeeController::class))->newInstanceWithoutConstructor();
        $method = new \ReflectionMethod(EmployeeController::class, 'update_salary_status');

        return $method->invoke($controller, $update);
    }

    public function test_update_without_approved_or_rejected_is_pending(): void
    {
        $this->assertSame('Pending', $this->statusOf(['approved_at' => null, 'rejected_at' => null]));
    }

    public function test_update_with_approved_at_is_approved(): void
    {
        $this->assertSame('Approved', $this->statusOf(['approved_at' => '2026-11-11 09:56:23', 'rejected_at' => null]));
    }

    public function test_update_with_rejected_at_only_is_rejected(): void
    {
        $this->assertSame('Rejected', $this->statusOf(['approved_at' => null, 'rejected_at' => '2026-11-11 09:56:23']));
    }

    public function test_zero_dates_do_not_count_as_approved_or_rejected(): void
    {
        $this->assertSame('Pending', $this->statusOf(['approved_at' => '0000-00-00 00:00:00', 'rejected_at' => '0000-00-00 00:00:00']));
    }

    public function test_unapproved_update_goes_back_to_pending(): void
    {
        // unapprove_update_salary clears approved_at and approved_by
        $this->assertSame('Pending', $this->statusOf(['approved_at' => null, 'approved_by' => null, 'rejected_at' => null]));
    }

    public function test_new_routes_are_registered_and_in_the_access_map(): void
    {
        $map = require base_path('config/access_routes.php');
        $routes = [];
        foreach (app('router')->getRoutes() as $route) {
            foreach ($route->methods() as $method) {
                $routes[$method.' '.preg_replace('#^api/#', '', $route->uri())] = $route->getActionName();
            }
        }

        foreach ([
            'POST approve_update_salary' => 'approve_update_salary',
            'POST unapprove_update_salary' => 'unapprove_update_salary',
            'PUT edit_update_salary' => 'edit_update_salary',
            'DELETE delete_update_salary' => 'delete_update_salary',
        ] as $key => $action) {
            $this->assertArrayHasKey($key, $routes, $key.' is not a route');
            $this->assertSame(EmployeeController::class.'@'.$action, $routes[$key]);
            $this->assertArrayHasKey($key, $map, $key.' is not in config/access_routes.php');
        }
    }
}
