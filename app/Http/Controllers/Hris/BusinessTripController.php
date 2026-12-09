<?php

namespace App\Http\Controllers\Hris;

use App\Services\Hris\BusinessTripAccess;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Facade;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * Business Trip as in the old HRIS app (the user, 09-12-2026): the data stays in the ESS databases, so the HRIS screens call the old
 * API of this backend (routes/api.php, the controllers Dinas* and ESS*), for the signed-in HRIS user. The call runs here, in the same
 * process: the old route gets the user's employee number as its NIK (ValidateBearerToken / BaseController::getNik read it) and HRIS
 * checks the right first: the key config/access_routes.php asks for, as a menu button of User Group (BusinessTripAccess).
 * Only the routes of the module may be called; a route without a key (null) only when it is in OPEN.
 */
class BusinessTripController extends HrisController
{
    /** routes every Business Trip screen may read (lookups without their own key in the old app) */
    private const OPEN = [
        'GET dinas_request/types', 'GET dinas_request/locations', 'GET dinas_request/operators', 'GET dinas_request/hotels', 'GET dinas_request/companies',
        'GET dinas_notification', 'PATCH dinas_notification/read',
    ];

    /** lookups of the masters, read by any Business Trip menu (a hotel needs the city, a transport location its location type, ...) */
    private const LOOKUP = ['GET kota', 'GET ess_medical_type', 'GET ess_transport_location_type', 'GET ess_transport_type', 'GET ess_hotel_stars', 'GET ess_dinas_room_type'];

    public function forward(Request $request, BusinessTripAccess $rights, string $path)
    {
        $user = $this->user($request);
        $nik = (string) ($user->employee_no ?? '');
        if ($nik === '') {
            return $this->fail(422, 'NO_NIK', 'Your HRIS user has no employee number, so the business trip data cannot know you.');
        }
        if (preg_match('#(^|/)\.\.?(/|$)#', $path)) {
            return $this->fail(404, 'NOT_FOUND', 'Not found.');
        }
        $method = $request->method();
        $query = array_filter($request->query(), fn ($v, $k) => is_string($k) && strlen($k) <= 60 && (is_scalar($v) || is_array($v)), ARRAY_FILTER_USE_BOTH);
        $body = $method === 'GET' ? [] : $request->json()->all();

        // an upload comes as _files {field: {name, content (base64)}}, as in the recruitment screens (HRIS takes JSON only)
        $files = [];
        foreach ((array) ($body['_files'] ?? []) as $field => $f) {
            $bin = is_array($f) && is_string($f['content'] ?? null) ? base64_decode($f['content'], true) : false;
            if (! is_string($field) || ! preg_match('/^[a-z][a-z0-9_]{0,40}$/', $field) || $bin === false || $bin === '' || strlen($bin) > 20 * 1024 * 1024) {
                return $this->fail(422, 'FILE', 'Choose a file of at most 20 MB.');
            }
            $tmp = tempnam(sys_get_temp_dir(), 'btf');
            file_put_contents($tmp, $bin);
            $files[$field] = new UploadedFile($tmp, mb_substr(basename((string) ($f['name'] ?? 'file')), 0, 200), null, null, true);
        }
        unset($body['_files']);

        $uri = '/api/'.$path.($method !== 'GET' && $query ? '?'.http_build_query($query) : '');
        $server = ['HTTP_ACCEPT' => 'application/json', 'HTTP_USER_AGENT' => 'hris-web', 'REMOTE_ADDR' => $request->ip()];
        $sub = $files
            ? Request::create($uri, $method === 'GET' ? 'GET' : 'POST', $method === 'POST' ? $body : $body + ['_method' => $method], [], $files, $server)
            : ($method === 'GET'
                ? Request::create($uri, 'GET', $query, [], [], $server)
                : Request::create($uri, $method, [], [], [], $server + ['CONTENT_TYPE' => 'application/json'], json_encode((object) $body)));

        // which old route this is, and the key it asks for
        try {
            $route = app('router')->getRoutes()->match($sub);
        } catch (HttpException) {
            return $this->fail(404, 'NOT_FOUND', 'Not found.');
        }
        $name = ($method === 'HEAD' ? 'GET' : $method).' '.preg_replace('#^api/#', '', $route->uri());
        $map = config('access_routes', []);
        if (! array_key_exists($name, $map) || $map[$name] === false) {
            return $this->fail(404, 'NOT_FOUND', 'Not found.');
        }
        $needed = array_values(array_filter((array) $map[$name], fn ($k) => BusinessTripAccess::owns($k)));
        $menu = BusinessTripAccess::REQUEST;
        $button = null;
        if (in_array($name, self::LOOKUP, true)) {
            if (! $rights->opensModule($user)) {
                $this->allow($request, $menu, BusinessTripAccess::MENUS);
            }
        } elseif ($map[$name] === null) {
            if (! in_array($name, self::OPEN, true)) {
                return $this->fail(404, 'NOT_FOUND', 'Not found.');
            }
            if (! $rights->opensModule($user)) {
                $this->allow($request, $menu, BusinessTripAccess::MENUS);
            }
        } else {
            if ($needed === []) {
                return $this->fail(404, 'NOT_FOUND', 'Not found.');
            }
            $held = array_values(array_filter($needed, fn ($k) => $rights->holds($user, $k)));
            [$menu, $button] = BusinessTripAccess::map()[$held[0] ?? $needed[0]];
            if ($held === []) {
                // refused: written in the audit with the menu and button it needs
                $this->allow($request, $menu, [$menu], $button);
            }
        }

        $sub->attributes->set('hris_internal_nik', $nik);
        $response = $this->dispatch($sub);
        foreach ($files as $f) {
            @unlink($f->getPathname());
        }
        $status = $response->getStatusCode();
        if ($method !== 'GET' && $status < 400) {
            $this->atomic(fn () => $this->audit->add(['action' => $button ?? 'Edit', 'route' => $menu, 'detail' => "Business trip: $method $path"], $user));
        }
        if ($response instanceof BinaryFileResponse || $response instanceof StreamedResponse
            || ! str_contains((string) $response->headers->get('Content-Type'), 'json') && $status < 400) {
            $response->headers->set('X-Content-Type-Options', 'nosniff');
            $response->headers->set('Cache-Control', 'no-store');

            return $response;
        }
        $data = json_decode((string) $response->getContent(), true);
        if ($status >= 500) {
            // the details stay in the log; the screen gets a plain message
            return $this->fail(502, 'BUSINESS_TRIP', 'The business trip data could not be processed. Try again later.');
        }

        return response()->json($data ?? ['success' => false, 'message' => 'No answer.'], $status);
    }

