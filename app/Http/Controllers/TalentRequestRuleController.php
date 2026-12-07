<?php

namespace App\Http\Controllers;

use App\Models\PerusahaanModel;
use App\Models\TalentRequestRuleModel;
use App\Services\TalentRequestRuleInput;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

/**
 * The PTK rule of each company (talent_recruitment.mst_talent_request_rule), read by api-employee-self-service and
 * api-portal-recruitment when a PTK is created. One row per company; a company without a row uses the defaults in
 * TalentRequestRuleModel. The caller is the NIK from the token (request attribute), never from the body.
 */
class TalentRequestRuleController extends BaseController
{
    /** GET /talent_request_rule — every company with its rule (the defaults, is_default = true, when it has no row); ?kode_perusahaan= for one. */
    public function index(Request $request): void
    {
        $this->respond(function () use ($request): array {
            $kode = trim((string)$request->query('kode_perusahaan', ''));
            $rows = $this->rules($kode !== '' ? $kode : null);
            if ($kode !== '' && !$rows) throw new HttpException(404, 'Perusahaan not found');

            return ['message' => 'OK', 'data' => $kode !== '' ? $rows[0] : $rows];
        });
    }

    /** POST /talent_request_rule — {kode_perusahaan, jumlah_approver?, min_level_atas?, min_grup_requester?} for a company without a row (409 when it has one). */
    public function store(Request $request): void
    {
        $this->respond(function () use ($request): array {
            $kode = $this->kode($request);
            $settings = (new TalentRequestRuleInput)->validated($request->all(), false);
            $this->requireCompany($kode);
            if (TalentRequestRuleModel::find($kode)) throw new HttpException(409, 'This perusahaan already has a rule, use PUT to change it');

            $nik = $this->actor($request);
            // ParentModel in this repo ignores constructor attributes, so the columns are set one by one
            $row = new TalentRequestRuleModel();
            $row->kode_perusahaan = $kode;
            $row->jumlah_approver = $settings['jumlah_approver'] ?? TalentRequestRuleModel::DEFAULT_APPROVERS;
            $row->min_level_atas = $settings['min_level_atas'] ?? TalentRequestRuleModel::DEFAULT_LEVELS_ABOVE;
            $row->min_grup_requester = $settings['min_grup_requester'] ?? TalentRequestRuleModel::DEFAULT_REQUESTER_GROUP;
            $row->created_by = $nik;
            $row->updated_by = $nik;
            $row->save();

            return ['message' => 'Rule created successfully', 'data' => $this->rules($kode)[0]];
        });
    }

    /** PUT /talent_request_rule — {kode_perusahaan, jumlah_approver?, min_level_atas?, min_grup_requester?}: changes only the settings sent. */
    public function update(Request $request): void
    {
        $this->respond(function () use ($request): array {
            $kode = $this->kode($request);
            $settings = (new TalentRequestRuleInput)->validated($request->all(), true);
            $row = TalentRequestRuleModel::find($kode);
            if (!$row) throw new HttpException(404, 'This perusahaan has no rule yet, use POST to create it');

            foreach ($settings as $column => $value) $row->$column = $value;
            $row->updated_by = $this->actor($request);
            $row->save();

            return ['message' => 'Rule updated successfully', 'data' => $this->rules($kode)[0]];
        });
    }

    /** DELETE /talent_request_rule — {kode_perusahaan}: removes the row, the company goes back to the defaults. Existing PTKs keep their approvers. */
    public function destroy(Request $request): void
    {
        $this->respond(function () use ($request): array {
            $kode = $this->kode($request);
            $row = TalentRequestRuleModel::find($kode);
            if (!$row) throw new HttpException(404, 'This perusahaan has no rule');
            $row->delete();

            return ['message' => 'Rule deleted successfully, the defaults apply again', 'data' => $this->rules($kode)[0] ?? null];
        });
    }

    private function kode(Request $request): string
    {
        $kode = $request->input('kode_perusahaan');
        if (!is_string($kode) || trim($kode) === '') {
            throw ValidationException::withMessages(['kode_perusahaan' => 'kode_perusahaan is required']);
        }

        return trim($kode);
    }

    private function requireCompany(string $kode): void
    {
        if (!PerusahaanModel::where('kode', $kode)->exists()) throw new HttpException(404, 'Perusahaan not found');
    }

    private function actor(Request $request): string
    {
        $nik = (string)$request->attributes->get('nik', '');
        if ($nik === '') throw new HttpException(401, 'Authentication is required');

        return $nik;
    }

    /**
     * Companies with their rule, by kode: [{kode_perusahaan, nama, aktif, jumlah_approver, min_level_atas, min_grup_requester,
     * is_default}]. is_default = the company has no row and the values are the defaults.
     *
     * @return array<int, array<string, mixed>>
     */
    private function rules(?string $kode = null): array
    {
        $prefix = resolve('db_prefix');
        $query = DB::table($prefix . resolve('db_hr_master') . 'mst_perusahaan as p')
            ->leftJoin($prefix . resolve('db_talent_recruitment') . 'mst_talent_request_rule as r', 'r.kode_perusahaan', '=', 'p.kode')
            ->orderBy('p.kode')
            ->select('p.kode', 'p.nama', 'p.aktif', 'r.kode_perusahaan as rule_kode', 'r.jumlah_approver', 'r.min_level_atas', 'r.min_grup_requester');
        if ($kode !== null) $query->where('p.kode', $kode);

        return $query->get()->map(fn($row) => [
            'kode_perusahaan' => $row->kode,
            'nama' => $row->nama,
            'aktif' => (int)$row->aktif,
            'jumlah_approver' => (int)($row->jumlah_approver ?? TalentRequestRuleModel::DEFAULT_APPROVERS),
            'min_level_atas' => (int)($row->min_level_atas ?? TalentRequestRuleModel::DEFAULT_LEVELS_ABOVE),
            'min_grup_requester' => (string)($row->min_grup_requester ?? TalentRequestRuleModel::DEFAULT_REQUESTER_GROUP),
            'is_default' => $row->rule_kode === null,
        ])->all();
    }

    private function respond(callable $work): void
    {
        try {
            $payload = $work();
        } catch (ValidationException $e) {
            $this->jsonFalse(['message' => $e->getMessage(), 'errors' => $e->errors()], 422);

            return;
        } catch (HttpExceptionInterface $e) {
            $this->jsonFalse($e->getMessage(), $e->getStatusCode());

            return;
        }
        $this->jsonTrue($payload);
    }
}
