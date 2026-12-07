<?php

namespace App\Http\Controllers\WebHris;

use Carbon\Carbon;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * Recruitment process screens of the new web-hris: Employee Request (PTK), Job Vacancy, Candidate Database / Personal
 * Data Center, Recruitment Process (kanban), C&B Approval and Onboarding. Reads and writes the talent_recruitment
 * tables that the recruitment portal and ESS use; the caller is the NIK of the token.
 */
class RecruitDevSysProcessController extends RecruitDevSysBaseController
{
    /** Default order of the steps when the candidate's recruitment template has none. */
    private const STEPS = ['screening', 'interview', 'technical_test', 'psychotest', 'document_administration', 'offering', 'mcu', 'onboarding'];

    /* ===================== Employee Request (PTK) ===================== */

    /** GET rds/ptk: every PTK with position, organization, location, approval count, recruiter and job vacancy. */
    public function ptk(Request $request): void
    {
        $this->respond(fn (): array => ['message' => 'OK', 'data' => $this->ptkQuery()->get()->all()]);
    }

    /** PUT rds/ptk: {kode, tanggal_dibutuhkan?, jumlah_kebutuhan?} while the PTK still waits for approval. Changes are logged in trn_talent_request_history. */
    public function ptkUpdate(Request $request): void
    {
        $this->respond(function () use ($request): array {
            $input = $request->all();
            $ptk = $this->ptkRow($this->required($input, 'kode', 'No PTK'));
            if ($ptk->status !== 'waiting') {
                throw new HttpException(409, 'Only a PTK that is waiting for approval can be changed');
            }
            $nik = $this->actor($request);
            $changes = [];
            if (array_key_exists('tanggal_dibutuhkan', $input)) {
                $date = $this->date($input['tanggal_dibutuhkan'], 'tanggal_dibutuhkan');
                if ($date === null) {
                    throw ValidationException::withMessages(['tanggal_dibutuhkan' => 'Needed date is required']);
                }
                $changes['tanggal_dibutuhkan'] = $date;
            }
            if (array_key_exists('jumlah_kebutuhan', $input)) {
                $count = $this->str($input['jumlah_kebutuhan']);
                if (!ctype_digit($count) || (int) $count < 1) {
                    throw ValidationException::withMessages(['jumlah_kebutuhan' => 'Headcount must be at least 1']);
                }
                $changes['jumlah_kebutuhan'] = (int) $count;
            }
            $this->ptkChange($ptk->kode, $changes, $nik);

            return ['message' => 'PTK ' . $ptk->kode . ' updated'];
        });
    }

    /** PATCH rds/ptk/approve: {kode}. The caller approves as one of the PTK's approvers. */
    public function ptkApprove(Request $request): void
    {
        $this->respond(function () use ($request): array {
            $ptk = $this->ptkRow($this->required($request->all(), 'kode', 'No PTK'));
            if ($ptk->status !== 'waiting') {
                throw new HttpException(409, 'This PTK is not waiting for approval');
            }
            $nik = $this->actor($request);
            $row = $this->q('rec', 'trn_talent_request_approver')->where('kode_talent_request', $ptk->kode)->where('nik', $nik)->whereNull('approved_at');
            if (!(clone $row)->exists()) {
                throw new HttpException(403, 'You are not a pending approver of this PTK');
            }
            $now = $this->now();
            $row->update(['approved_at' => $now, 'updated_at' => $now, 'updated_by' => $nik]);

            return ['message' => 'PTK ' . $ptk->kode . ' approved'];
        });
    }

    /** PATCH rds/ptk/reject: {kode, catatan?}. A pending approver rejects: the PTK is closed as rejected (canceled_at by the approver). */
    public function ptkReject(Request $request): void
    {
        $this->respond(function () use ($request): array {
            $input = $request->all();
            $ptk = $this->ptkRow($this->required($input, 'kode', 'No PTK'));
            if ($ptk->status !== 'waiting') {
                throw new HttpException(409, 'This PTK is not waiting for approval');
            }
            $nik = $this->actor($request);
            if (!$this->q('rec', 'trn_talent_request_approver')->where('kode_talent_request', $ptk->kode)->where('nik', $nik)->whereNull('approved_at')->exists()) {
                throw new HttpException(403, 'You are not a pending approver of this PTK');
            }
            $this->ptkCancel($ptk->kode, $nik, $this->str($input['catatan'] ?? null));

            return ['message' => 'PTK ' . $ptk->kode . ' rejected'];
        });
    }

    /** PATCH rds/ptk/cancel: {kode, catatan?}. Refused once candidates are in process for it. */
    public function ptkCancelRequest(Request $request): void
    {
        $this->respond(function () use ($request): array {
            $input = $request->all();
            $ptk = $this->ptkRow($this->required($input, 'kode', 'No PTK'));
            if (in_array($ptk->status, ['cancelled', 'rejected', 'closed'], true)) {
                throw new HttpException(409, 'This PTK is already ' . $ptk->status);
            }
            if ($this->q('rec', 'trn_candidate')->where('kode_talent_request', $ptk->kode)->where('status_rekrutmen', 'in_process')->exists()) {
                throw new HttpException(409, 'Candidates are still in process for this PTK');
            }
            $this->ptkCancel($ptk->kode, $this->actor($request), $this->str($input['catatan'] ?? null));

            return ['message' => 'PTK ' . $ptk->kode . ' cancelled'];
        });
    }

    /** PATCH rds/ptk/recruiter: {kode, nik}. Assigns (or changes) the recruiter: the job vacancy row of the PTK. */
    public function ptkRecruiter(Request $request): void
    {
        $this->respond(function () use ($request): array {
            $input = $request->all();
            $ptk = $this->ptkRow($this->required($input, 'kode', 'No PTK'));
            if (!in_array($ptk->status, ['approved', 'posted'], true)) {
                throw new HttpException(409, 'A recruiter can be assigned to an approved PTK only');
            }
            $recruiter = $this->required($input, 'nik', 'Recruiter');
            if (!$this->q('mst', 'mst_biodata')->where('nik', $recruiter)->exists()) {
                throw new HttpException(404, 'Recruiter not found');
            }
            $nik = $this->actor($request);
            $now = $this->now();
            $query = $this->q('rec', 'trn_job_vacancy')->where('kode_talent_request', $ptk->kode);
            if ((clone $query)->exists()) {
                $query->update(['nik_recruiter' => $recruiter, 'assigned_at' => $now, 'assigned_by' => $nik, 'updated_at' => $now, 'updated_by' => $nik]);
            } else {
                $this->q('rec', 'trn_job_vacancy')->insert(['kode_talent_request' => $ptk->kode, 'nik_recruiter' => $recruiter, 'assigned_at' => $now, 'assigned_by' => $nik,
                    'kode_perusahaan' => $ptk->kode_perusahaan, 'created_at' => $now, 'created_by' => $nik, 'updated_at' => $now, 'updated_by' => $nik]);
            }

            return ['message' => 'Recruiter assigned to ' . $ptk->kode];
        });
    }