    /**
     * The employees a Business Trip screen may pick (Special Access, Golden Ticket, a request for someone): employee number and
     * name only, within the user's data scope, at most 30.
     */
    public function employees(Request $request, BusinessTripAccess $rights, \App\Services\Hris\EmployeeScope $scope)
    {
        $user = $this->user($request);
        if (! $rights->opensModule($user)) {
            $this->allow($request, BusinessTripAccess::REQUEST, BusinessTripAccess::MENUS);
        }
        $q = trim((string) $request->query('search', ''));
        // nik=a,b,c: the names of employee numbers already saved (a list shows "Name (NIK)")
        $niks = array_slice(array_values(array_filter(array_map('trim', explode(',', (string) $request->query('nik', ''))))), 0, 100);
        $rows = $scope->employees($user)
            ->when($niks !== [], fn ($w) => $w->whereIn('employees.employee_no', $niks))
            ->when($q !== '', fn ($w) => $w->where(fn ($x) => $x->where('employees.employee_no', 'like', '%'.addcslashes($q, '%_\\').'%')
                ->orWhere('employees.full_name', 'like', '%'.addcslashes($q, '%_\\').'%')))
            ->orderBy('employees.full_name')->limit($niks !== [] ? 100 : 30)->get(['employees.employee_no', 'employees.full_name', 'employees.employment_status']);

        return $this->ok($rows->map(fn ($r) => ['nik' => $r->employee_no, 'nama' => $r->full_name, 'status' => $r->employment_status])->all());
    }

    /** runs the old route in this process and gives the HRIS request back to the container afterwards */
    private function dispatch(Request $sub)
    {
        $app = app();
        $outer = $app->make('request');
        try {
            return $app->make(Kernel::class)->handle($sub);
        } finally {
            $app->instance('request', $outer);
            Facade::clearResolvedInstance('request');
        }
    }
}
