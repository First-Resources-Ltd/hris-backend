<?php

namespace App\Http\Middleware\Hris;

use App\Services\Hris\AccessService;
use App\Services\Hris\AuditService;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * hris.access:admin                 only an Administrator
 * hris.access:useradmin             an Administrator, or a user who administers some user groups (User Manager)
 * hris.access:/new_employee         the user may open this menu
 * hris.access:/new_employee,Post    the user may use this button
 */
class HrisAccess
{
    public function __construct(private AccessService $access, private AuditService $audit)
    {
    }

    public function handle(Request $request, Closure $next, string $menu, ?string $button = null)
    {
        $user = $request->attributes->get('hris_user');
        try {
            $ok = $user && match ($menu) {
                'admin' => $this->access->isAdmin($user),
                'useradmin' => $this->access->isUserAdmin($user),
                default => $this->access->can($user, $menu, $button),
            };
            if (! $ok) {
                DB::connection('hris')->transaction(fn () => $this->audit->add([
                    'action' => 'Access', 'result' => 'Denied', 'route' => in_array($menu, ['admin', 'useradmin'], true) ? null : $menu,
                    'detail' => $request->method().' '.$request->path().($button ? " ($button)" : ''),
                ], $user), 3);

                return response()->json(['success' => false, 'code' => 'NO_ACCESS', 'message' => 'You have no access to this.'], 403);
            }
        } catch (\Throwable $e) {
            Log::error('HRIS access check failed: '.$e::class.' '.$e->getCode());

            return response()->json(['success' => false, 'code' => 'UNAVAILABLE', 'message' => 'HRIS is not available. Try again later.'], 503);
        }

        return $next($request);
    }
}