    /** PATCH rds/ptk/post: {kode}. Posts the job vacancy of an approved PTK that has a recruiter (job_id JOB-nnnn, open until the needed date). */
    public function ptkPost(Request $request): void
    {
        $this->respond(function () use ($request): array {
            $ptk = $this->ptkRow($this->required($request->all(), 'kode', 'No PTK'));
            if ($ptk->status !== 'approved') {
                throw new HttpException(409, 'Only an approved PTK that is not posted yet can be posted');
            }
            $vacancy = $this->q('rec', 'trn_job_vacancy')->where('kode_talent_request', $ptk->kode)->first();
            if (!$vacancy) {
                throw new HttpException(409, 'Assign a recruiter first');
            }
            $nik = $this->actor($request);
            $now = $this->now();
            $jobId = $vacancy->job_id ?: $this->nextCode('rec', 'trn_job_vacancy', 'job_id', 'JOB-', 4);
            $this->q('rec', 'trn_job_vacancy')->where('id', $vacancy->id)->update([
                'job_id' => $jobId, 'posted_at' => $now, 'tanggal_aktif' => $vacancy->tanggal_aktif ?: substr($now, 0, 10),
                'tanggal_nonaktif' => $vacancy->tanggal_nonaktif ?: $ptk->tanggal_dibutuhkan, 'updated_at' => $now, 'updated_by' => $nik,
            ]);

            return ['message' => 'Job vacancy ' . $jobId . ' posted', 'data' => ['job_id' => $jobId]];
        });
    }

    /* ===================== Job Vacancy ===================== */

    /** GET rds/job_vacancy: posted vacancies with their PTK, recruiter and candidate counts. */
    public function vacancies(Request $request): void
    {
        $this->respond(function (): array {
            $ptk = $this->ptkQuery();
            $rows = DB::query()->fromSub($ptk, 'p')->whereNotNull('p.posted_at')
                ->selectRaw('p.*, (select count(*) from ' . $this->t('rec', 'trn_applied_candidate') . ' a where a.kode_talent_request = p.kode) as jumlah_pelamar')
                ->selectRaw('(select count(*) from ' . $this->t('rec', 'trn_candidate') . ' c where c.kode_talent_request = p.kode and c.status_rekrutmen = \'in_process\') as jumlah_proses')
                ->orderByDesc('p.posted_at')->get()->all();

            return ['message' => 'OK', 'data' => $rows];
        });
    }

    /** PUT rds/job_vacancy: {id, nik_recruiter?, tanggal_aktif?, tanggal_nonaktif?}. */
    public function vacancyUpdate(Request $request): void
    {
        $this->respond(function () use ($request): array {
            $input = $request->all();
            $id = $this->required($input, 'id', 'Vacancy');
            $query = $this->q('rec', 'trn_job_vacancy')->where('id', $id);
            if (!(clone $query)->exists()) {
                throw new HttpException(404, 'Job vacancy not found');
            }
            $row = [];
            if (array_key_exists('nik_recruiter', $input)) {
                $recruiter = $this->required($input, 'nik_recruiter', 'Recruiter');
                if (!$this->q('mst', 'mst_biodata')->where('nik', $recruiter)->exists()) {
                    throw new HttpException(404, 'Recruiter not found');
                }
                $row['nik_recruiter'] = $recruiter;
            }
            foreach (['tanggal_aktif', 'tanggal_nonaktif'] as $column) {
                if (array_key_exists($column, $input)) {
                    $row[$column] = $this->date($input[$column], $column);
                }
            }
            if (($row['tanggal_aktif'] ?? null) && ($row['tanggal_nonaktif'] ?? null) && $row['tanggal_aktif'] > $row['tanggal_nonaktif']) {
                throw ValidationException::withMessages(['tanggal_nonaktif' => 'The open period must end after it starts']);
            }
            $row['updated_at'] = $this->now();
            $row['updated_by'] = $this->actor($request);
            $query->update($row);

            return ['message' => 'Job vacancy updated'];
        });
    }

    /* ===================== Candidates ===================== */

    /** GET rds/candidate: applied candidates (with their process, personal data and pool) and manual talent-pool entries. */
    public function candidates(Request $request): void
    {
        $this->respond(function (): array {
            $rows = $this->candidateQuery()->orderByDesc('a.created_at')->get()->map(fn ($r) => (array) $r)->all();
            $linked = array_filter(array_column($rows, 'kode_talent_pool'));
            $pool = $this->q('rec', 'trn_talent_pool', 'p')
                ->whereNotIn('p.id', $linked ?: [''])
                ->orderByDesc('p.created_at')
                ->select('p.id as kode_talent_pool', 'p.nama', 'p.email', 'p.no_hp', 'p.no_identitas', 'p.tanggal_lahir', 'p.nama_jabatan_ptk', 'p.nama_organisasi_ptk',
                    'p.talent_request_id', 'p.active as pool_active', 'p.blacklisted_at', 'p.kode_alasan', 'p.created_at')
                ->get()->map(fn ($r) => ['sumber_baris' => 'pool'] + (array) $r)->all();

            return ['message' => 'OK', 'data' => array_merge($rows, $pool)];
        });
    }

    /** POST rds/candidate: manual input of an applicant {nama_depan, nama_belakang?, email, no_hp, kode_domisili, kode_sumber_kandidat?, kode_posisi?, kode_talent_request?, proses?}. proses=1 starts the process at once. */
    public function candidateStore(Request $request): void
    {
        $this->respond(function () use ($request): array {
            $input = $request->all();
            $nik = $this->actor($request);
            $row = $this->appliedValues($input, false);
            $now = $this->now();
            $kode = $this->nextCode('rec', 'trn_applied_candidate', 'kode', 'ACAND', 4, Carbon::now()->format('Ym'));
            $row += ['kode' => $kode, 'status' => 'applied', 'aktif' => 1, 'created_at' => $now, 'created_by' => $nik, 'updated_at' => $now, 'updated_by' => $nik];
            $this->q('rec', 'trn_applied_candidate')->insert($row);
            $candidate = null;
            if (!empty($input['proses'])) {
                $candidate = $this->startProcess($kode, $nik);
            }

            return ['message' => 'Candidate ' . ($candidate ?? $kode) . ' saved', 'data' => ['kode' => $kode, 'kode_candidate' => $candidate]];
        });
    }

