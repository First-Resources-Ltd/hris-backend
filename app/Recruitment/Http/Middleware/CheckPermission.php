<?php

namespace App\Recruitment\Http\Middleware;

use App\Recruitment\Models\PersonalAccessTokenModel;
use App\Recruitment\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;

class CheckPermission
{
    /**
     * Handle an incoming request.
     *
     * @param  \Closure(\Illuminate\Http\Request): (\Symfony\Component\HttpFoundation\Response)  $next
     */
    public function handle($request, Closure $next, ...$permissions)
    {

        $token = $request->bearerToken();
        if (!$token) return $this->failed_auth();

        $token_split = explode('|', $token);
        
        if (count($token_split) != 2) {
            return response([
                "success" => "false",
                "message" => "Format token tidak valid"
            ], 400, [$request->header('Content-Type')]);
        }

        $pa_token = PersonalAccessTokenModel::where('id', $token_split[0])->first();

        $user = User::with('roles')->where('id', $pa_token->tokenable_id)->first();
        if (!$user) {
            return response([
                "success" => "false",
                "message" => "User tidak ditemukan"
            ], 401, [$request->header('Content-Type')]);
        }
        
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

    private function failed_auth($response = null)
    {

        if ($response !== null) {
            // Get the response body if the request failed
            $errorResponse = $response->json();
            return response()->json($errorResponse, 401);

        } else {
            $res = [
                "success" => false,
                "expired_token" => true,
                "data" => [],
                "message" => "Request token can't be empty"
            ];
            return response()->json($res, 401);
        }

    }
}
