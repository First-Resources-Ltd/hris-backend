<?php

namespace App\Http\Controllers\Hris;

use App\Services\Hris\RecruitmentPortal;
use Illuminate\Http\Request;

/**
 * The recruitment screens of HRIS reach the HR endpoints of the candidate portal only through here (the user, 05-12-2026):
 * a known first part of the address (config/hris_portal.php), the right on its HRIS menu, the NIK of the signed-in user
 * (never one sent by the screen), and every change in the audit.
 */
class RecruitmentPortalController extends HrisController
{
    private const BUTTON = ['POST' => 'Add', 'PUT' => 'Edit', 'PATCH' => 'Edit', 'DELETE' => 'Delete'];

    public function forward(Request $request, RecruitmentPortal $portal, string $path)
    {
        $parts = explode('/', $path);
        $menu = config('hris_portal.paths')[$parts[0]] ?? null;
        // a part is a word, a code or (candidate-database/{email}) an e-mail address; never "." or ".." or an empty part
        if ($menu === null || count($parts) > 6 || preg_grep('/^[A-Za-z0-9][A-Za-z0-9_+@-]{0,63}(\.[A-Za-z0-9_+@-]{1,63}){0,6}$/', $parts) !== $parts) {
            return $this->fail(404, 'NOT_FOUND', 'Not found.');
        }
        $method = $request->method();
        $button = self::BUTTON[$method] ?? null;
        foreach (config('hris_portal.actions') as $pattern => [$m, $b]) {
            if (fnmatch($pattern, $path, FNM_PATHNAME)) {
                $menu = $m;
                $button = $b ?? $button;
            }
        }
        $this->allow($request, $menu, [$menu], $button);
        $user = $this->user($request);
        $nik = (string) ($user->employee_no ?? '');
        if ($nik === '') {
            return $this->fail(422, 'NO_NIK', 'Your HRIS user has no employee number, so the recruitment portal cannot know you.');
        }
        $query = array_filter($request->query(), fn ($v, $k) => is_string($k) && strlen($k) <= 40 && (is_scalar($v) || is_array($v)), ARRAY_FILTER_USE_BOTH);
        [$status, $data] = $portal->call($method, $path, $query, $method === 'GET' ? [] : $request->json()->all(), $nik);
        if ($button !== null && $status < 400) {
            $this->atomic(fn () => $this->audit->add(['action' => $button, 'route' => $menu, 'detail' => "Recruitment portal: $method $path"], $user));
        }

        return response()->json($data, $status);
    }

    /**
     * The people a PTK may get as recruiter: the active HRIS users with an employee number whose user group opens Recruitment Process.
     * Set in HRIS (User Group), not by a fixed place in the structure (the user, 05-12-2026).
     */
    public function recruiters(Request $request)
    {
        $this->allow($request, '/recruitment_employee_request', ['/recruitment_employee_request']);
        $q = mb_strtolower(trim((string) $request->query('search')));
        $out = [];
        foreach ($this->sessions->userQuery()->where('u.status', 'Active')->where('g.status', 'Active')->whereNotNull('u.employee_no')
            ->where('u.employee_no', '<>', '')->orderBy('u.name')->get() as $u) {
            if ($q !== '' && ! str_contains(mb_strtolower($u->name.' '.$u->employee_no), $q)) {
                continue;
            }
            if ($this->access->canOpen($u, ['/recruitment_process'])) {
                $out[] = ['nik' => $u->employee_no, 'nama' => $u->name];
            }
            if (count($out) >= 50) {
                break;
            }
        }

        return $this->ok($out);
    }
}