    /** PUT rds/candidate: {kode (applied candidate) | kode_talent_pool, ...} changes name, contact, source and position (and the process row when there is one). */
    public function candidateUpdate(Request $request): void
    {
        $this->respond(function () use ($request): array {
            $input = $request->all();
            $nik = $this->actor($request);
            $now = $this->now();
            $kode = $this->str($input['kode'] ?? null);
            if ($kode === '') {
                $poolId = $this->required($input, 'kode_talent_pool', 'Candidate');
                $values = $this->appliedValues($input, true);
                $pool = [];
                if (isset($values['nama_depan'])) {
                    $pool['nama'] = trim($values['nama_depan'] . ' ' . ($values['nama_belakang'] ?? ''));
                }
                foreach (['email' => 'email', 'no_hp' => 'no_hp'] as $from => $to) {
                    if (array_key_exists($from, $values)) {
                        $pool[$to] = $values[$from];
                    }
                }
                $updated = $this->q('rec', 'trn_talent_pool')->where('id', $poolId)->update($pool + ['updated_at' => $now, 'updated_by' => $nik]);
                if (!$updated) {
                    throw new HttpException(404, 'Candidate not found');
                }

                return ['message' => 'Candidate updated'];
            }
            if (!$this->q('rec', 'trn_applied_candidate')->where('kode', $kode)->exists()) {
                throw new HttpException(404, 'Candidate not found');
            }
            $values = $this->appliedValues($input, true);
            $this->q('rec', 'trn_applied_candidate')->where('kode', $kode)->update($values + ['updated_at' => $now, 'updated_by' => $nik]);
            $process = array_intersect_key($values, array_flip(['nama_depan', 'nama_belakang', 'email', 'no_hp', 'kode_sumber_kandidat', 'kode_posisi']));
            if ($process) {
                $this->q('rec', 'trn_candidate')->where('kode_applied_candidate', $kode)->update($process + ['updated_at' => $now, 'updated_by' => $nik]);
            }
            $institusi = $this->str($input['kode_institusi_pendidikan'] ?? null);
            if ($institusi !== '') {
                $candidate = $this->q('rec', 'trn_candidate')->where('kode_applied_candidate', $kode)->value('kode');
                if ($candidate && $this->q('rec', 'trn_candidate_detail')->where('kode_candidate', $candidate)->exists()) {
                    $this->q('rec', 'trn_candidate_detail')->where('kode_candidate', $candidate)->update(['kode_institusi_pendidikan' => $institusi, 'updated_at' => $now, 'updated_by' => $nik]);
                }
            }

            return ['message' => 'Candidate updated'];
        });
    }

    /** DELETE rds/candidate: {kode}. Only an applicant that never entered the process or the pool. */
    public function candidateDestroy(Request $request): void
    {
        $this->respond(function () use ($request): array {
            $kode = $this->required($request->all(), 'kode', 'Candidate');
            $row = $this->q('rec', 'trn_applied_candidate')->where('kode', $kode)->first();
            if (!$row) {
                throw new HttpException(404, 'Candidate not found');
            }
            if ($row->kode_talent_pool || $this->q('rec', 'trn_candidate')->where('kode_applied_candidate', $kode)->exists()) {
                throw new HttpException(409, 'This candidate is already in the process or the pool and cannot be deleted');
            }
            $this->q('rec', 'trn_applied_candidate')->where('kode', $kode)->delete();

            return ['message' => 'Candidate deleted'];
        });
    }

    /** PUT rds/candidate/personal: {kode_candidate, ...trn_candidate_detail columns}. Personal data of a candidate in process. */
    public function candidatePersonal(Request $request): void
    {
        $this->respond(function () use ($request): array {
            $input = $request->all();
            $kode = $this->required($input, 'kode_candidate', 'Candidate');
            if (!$this->q('rec', 'trn_candidate')->where('kode', $kode)->exists()) {
                throw new HttpException(409, 'Personal data can be kept only for a candidate in the recruitment process');
            }
            $nik = $this->actor($request);
            $now = $this->now();
            $rules = ['jenis_kelamin' => 'e', 'kewarganegaraan' => 20, 'tempat_lahir' => 20, 'tanggal_lahir' => 'date', 'kode_status_pernikahan' => 20, 'kode_agama' => 20,
                'alamat_saat_ini' => 0, 'no_identitas' => 30, 'media_sosial' => 255, 'tinggi_badan' => 'n', 'berat_badan' => 'n'];
            $detail = [];
            foreach ($rules as $column => $rule) {
                if (!array_key_exists($column, $input)) {
                    continue;
                }
                $value = $this->str($input[$column]);
                if ($value === '') {
                    $detail[$column] = null;
                } elseif ($rule === 'e') {
                    if (!in_array($value, ['L', 'P'], true)) {
                        throw ValidationException::withMessages([$column => 'Sex must be L or P']);
                    }
                    $detail[$column] = $value;
                } elseif ($rule === 'date') {
                    $detail[$column] = $this->date($value, $column);
                } elseif ($rule === 'n') {
                    if (!is_numeric($value)) {
                        throw ValidationException::withMessages([$column => "$column must be a number"]);
                    }
                    $detail[$column] = (float) $value;
                } else {
                    if ($rule > 0 && mb_strlen($value) > $rule) {
                        throw ValidationException::withMessages([$column => "$column may not be longer than $rule characters"]);
                    }
                    $detail[$column] = $value;
                }
            }
            $query = $this->q('rec', 'trn_candidate_detail')->where('kode_candidate', $kode);
            if ((clone $query)->exists()) {
                $query->update($detail + ['updated_at' => $now, 'updated_by' => $nik]);
            } else {
                $this->q('rec', 'trn_candidate_detail')->insert($detail + ['kode_candidate' => $kode, 'created_at' => $now, 'created_by' => $nik, 'updated_at' => $now, 'updated_by' => $nik]);
            }
            $main = $this->appliedValues($input, true);
            $main = array_intersect_key($main, array_flip(['nama_depan', 'nama_belakang', 'email', 'no_hp']));
            if (array_key_exists('tahun_pengalaman', $input)) {
                $years = $this->str($input['tahun_pengalaman']);
                if ($years !== '' && !is_numeric($years)) {
                    throw ValidationException::withMessages(['tahun_pengalaman' => 'Experience must be a number of years']);
                }
                $main['tahun_pengalaman'] = $years === '' ? null : (float) $years;
            }
            if ($main) {
                $this->q('rec', 'trn_candidate')->where('kode', $kode)->update($main + ['updated_at' => $now, 'updated_by' => $nik]);
                $applied = $this->q('rec', 'trn_candidate')->where('kode', $kode)->value('kode_applied_candidate');
                $this->q('rec', 'trn_applied_candidate')->where('kode', $applied)->update($main + ['updated_at' => $now, 'updated_by' => $nik]);
            }

            return ['message' => 'Personal data updated'];
        });
    }

