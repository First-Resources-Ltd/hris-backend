<?php

namespace App\Http\Controllers\Hris;

use App\Services\Hris\RecruitmentAccess;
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

    public function forward(Request $request, RecruitmentPortal $portal, RecruitmentAccess $rights, string $path)
    {
        $parts = explode('/', $path);
        $menus = (array) (config('hris_portal.paths')[$parts[0]] ?? []);
        // a part is a word, a code or (candidate-database/{email}) an e-mail address; never "." or ".." or an empty part
        if ($menus === [] || count($parts) > 6 || preg_grep('/^[A-Za-z0-9][A-Za-z0-9_+@-]{0,63}(\.[A-Za-z0-9_+@-]{1,63}){0,6}$/', $parts) !== $parts) {
            return $this->fail(404, 'NOT_FOUND', 'Not found.');
        }
        $method = $request->method();
        $user = $this->user($request);
        $menu = $menus[0];
        $key = false;
        foreach (config('hris_portal.actions') as $pattern => $k) {
            [$p, $m] = array_pad(explode('#', $pattern, 2), 2, null);
            if (($m === null || $m === $method) && fnmatch($p, $path, FNM_PATHNAME)) {
                $key = $k;
            }
        }
        $button = null;
        if ($method === 'GET' && is_string($key) && $rights->holds($user, $key)) {
            // a read with its own right (payroll downloads a contract letter from Contract Letters, without the process menu)
        } elseif ($method === 'GET') {
            // the dropdowns of the masters may be read from every recruitment screen
            if (in_array($parts[0], config('hris_portal.shared_read'), true)) {
                $menus = array_values(array_unique(array_merge($menus, array_column(RecruitmentAccess::MAP, 0))));
            }
            $this->allow($request, $menu, $menus);
        } elseif (is_string($key) || is_array($key)) {
            // a list of rights: any one of them is enough (the profile of a candidate is edited from two menus)
            $keys = (array) $key;
            $held = array_values(array_filter($keys, fn ($k) => $rights->holds($user, $k)));
            [$menu, $button] = RecruitmentAccess::MAP[$held[0] ?? $keys[0]];
            if ($held === []) {
                $this->allow($request, $menu, [$menu], $button ?? 'Edit');
            }
        } else {
            $button = self::BUTTON[$method] ?? 'Edit';
            $this->allow($request, $menu, [$menu], $button);
        }
        $nik = (string) ($user->employee_no ?? '');
        if ($nik === '') {
            return $this->fail(422, 'NO_NIK', 'Your HRIS user has no employee number, so the recruitment portal cannot know you.');
        }
        $query = array_filter($request->query(), fn ($v, $k) => is_string($k) && strlen($k) <= 40 && (is_scalar($v) || is_array($v)), ARRAY_FILTER_USE_BOTH);
        // HRIS takes only JSON: an upload comes as _files {field: {name, content (base64)}} next to the fields, and goes on to the
        // portal as one multipart form, as the old app sent it (the portal checks the type and the size of the file)
        $body = $method === 'GET' ? [] : $request->json()->all();
        $files = [];
        foreach ((array) ($body['_files'] ?? []) as $field => $f) {
            $bin = is_array($f) && is_string($f['content'] ?? null) ? base64_decode($f['content'], true) : false;
            if (! is_string($field) || ! preg_match('/^[a-z][a-z0-9_]{0,40}$/', $field) || $bin === false || $bin === '' || strlen($bin) > 20 * 1024 * 1024) {
                return $this->fail(422, 'FILE', 'Choose a file of at most 20 MB.');
            }
            $files[$field] = ['name' => mb_substr(basename((string) ($f['name'] ?? 'file')), 0, 200), 'content' => $bin];
        }
        unset($body['_files']);
        $answer = $portal->call($method, $path, $query, $body, $nik, $rights->keys($user), $files);
        [$status, $data] = $answer;
        if (isset($answer[2])) {
            // a file of the portal (CV, document, letter): the browser saves it, never shows it as a page of HRIS
            $name = preg_replace('/[^A-Za-z0-9._ -]/', '_', $answer[2]['name']) ?: 'file';

            return response($answer[2]['body'], $status, ['Content-Type' => $answer[2]['type'], 'Content-Disposition' => 'attachment; filename="'.$name.'"',
                'X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'no-store']);
        }
        if ($method !== 'GET' && $status < 400) {
            $this->atomic(fn () => $this->audit->add(['action' => $button ?? 'Edit', 'route' => $menu, 'detail' => "Recruitment portal: $method $path"], $user));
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
