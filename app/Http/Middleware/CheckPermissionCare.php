<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;

class CheckPermissionCare
{
    /**
     * Handle an incoming request.
     *
     * @param  \Closure(\Illuminate\Http\Request): (\Symfony\Component\HttpFoundation\Response)  $next
     */
    public function handle($request, Closure $next, ...$permissions)
    {

        $user = Auth::user();
		if ($user->roles) {
			$roles = $user->roles->first();
			if ($roles) {
				if ($roles->name == 'admin') return $next($request);
			}
		}
        $userWithRolesAndPermissions = User::with('roles.permissions')->find($user->id);

		$method = $request->method();

        $missingPermissions = $this->getMissingPermissions($permissions, $userWithRolesAndPermissions, $method);

        if (empty($missingPermissions) || count($permissions) != count($missingPermissions)) {
            return $next($request);
        }

		$flag = "";
		if (strtolower($method) == 'post') {
			$flag = 'create';
		} else if (strtolower($method) == 'put' || strtolower($method) == 'patch') {
			$flag = 'update';
		} else if (strtolower($method) == 'get') {
			$flag = 'read';
		} else if (strtolower($method) == 'delete') {
			$flag = 'delete';
		}


		$matchingPermissions = [];
		foreach ($missingPermissions as $missingPermission) {
			if (Str::contains($missingPermission, $flag)) {
				$matchingPermissions[] = $missingPermission;
			}
		}

		$missing_permission_str = implode(', ', $matchingPermissions);

        return response()->json([
            'success' => false,
			'data' => [],
            'message' => "Anda tidak memiliki izin untuk fitur ini"
        ], 403);
    }

    protected function getMissingPermissions($permissions, $user, $method)
    {
        return array_diff($permissions, $this->filterPermissionsByMethod($user->getAllPermissions(), $method));
    }

    protected function filterPermissionsByMethod($permissions, $method)
    {
        $allowedMethods = [
            'GET' => 'read',
            'POST' => 'create',
            'PUT' => 'update',
            'PATCH' => 'update',
            'DELETE' => 'delete',
        ];

        $prefix = $allowedMethods[strtoupper($method)] ?? '';

        return array_filter($permissions, function ($permission) use ($prefix) {
            return Str::startsWith($permission, $prefix);
        });
    }
}