    /** PATCH rds/candidate/action: {kode | kode_talent_pool, aksi: shortlist|start|pool|blacklist, kode_alasan?}. */
    public function candidateAction(Request $request): void
    {
        $this->respond(function () use ($request): array {
            $input = $request->all();
            $action = $this->required($input, 'aksi', 'Action');
            $nik = $this->actor($request);
            $now = $this->now();
            $kode = $this->str($input['kode'] ?? null);
            if ($kode === '') {
                // a manual talent-pool entry: only blacklist / back to pool
                $poolId = $this->required($input, 'kode_talent_pool', 'Candidate');
                if (!in_array($action, ['pool', 'blacklist'], true)) {
                    throw new HttpException(409, 'A talent pool entry can only be kept in the pool or blacklisted');
                }
                $this->q('rec', 'trn_talent_pool')->where('id', $poolId)->update($action === 'blacklist'
                    ? ['blacklisted_at' => $now, 'blacklisted_by' => $nik, 'kode_alasan' => $this->str($input['kode_alasan'] ?? null) ?: null, 'updated_at' => $now, 'updated_by' => $nik]
                    : ['blacklisted_at' => null, 'blacklisted_by' => null, 'active' => 1, 'updated_at' => $now, 'updated_by' => $nik]);

                return ['message' => 'Candidate updated'];
            }
            $applied = $this->q('rec', 'trn_applied_candidate')->where('kode', $kode)->first();
            if (!$applied) {
                throw new HttpException(404, 'Candidate not found');
            }
            $inProcess = $this->q('rec', 'trn_candidate')->where('kode_applied_candidate', $kode)->where('status_rekrutmen', 'in_process')->exists();
            if ($action === 'shortlist') {
                if ($inProcess) {
                    throw new HttpException(409, 'This candidate is already in the recruitment process');
                }
                $this->q('rec', 'trn_applied_candidate')->where('kode', $kode)->update(['status' => 'shortlisted', 'updated_at' => $now, 'updated_by' => $nik]);

                return ['message' => 'Candidate shortlisted'];
            }
            if ($action === 'start') {
                $candidate = $this->startProcess($kode, $nik);

                return ['message' => 'Candidate ' . $candidate . ' moved to the recruitment process (screening)', 'data' => ['kode_candidate' => $candidate]];
            }
            if ($action === 'pool' || $action === 'blacklist') {
                if ($inProcess) {
                    throw new HttpException(409, 'This candidate is still in the recruitment process');
                }
                $poolId = $applied->kode_talent_pool;
                if (!$poolId || !$this->q('rec', 'trn_talent_pool')->where('id', $poolId)->exists()) {
                    $ptk = $applied->kode_talent_request ? $this->ptkQuery()->where('tr.kode', $applied->kode_talent_request)->first() : null;
                    $poolId = $this->nextCode('rec', 'trn_talent_pool', 'id', 'TP', 4, Carbon::now()->format('Ym'));
                    $this->q('rec', 'trn_talent_pool')->insert([
                        'id' => $poolId, 'nama_jabatan_ptk' => (string) ($ptk->nama_posisi ?? ''), 'nama_organisasi_ptk' => (string) ($ptk->nama_department ?? ''),
                        'talent_request_id' => $applied->kode_talent_request, 'nama' => trim($applied->nama_depan . ' ' . $applied->nama_belakang), 'email' => $applied->email,
                        'no_hp' => $applied->no_hp, 'tanggal_lahir' => $applied->tanggal_lahir, 'is_manual_input' => 0, 'active' => 1,
                        'created_at' => $now, 'created_by' => $nik, 'updated_at' => $now, 'updated_by' => $nik,
                    ]);
                    $this->q('rec', 'trn_applied_candidate')->where('kode', $kode)->update(['kode_talent_pool' => $poolId, 'updated_at' => $now, 'updated_by' => $nik]);
                }
                $this->q('rec', 'trn_talent_pool')->where('id', $poolId)->update($action === 'blacklist'
                    ? ['blacklisted_at' => $now, 'blacklisted_by' => $nik, 'kode_alasan' => $this->str($input['kode_alasan'] ?? null) ?: null, 'updated_at' => $now, 'updated_by' => $nik]
                    : ['blacklisted_at' => null, 'blacklisted_by' => null, 'active' => 1, 'updated_at' => $now, 'updated_by' => $nik]);

                return ['message' => $action === 'blacklist' ? 'Candidate blacklisted' : 'Candidate added to the talent pool'];
            }
            throw new HttpException(422, 'Unknown action ' . $action);
        });
    }

