<?php

namespace App\Http\Controllers\Hris;

use Illuminate\Http\Request;

/**
 * The recruiters a PTK may get, for the recruitment screens of HRIS. The recruitment process itself is served by
 * routes/web-hris/recruitment.php (copied from api-portal-recruitment; the proxy to the portal was removed).
 */
class RecruitmentPortalController extends HrisController
{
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