    /**
     * PATCH rds/candidate/stage: {kode_candidate, arah: next|back|fail, kode_alasan?, catatan?}. next records the current step as passed
     * and moves to the next step of the candidate's recruitment template; fail records it as failed and closes the process;
     * back returns to the previous step and removes its decision. Entering onboarding creates the draft onboarding row.
     */
    public function candidateStage(Request $request): void
    {
        $this->respond(function () use ($request): array {
            $input = $request->all();
            $kode = $this->required($input, 'kode_candidate', 'Candidate');
            $direction = $this->required($input, 'arah', 'Direction');
            $candidate = $this->q('rec', 'trn_candidate')->where('kode', $kode)->lockForUpdate()->first();
            if (!$candidate) {
                throw new HttpException(404, 'Candidate not found');
            }
            if ($candidate->status_rekrutmen !== 'in_process') {
                throw new HttpException(409, 'This candidate is not in process');
            }
            $steps = $this->stepsOf($candidate);
            $at = array_search($candidate->tahap, $steps, true);
            if ($at === false) {
                throw new HttpException(409, 'The current step ' . $candidate->tahap . ' is not in the recruitment template');
            }
            $nik = $this->actor($request);
            $now = $this->now();
            $reason = $this->str($input['kode_alasan'] ?? null) ?: null;
            $note = $this->str($input['catatan'] ?? null) ?: null;
            if ($direction === 'next' || $direction === 'fail') {
                if ($direction === 'next' && $at >= count($steps) - 1) {
                    throw new HttpException(409, 'This is the last step');
                }
                $result = $direction === 'next' ? 'passed' : 'failed';
                // one decision per step (unique kode_candidate + tahapan): a step decided again after a move back is overwritten
                $step = $this->q('rec', 'trn_candidate_step')->where('kode_candidate', $kode)->where('tahapan', $candidate->tahap);
                $decision = ['urutan' => $at + 1, 'hasil' => $result, 'kode_alasan' => $reason, 'catatan' => $note, 'diputuskan_by' => $nik, 'diputuskan_at' => $now, 'updated_at' => $now, 'updated_by' => $nik];
                if ((clone $step)->exists()) {
                    $step->update($decision);
                } else {
                    $this->q('rec', 'trn_candidate_step')->insert($decision + ['kode_candidate' => $kode, 'tahapan' => $candidate->tahap, 'created_at' => $now, 'created_by' => $nik]);
                }
                $to = $direction === 'next' ? $steps[$at + 1] : 'closed';
                $update = ['tahap' => $to, 'tahap_at' => $now, 'updated_at' => $now, 'updated_by' => $nik];
                if ($direction === 'fail') {
                    $update['status_rekrutmen'] = 'failed';
                    // a draft onboarding of a candidate who fails is closed as failed
                    $this->q('rec', 'trn_onboarding')->where('kode_candidate', $kode)->where('status', 'draft')
                        ->update(['status' => 'failed', 'kode_alasan' => $reason, 'catatan' => $note, 'closed_at' => $now, 'updated_at' => $now, 'updated_by' => $nik]);
                }
                $this->q('rec', 'trn_candidate')->where('kode', $kode)->update($update);
                $this->history($kode, $direction === 'next' ? 'step_passed' : 'step_failed', $candidate->tahap, $candidate->tahap, $to, $nik, $reason, $note);
                if ($to === 'onboarding' && !$this->q('rec', 'trn_onboarding')->where('kode_candidate', $kode)->whereIn('status', ['draft', 'posted'])->exists()) {
                    $this->q('rec', 'trn_onboarding')->insert(['kode_candidate' => $kode, 'id_offering' => $this->q('rec', 'trn_offering')->where('kode_candidate', $kode)->max('id'),
                        'status' => 'draft', 'tanggal_bergabung' => $candidate->tanggal_bergabung, 'kode_posisi' => $candidate->kode_posisi,
                        'kode_tingkat_jabatan' => $candidate->kode_tingkat_jabatan, 'kode_perusahaan' => $candidate->kode_perusahaan,
                        'created_at' => $now, 'created_by' => $nik, 'updated_at' => $now, 'updated_by' => $nik]);
                }

                return ['message' => $direction === 'next' ? 'Moved to ' . $to : 'Candidate failed the ' . $candidate->tahap . ' step'];
            }
            if ($direction === 'back') {
                if ($at === 0) {
                    throw new HttpException(409, 'This is the first step');
                }
                $to = $steps[$at - 1];
                // the step returned to is open again: its earlier decision is removed
                $this->q('rec', 'trn_candidate_step')->where('kode_candidate', $kode)->where('tahapan', $to)->delete();
                $this->q('rec', 'trn_candidate')->where('kode', $kode)->update(['tahap' => $to, 'tahap_at' => $now, 'updated_at' => $now, 'updated_by' => $nik]);
                $this->history($kode, 'step_back', $to, $candidate->tahap, $to, $nik, null, $note);

                return ['message' => 'Moved back to ' . $to];
            }
            throw new HttpException(422, 'Direction must be next, back or fail');
        });
    }

    /* ===================== C&B Approval ===================== */

    /** GET rds/cnb: the latest submitted, approved or returned C&B proposal of every candidate, with the proposed basic salary (I01). */
    public function cnb(Request $request): void
    {
        $this->respond(function (): array {
            $latest = $this->q('rec', 'trn_cnb_proposal')->where('status', '<>', 'draft')->groupBy('kode_candidate')->selectRaw('max(id) as id');
            $rows = $this->q('rec', 'trn_cnb_proposal', 'p')
                ->joinSub($latest, 'l', 'l.id', '=', 'p.id')
                ->join($this->t('rec', 'trn_candidate') . ' as c', 'c.kode', '=', 'p.kode_candidate')
                ->leftJoinSub($this->ptkQuery(), 'tr', 'tr.kode', '=', 'c.kode_talent_request')
                ->select('p.id', 'p.kode_candidate', 'p.versi', 'p.status', 'p.tanggal_berlaku', 'p.submitted_at', 'p.submitted_by', 'p.decided_at', 'p.decided_by',
                    'p.catatan_keputusan', 'p.jawaban_kandidat', 'c.nama_depan', 'c.nama_belakang', 'c.tanggal_bergabung', 'c.kode_talent_request', 'tr.nama_posisi')
                ->selectRaw('(select sum(i.jumlah) from ' . $this->t('rec', 'trn_cnb_proposal_item') . ' i where i.id_cnb_proposal = p.id and i.sisi = \'proposal\' and i.kode_komponen_gaji = \'I01\') as gaji_pokok')
                ->orderByDesc('p.id')->get()->all();

            return ['message' => 'OK', 'data' => $rows];
        });
    }

    /** PATCH rds/cnb/decide: {id, keputusan: approve|return, catatan?} on a submitted proposal. */
    public function cnbDecide(Request $request): void
    {
        $this->respond(function () use ($request): array {
            $input = $request->all();
            $id = $this->required($input, 'id', 'Proposal');
            $decision = $this->required($input, 'keputusan', 'Decision');
            if (!in_array($decision, ['approve', 'return'], true)) {
                throw ValidationException::withMessages(['keputusan' => 'Decision must be approve or return']);
            }
            $proposal = $this->q('rec', 'trn_cnb_proposal')->where('id', $id)->lockForUpdate()->first();
            if (!$proposal) {
                throw new HttpException(404, 'Proposal not found');
            }
            if ($proposal->status !== 'submitted') {
                throw new HttpException(409, 'This proposal is not waiting for approval');
            }
            $nik = $this->actor($request);
            $now = $this->now();
            $note = $this->str($input['catatan'] ?? null) ?: null;
            $this->q('rec', 'trn_cnb_proposal')->where('id', $id)->update(['status' => $decision === 'approve' ? 'approved' : 'revision_requested',
                'decided_at' => $now, 'decided_by' => $nik, 'catatan_keputusan' => $note, 'updated_at' => $now, 'updated_by' => $nik]);
            $this->q('rec', 'trn_cnb_proposal_history')->insert(['id_cnb_proposal' => $id, 'aksi' => $decision === 'approve' ? 'setujui' : 'minta_revisi',
                'catatan' => $note, 'nik' => $nik, 'created_at' => $now]);

            return ['message' => $decision === 'approve' ? 'C&B proposal approved' : 'C&B proposal returned for revision'];
        });
    }

    /* ===================== Onboarding ===================== */

    /** GET rds/onboarding: onboarding rows with the candidate name and PTK. */
    public function onboarding(Request $request): void
    {
        $this->respond(function (): array {
            $rows = $this->q('rec', 'trn_onboarding', 'o')
                ->join($this->t('rec', 'trn_candidate') . ' as c', 'c.kode', '=', 'o.kode_candidate')
                ->leftJoin($this->t('mst', 'mst_tipe_karyawan') . ' as tk', 'tk.kode', '=', 'o.kode_tipe_karyawan')
                ->select('o.*', 'c.nama_depan', 'c.nama_belakang', 'c.kode_talent_request', 'tk.nama as nama_tipe_karyawan')
                ->orderByDesc('o.id')->get()->all();

            return ['message' => 'OK', 'data' => $rows];
        });
    }

    /** PATCH rds/onboarding/accept: {id}. Marks a draft onboarding as posted (accepted) and completes the candidate's process. */
    public function onboardingAccept(Request $request): void
    {
        $this->respond(function () use ($request): array {
            $row = $this->onboardingRow($this->required($request->all(), 'id', 'Onboarding'));
            if ($row->status !== 'draft') {
                throw new HttpException(409, 'Only a draft onboarding can be accepted');
            }
            if (!$row->tanggal_bergabung) {
                throw new HttpException(409, 'The join date is not filled yet');
            }
            $nik = $this->actor($request);
            $now = $this->now();
            $this->q('rec', 'trn_onboarding')->where('id', $row->id)->update(['status' => 'posted', 'posted_at' => $now, 'updated_at' => $now, 'updated_by' => $nik]);
            $this->q('rec', 'trn_candidate')->where('kode', $row->kode_candidate)->update(['status_rekrutmen' => 'completed', 'updated_at' => $now, 'updated_by' => $nik]);
            $this->history($row->kode_candidate, 'onboarding_posted', 'onboarding', null, null, $nik, null, null);

            return ['message' => 'Onboarding accepted'];
        });
    }

    /** PATCH rds/onboarding/letter: {id}. Gives the onboarding its contract letter number (PKWT/YYYY/MM/nnnn) once; a second call raises the revision. */
    public function onboardingLetter(Request $request): void
    {
        $this->respond(function () use ($request): array {
            $row = $this->onboardingRow($this->required($request->all(), 'id', 'Onboarding'));
            if (in_array($row->status, ['failed', 'cancelled'], true)) {
                throw new HttpException(409, 'This onboarding is ' . $row->status);
            }
            $nik = $this->actor($request);
            $now = $this->now();
            $number = $row->nomor_surat;
            $update = ['tanggal_surat' => substr($now, 0, 10), 'updated_at' => $now, 'updated_by' => $nik];
            if (!$number) {
                $prefix = 'PKWT/' . Carbon::now()->format('Y/m') . '/';
                $number = $this->nextCode('rec', 'trn_onboarding', 'nomor_surat', $prefix, 4);
                $update['nomor_surat'] = $number;
                $update['revisi_surat'] = 0;
            } else {
                $update['revisi_surat'] = (int) $row->revisi_surat + 1;
            }
            $this->q('rec', 'trn_onboarding')->where('id', $row->id)->update($update);

            return ['message' => 'Contract ' . $number . ' generated', 'data' => ['nomor_surat' => $number]];
        });
    }

    /* ===================== helpers ===================== */

    /** PTKs with names and a derived status: waiting, approved, posted, closed, cancelled, rejected. */
    private function ptkQuery(): Builder
    {
        $approver = $this->t('rec', 'trn_talent_request_approver');

        return $this->q('rec', 'trn_talent_request', 'tr')
            ->leftJoin($this->t('mst', 'mst_struktur_organisasi_detail') . ' as sod', 'sod.id', '=', 'tr.id_struktur_organisasi_detail')
            ->leftJoin($this->t('trn', 'trn_posisi') . ' as tp', 'tp.id', '=', 'sod.id_trn_posisi')
            ->leftJoin($this->t('mst', 'mst_posisi') . ' as po', 'po.kode', '=', 'tp.kode_posisi')
            ->leftJoin($this->t('trn', 'trn_department') . ' as td', 'td.id', '=', 'tp.id_trn_department')
            ->leftJoin($this->t('mst', 'mst_department') . ' as de', 'de.kode', '=', 'td.kode_department')
            ->leftJoin($this->t('mst', 'mst_lokasi') . ' as lo', 'lo.kode', '=', 'td.kode_lokasi')
            ->leftJoin($this->t('mst', 'mst_tipe_karyawan') . ' as tk', 'tk.kode', '=', 'tr.kode_tipe_karyawan')
            ->leftJoin($this->t('rec', 'trn_job_vacancy') . ' as jv', 'jv.kode_talent_request', '=', 'tr.kode')
            ->leftJoin($this->t('mst', 'mst_biodata') . ' as rb', 'rb.nik', '=', 'jv.nik_recruiter')
            ->leftJoin($this->t('mst', 'mst_perusahaan') . ' as pe', 'pe.kode', '=', DB::raw('coalesce(jv.kode_perusahaan, tr.kode_perusahaan)'))
            ->select('tr.kode', 'tr.created_at', 'tr.created_by', 'tr.tanggal_dibutuhkan', 'tr.kategori_kebutuhan', 'tr.alasan_kebutuhan', 'tr.jumlah_kebutuhan',
                'tr.kode_tipe_karyawan', 'tk.nama as nama_tipe_karyawan', 'tr.kode_recruitment_template', 'tr.aktif', 'tr.canceled_at', 'tr.canceled_by', 'tr.closed_at',
                'tr.alasan_permohonan', 'tr.kode_perusahaan', 'pe.nama as nama_perusahaan',
                'tp.kode_posisi', DB::raw('coalesce(po.nama, sod.alias) as nama_posisi'), 'td.kode_department', 'de.nama as nama_department', 'td.kode_lokasi', 'lo.nama as nama_lokasi',
                'jv.id as id_job_vacancy', 'jv.job_id', 'jv.nik_recruiter', 'rb.nama as nama_recruiter', 'jv.posted_at', 'jv.tanggal_aktif', 'jv.tanggal_nonaktif')
            ->selectRaw("(select count(*) from $approver a where a.kode_talent_request = tr.kode) as jumlah_approver_total")
            ->selectRaw("(select count(*) from $approver a where a.kode_talent_request = tr.kode and a.approved_at is not null) as jumlah_approved")
            ->selectRaw("case when tr.canceled_at is not null and exists(select 1 from $approver a where a.kode_talent_request = tr.kode and a.nik = tr.canceled_by and a.approved_at is null) then 'rejected'
                when tr.canceled_at is not null or tr.aktif = 0 then 'cancelled'
                when tr.closed_at is not null then 'closed'
                when jv.posted_at is not null then 'posted'
                when (select count(*) from $approver a where a.kode_talent_request = tr.kode and a.approved_at is null) = 0 then 'approved'
                else 'waiting' end as status")
            ->orderByDesc('tr.created_at');
    }

    private function ptkRow(string $kode): object
    {
        $row = $this->ptkQuery()->where('tr.kode', $kode)->first();
        if (!$row) {
            throw new HttpException(404, 'PTK not found');
        }

        return $row;
    }

    /** @param array<string, mixed> $changes */
    private function ptkChange(string $kode, array $changes, string $nik): void
    {
        $old = $this->q('rec', 'trn_talent_request')->where('kode', $kode)->first();
        $now = $this->now();
        foreach ($changes as $column => $value) {
            if ((string) $old->$column === (string) $value) {
                unset($changes[$column]);
                continue;
            }
            $this->q('rec', 'trn_talent_request_history')->insert(['kode_talent_request' => $kode, 'kolom' => $column, 'dari' => $old->$column, 'ke' => $value, 'nik' => $nik, 'created_at' => $now]);
        }
        if ($changes) {
            $this->q('rec', 'trn_talent_request')->where('kode', $kode)->update($changes + ['updated_at' => $now, 'updated_by' => $nik]);
        }
    }

    private function ptkCancel(string $kode, string $nik, string $note): void
    {
        $now = $this->now();
        $this->q('rec', 'trn_talent_request')->where('kode', $kode)->update(['canceled_at' => $now, 'canceled_by' => $nik, 'catatan_cancel' => $note === '' ? null : $note,
            'updated_at' => $now, 'updated_by' => $nik]);
    }

    /** Applied candidates joined with their latest process row, personal data, pool entry and PTK. */
    private function candidateQuery(): Builder
    {
        $latest = $this->q('rec', 'trn_candidate')->groupBy('kode_applied_candidate')->selectRaw('kode_applied_candidate, max(kode) as kode');

        return $this->q('rec', 'trn_applied_candidate', 'a')
            ->leftJoinSub($latest, 'lc', 'lc.kode_applied_candidate', '=', 'a.kode')
            ->leftJoin($this->t('rec', 'trn_candidate') . ' as c', 'c.kode', '=', 'lc.kode')
            ->leftJoin($this->t('rec', 'trn_candidate_detail') . ' as d', 'd.kode_candidate', '=', 'c.kode')
            ->leftJoin($this->t('rec', 'trn_talent_pool') . ' as p', 'p.id', '=', 'a.kode_talent_pool')
            ->leftJoin($this->t('rec', 'mst_sumber_kandidat') . ' as s', 's.kode', '=', DB::raw('coalesce(c.kode_sumber_kandidat, a.kode_sumber_kandidat)'))
            ->leftJoin($this->t('mst', 'mst_institusi_pendidikan') . ' as ip', 'ip.kode', '=', 'd.kode_institusi_pendidikan')
            ->leftJoin($this->t('mst', 'mst_status_pernikahan') . ' as sp', 'sp.kode', '=', 'd.kode_status_pernikahan')
            ->leftJoin($this->t('mst', 'mst_agama') . ' as ag', 'ag.kode', '=', 'd.kode_agama')
            ->leftJoin($this->t('mst', 'mst_negara') . ' as ng', 'ng.kode', '=', 'd.kewarganegaraan')
            ->leftJoinSub($this->ptkQuery(), 'tr', 'tr.kode', '=', DB::raw('coalesce(c.kode_talent_request, a.kode_talent_request)'))
            ->leftJoin($this->t('mst', 'mst_posisi') . ' as po', 'po.kode', '=', DB::raw('coalesce(c.kode_posisi, a.kode_posisi)'))
            ->select('a.kode', 'c.kode as kode_candidate', 'a.kode_talent_request', 'a.nama_depan', 'a.nama_belakang', 'a.email', 'a.no_hp', 'a.tanggal_lahir as tanggal_lahir_lamaran',
                'a.kode_domisili', 'a.pendidikan_terakhir', 'a.tahun_pengalaman as tahun_pengalaman_lamaran', 'a.status as status_lamaran', 'a.kode_talent_pool', 'a.aktif', 'a.created_at',
                DB::raw('coalesce(c.kode_sumber_kandidat, a.kode_sumber_kandidat) as kode_sumber_kandidat'), 's.nama as nama_sumber_kandidat',
                DB::raw('coalesce(c.kode_posisi, a.kode_posisi) as kode_posisi'), DB::raw('coalesce(po.nama, tr.nama_posisi) as nama_posisi'), 'tr.nama_department',
                'c.status as status_kandidat', 'c.status_rekrutmen', 'c.tahap', 'c.tahap_at', 'c.tahun_pengalaman', 'c.tanggal_bergabung', 'c.updated_at as updated_at_kandidat',
                'p.active as pool_active', 'p.blacklisted_at',
                'd.jenis_kelamin', 'd.kewarganegaraan', 'ng.nama as nama_negara', 'd.tempat_lahir', 'd.tanggal_lahir', 'd.kode_status_pernikahan', 'sp.nama as nama_status_pernikahan',
                'd.kode_agama', 'ag.nama as nama_agama', 'd.alamat_saat_ini', 'd.no_identitas', 'd.media_sosial', 'd.tinggi_badan', 'd.berat_badan',
                'd.kode_institusi_pendidikan', 'ip.nama as nama_institusi_pendidikan', 'd.jenjang', 'd.updated_at as updated_at_detail');
    }

    /**
     * Columns of trn_applied_candidate from the input. Names follow the table. kode_domisili (province) is required by the
     * table (NOT NULL, foreign key to mst_provinsi).
     *
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    private function appliedValues(array $input, bool $partial): array
    {
        $rules = ['nama_depan' => [100, true], 'nama_belakang' => [100, false], 'email' => [100, true], 'no_hp' => [20, true],
            'kode_sumber_kandidat' => [10, false], 'kode_posisi' => [15, false], 'kode_talent_request' => [13, false], 'kode_domisili' => [20, true]];
        $out = [];
        foreach ($rules as $column => [$max, $required]) {
            if (!array_key_exists($column, $input)) {
                if ($required && !$partial) {
                    throw ValidationException::withMessages([$column => "$column is required"]);
                }
                continue;
            }
            $value = $this->str($input[$column]);
            if ($value === '' && $required) {
                throw ValidationException::withMessages([$column => "$column is required"]);
            }
            if (mb_strlen($value) > $max) {
                throw ValidationException::withMessages([$column => "$column may not be longer than $max characters"]);
            }
            $out[$column] = $value === '' ? null : $value;
        }
        if (isset($out['email']) && !filter_var($out['email'], FILTER_VALIDATE_EMAIL)) {
            throw ValidationException::withMessages(['email' => 'Email is not valid']);
        }
        if (!empty($out['kode_sumber_kandidat']) && !$this->q('rec', 'mst_sumber_kandidat')->where('kode', $out['kode_sumber_kandidat'])->exists()) {
            throw ValidationException::withMessages(['kode_sumber_kandidat' => 'Candidate source not found']);
        }
        if (!empty($out['kode_domisili']) && !$this->q('mst', 'mst_provinsi')->where('kode', $out['kode_domisili'])->exists()) {
            throw ValidationException::withMessages(['kode_domisili' => 'Domicile (province) not found']);
        }
        if (!empty($out['kode_talent_request']) && !$this->q('rec', 'trn_talent_request')->where('kode', $out['kode_talent_request'])->exists()) {
            throw ValidationException::withMessages(['kode_talent_request' => 'PTK not found']);
        }

        return $out;
    }

    /** Creates the process row (trn_candidate) of an applicant at the first step, and logs it. Returns the candidate code. */
    private function startProcess(string $applied, string $nik): string
    {
        $a = $this->q('rec', 'trn_applied_candidate')->where('kode', $applied)->first();
        if (!$a) {
            throw new HttpException(404, 'Candidate not found');
        }
        if ($this->q('rec', 'trn_candidate')->where('kode_applied_candidate', $applied)->where('status_rekrutmen', 'in_process')->exists()) {
            throw new HttpException(409, 'This candidate is already in the recruitment process');
        }
        $ptk = $a->kode_talent_request ? $this->q('rec', 'trn_talent_request')->where('kode', $a->kode_talent_request)->first() : null;
        $template = $ptk->kode_recruitment_template ?? null;
        if (!$template) {
            $template = $this->q('rec', 'mst_recruitment_template')->where('is_default', 1)->where('aktif', 1)->value('kode');
        }
        $first = $template ? $this->q('rec', 'mst_recruitment_template_step')->where('kode_template', $template)->orderBy('urutan')->value('tahapan') : null;
        $now = $this->now();
        $kode = $this->nextCode('rec', 'trn_candidate', 'kode', 'CAND', 4, Carbon::now()->format('Ym'));
        $this->q('rec', 'trn_candidate')->insert([
            'kode' => $kode, 'kode_applied_candidate' => $applied, 'sumber' => 'hris', 'kode_sumber_kandidat' => $a->kode_sumber_kandidat,
            'kode_talent_request' => $a->kode_talent_request, 'kode_perusahaan' => $ptk->kode_perusahaan ?? null, 'kode_recruitment_template' => $template,
            'nama_depan' => $a->nama_depan, 'nama_belakang' => $a->nama_belakang, 'no_hp' => $a->no_hp, 'email' => $a->email, 'kode_domisili' => $a->kode_domisili,
            'is_fresh_graduate' => $a->is_fresh_graduate, 'tahun_pengalaman' => $a->tahun_pengalaman, 'kode_posisi' => $a->kode_posisi, 'cv_url' => $a->cv_url,
            'status' => 'reviewed_by_hr', 'status_rekrutmen' => 'in_process', 'tahap' => $first ?: self::STEPS[0], 'tahap_at' => $now, 'active' => 1,
            'created_at' => $now, 'created_by' => $nik, 'updated_at' => $now, 'updated_by' => $nik,
        ]);
        $this->q('rec', 'trn_applied_candidate')->where('kode', $applied)->update(['status' => 'shortlisted', 'updated_at' => $now, 'updated_by' => $nik]);
        $this->history($kode, 'start_process', $first ?: self::STEPS[0], null, $first ?: self::STEPS[0], $nik, null, null);

        return $kode;
    }

    /** @return array<int, string> The steps of the candidate's recruitment template, or the default order. */
    private function stepsOf(object $candidate): array
    {
        $steps = $candidate->kode_recruitment_template
            ? $this->q('rec', 'mst_recruitment_template_step')->where('kode_template', $candidate->kode_recruitment_template)->orderBy('urutan')->pluck('tahapan')->all()
            : [];

        return $steps && in_array($candidate->tahap, $steps, true) ? array_values($steps) : self::STEPS;
    }

    private function history(string $kode, string $action, ?string $step, ?string $from, ?string $to, string $nik, ?string $reason, ?string $note): void
    {
        $this->q('rec', 'trn_candidate_history')->insert(['kode_candidate' => $kode, 'aksi' => $action, 'tahapan' => $step, 'dari' => $from, 'ke' => $to,
            'pelaku_tipe' => 'hr', 'nik' => $nik, 'kode_alasan' => $reason, 'catatan' => $note, 'created_at' => $this->now()]);
    }

    private function onboardingRow(string $id): object
    {
        $row = $this->q('rec', 'trn_onboarding')->where('id', $id)->lockForUpdate()->first();
        if (!$row) {
            throw new HttpException(404, 'Onboarding not found');
        }

        return $row;
    }
}
