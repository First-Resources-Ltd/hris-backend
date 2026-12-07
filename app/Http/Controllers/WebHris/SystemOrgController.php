<?php

namespace App\Http\Controllers\WebHris;

use App\Http\Controllers\BaseController;
use App\Models\DepartmentModel;
use App\Models\GroupTingkatJabatanModel;
use App\Models\GrupBisnisModel;
use App\Models\KotaBpjsMapModel;
use App\Models\KotaModel;
use App\Models\LokasiModel;
use App\Models\NegaraModel;
use App\Models\PerusahaanModel;
use App\Models\PosisiDetailModel;
use App\Models\PosisiModel;
use App\Models\ProvinsiModel;
use App\Models\SODetailModel;
use App\Models\TingkatJabatanModel;
use App\Models\TipeOrganisasiModel;
use App\Models\TrnDepartmentModel;
use App\Models\TrnPosisiModel;
use App\Models\UnitBisnisModel;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * New web-hris, System Manager + Organization Design screens.
 * GET system_org/{name}: every row of a master in one response (active and inactive), with the reference names and
 * the columns the older list endpoints leave out (department parent, job level group, position job level, company
 * initial, position by department with its location). Writes keep using the existing master endpoints, except the
 * job level group (mst_grup_tingkat_jabatan), which had none.
 */
class SystemOrgController extends BaseController
{
    /** name => method that returns the rows (a Collection of objects, or ['columns', 'rows'] for a compact list) */
    private const LISTS = [
        'kota' => 'kota_rows',
        'department' => 'department_rows',
        'tingkat_jabatan' => 'tingkat_jabatan_rows',
        'posisi' => 'posisi_rows',
        'perusahaan' => 'perusahaan_rows',
        'trn_posisi' => 'trn_posisi_rows',
        'jl_group' => 'jl_group_rows',
    ];

    public function list(Request $request, string $name): void
    {
        $method = self::LISTS[$name] ?? null;
        if ($method === null) {
            $this->jsonFalse(['message' => 'Unknown list ' . $name], 404);
            return;
        }

        $rows = $this->{$method}();
        if (is_array($rows)) {
            // compact list (kota): data = rows as arrays, columns = their field names
            $this->jsonTrue(['total_page' => 1, 'current_page' => 1, 'columns' => $rows['columns'], 'data' => $rows['rows']]);
            return;
        }
        $this->jsonTrue(['total_page' => 1, 'current_page' => 1, 'data' => $rows]);
    }

    private function table(Model $model): string
    {
        return $model->getTable();
    }

    /** created/updated columns of the alias, '0000-00-00' dates as null */
    private function audit(string $alias): array
    {
        return [
            DB::raw("NULLIF($alias.created_at, '0000-00-00 00:00:00') as created_at"),
            DB::raw("NULLIF($alias.updated_at, '0000-00-00 00:00:00') as updated_at"),
            "$alias.created_by",
            "$alias.updated_by",
        ];
    }

    /**
     * Every city (32k rows), with province, country and the BPJS TK location code. Reading them from the database
     * takes about 10 s, so the result is cached until one of the four tables changes (row count or last update).
     * Rows are sent as arrays in the order of "columns" to keep the response small.
     */
    private function kota_rows(): array
    {
        $tables = [new KotaModel(), new ProvinsiModel(), new NegaraModel(), new KotaBpjsMapModel()];
        $signature = implode('|', array_map(function (Model $model): string {
            /** @var ?object $row */
            $row = DB::table($this->table($model))->selectRaw('COUNT(*) as c, MAX(updated_at) as u, MAX(created_at) as cr')->first();
            return $row ? $row->c . '/' . $row->u . '/' . $row->cr : '';
        }, $tables));

        $columns = ['kode', 'nama', 'kode_provinsi', 'nama_provinsi', 'kode_negara', 'nama_negara', 'kode_lokasi_bpjs', 'aktif', 'created_at', 'updated_at'];

        $rows = Cache::remember('web_hris.system_org.kota.' . md5($signature), 86400, function () use ($columns): array {
            return DB::table($this->table(new KotaModel()) . ' as k')
                ->leftJoin($this->table(new ProvinsiModel()) . ' as p', 'p.kode', '=', 'k.kode_provinsi')
                ->leftJoin($this->table(new NegaraModel()) . ' as n', 'n.kode', '=', 'p.kode_negara')
                ->leftJoin($this->table(new KotaBpjsMapModel()) . ' as m', 'm.kode_kota', '=', 'k.kode')
                ->select([
                    'k.kode', 'k.nama', 'k.kode_provinsi', 'p.nama as nama_provinsi', 'p.kode_negara', 'n.nama as nama_negara',
                    'm.kode_lokasi as kode_lokasi_bpjs', 'k.aktif',
                    DB::raw("NULLIF(k.created_at, '0000-00-00 00:00:00') as created_at"),
                    DB::raw("NULLIF(k.updated_at, '0000-00-00 00:00:00') as updated_at"),
                ])
                ->orderBy('k.nama')->orderBy('k.kode')
                ->get()
                ->map(fn(object $row): array => array_map(fn(string $column): mixed => $row->{$column}, $columns))
                ->all();
        });

        return ['columns' => $columns, 'rows' => $rows];
    }

    /** Departments with organization type and parent. */
    private function department_rows(): Collection
    {
        return DB::table($this->table(new DepartmentModel()) . ' as d')
            ->leftJoin($this->table(new TipeOrganisasiModel()) . ' as t', 't.kode', '=', 'd.kode_tipe_organisasi')
            ->leftJoin($this->table(new DepartmentModel()) . ' as pd', 'pd.kode', '=', 'd.parent')
            ->select(array_merge([
                'd.kode', 'd.nama', 'd.kode_tipe_organisasi', 't.nama as nama_tipe_organisasi', 'd.parent',
                'pd.nama as nama_parent', 'd.aktif',
            ], $this->audit('d')))
            ->orderBy('d.nama')
            ->get();
    }

    /** Job levels with their job level group. */
    private function tingkat_jabatan_rows(): Collection
    {
        return DB::table($this->table(new TingkatJabatanModel()) . ' as tj')
            ->leftJoin($this->table(new GroupTingkatJabatanModel()) . ' as g', 'g.kode', '=', 'tj.kode_grup_tingkat_jabatan')
            ->select(array_merge([
                'tj.kode', 'tj.nama', 'tj.kode_grup_tingkat_jabatan', 'g.nama as nama_grup_tingkat_jabatan', 'tj.aktif',
            ], $this->audit('tj')))
            ->orderBy('tj.kode')
            ->get();
    }

    /** Positions with their job level range and the first job profile (mst_posisi_detail) row. */
    private function posisi_rows(): Collection
    {
        $rows = DB::table($this->table(new PosisiModel()) . ' as p')
            ->leftJoin($this->table(new TingkatJabatanModel()) . ' as a', 'a.kode', '=', 'p.kode_tingkat_jabatan_awal')
            ->leftJoin($this->table(new TingkatJabatanModel()) . ' as b', 'b.kode', '=', 'p.kode_tingkat_jabatan_akhir')
            ->select(array_merge([
                'p.kode', 'p.nama', 'p.kode_tingkat_jabatan_awal', 'a.nama as nama_tingkat_jabatan_awal',
                'p.kode_tingkat_jabatan_akhir', 'b.nama as nama_tingkat_jabatan_akhir', 'p.aktif',
            ], $this->audit('p')))
            ->orderBy('p.nama')
            ->get();

        /** @var Collection $details first detail row per position */
        $details = DB::table($this->table(new PosisiDetailModel()))
            ->select(['id', 'kode_posisi', 'main_desc', 'job_desc', 'job_req_general', 'job_req_core', 'job_req_managerial', 'job_req_teknikal', 'job_req_sertifikasi'])
            ->orderBy('id')
            ->get()->groupBy('kode_posisi')->map(fn(Collection $group): object => $group->first());

        return $rows->map(function (object $row) use ($details): object {
            $row->detail = $details->get($row->kode);
            return $row;
        });
    }

    /** Companies with business group, business unit and the initial (required by PUT perusahaan). */
    private function perusahaan_rows(): Collection
    {
        return DB::table($this->table(new PerusahaanModel()) . ' as c')
            ->leftJoin($this->table(new GrupBisnisModel()) . ' as g', 'g.kode', '=', 'c.kode_grup_bisnis')
            ->leftJoin($this->table(new UnitBisnisModel()) . ' as u', 'u.kode', '=', 'g.kode_unit_bisnis')
            ->select(array_merge([
                'c.kode', 'c.nama', 'c.inisial', 'c.kode_grup_bisnis', 'g.nama as nama_grup_bisnis', 'g.kode_unit_bisnis',
                'u.nama as nama_unit_bisnis', 'c.aktif',
            ], $this->audit('c')))
            ->orderBy('c.nama')
            ->get();
    }

    /** Positions per department-location (trn_posisi -> trn_department), with the ids the forms need. */
    private function trn_posisi_rows(): Collection
    {
        return DB::table($this->table(new TrnPosisiModel()) . ' as tp')
            ->leftJoin($this->table(new TrnDepartmentModel()) . ' as td', 'td.id', '=', 'tp.id_trn_department')
            ->leftJoin($this->table(new DepartmentModel()) . ' as d', 'd.kode', '=', 'td.kode_department')
            ->leftJoin($this->table(new LokasiModel()) . ' as l', 'l.kode', '=', 'td.kode_lokasi')
            ->leftJoin($this->table(new PosisiModel()) . ' as p', 'p.kode', '=', 'tp.kode_posisi')
            ->select(array_merge([
                'tp.id', 'tp.id_trn_department', 'td.kode_department', 'd.nama as nama_department', 'td.kode_lokasi',
                'l.nama as nama_lokasi', 'tp.kode_posisi', 'p.nama as nama_posisi',
            ], $this->audit('tp')))
            ->orderBy('tp.id')
            ->get();
    }

    /** Job level groups with the number of job levels in each. */
    private function jl_group_rows(): Collection
    {
        $count = DB::table($this->table(new TingkatJabatanModel()))
            ->select('kode_grup_tingkat_jabatan', DB::raw('COUNT(*) as n'))
            ->groupBy('kode_grup_tingkat_jabatan')
            ->pluck('n', 'kode_grup_tingkat_jabatan');

        return DB::table($this->table(new GroupTingkatJabatanModel()) . ' as g')
            ->select(array_merge(['g.kode', 'g.nama'], $this->audit('g')))
            ->orderBy('g.kode')
            ->get()
            ->map(function (object $row) use ($count): object {
                $row->jumlah_tingkat_jabatan = (int) ($count[$row->kode] ?? 0);
                return $row;
            });
    }

    /** POST system_org/jl_group {kode, nama} */
    public function insert_jl_group(Request $request): void
    {
        $kode = trim((string) $request->input('kode', ''));
        $nama = trim((string) $request->input('nama', ''));

        if ($kode === '' || $nama === '') {
            $this->jsonFalse(['message' => 'Kode and nama is required!']);
            return;
        }
        if (mb_strlen($kode) > 5 || mb_strlen($nama) > 100) {
            $this->jsonFalse(['message' => 'Kode is at most 5 characters and nama at most 100 characters']);
            return;
        }
        if (GroupTingkatJabatanModel::where('kode', $kode)->exists()) {
            $this->jsonFalse(['message' => 'Kode already exists!']);
            return;
        }

        $nik = $this->getNik($request->bearerToken());
        $now = Carbon::now()->format('Y-m-d H:i:s');

        $model = new GroupTingkatJabatanModel();
        $model->kode = $kode;
        $model->nama = $nama;
        $model->created_at = $now;
        $model->updated_at = $now;
        $model->created_by = $nik;
        $model->updated_by = $nik;
        $model->save();

        $this->jsonTrue(['message' => 'Job level group created successfully']);
    }

    /** PUT system_org/jl_group {kode, nama} */
    public function update_jl_group(Request $request): void
    {
        $kode = trim((string) $request->input('kode', ''));
        $nama = trim((string) $request->input('nama', ''));

        if ($kode === '' || $nama === '') {
            $this->jsonFalse(['message' => 'Kode and nama is required!']);
            return;
        }
        if (mb_strlen($nama) > 100) {
            $this->jsonFalse(['message' => 'Nama is at most 100 characters']);
            return;
        }

        /** @var ?GroupTingkatJabatanModel $model */
        $model = GroupTingkatJabatanModel::where('kode', $kode)->first();
        if (!$model) {
            $this->jsonFalse(['message' => 'Job level group not found']);
            return;
        }

        $model->nama = $nama;
        $model->updated_at = Carbon::now()->format('Y-m-d H:i:s');
        $model->updated_by = $this->getNik($request->bearerToken());
        $model->save();

        $this->jsonTrue(['message' => 'Job level group updated successfully']);
    }

    /** DELETE system_org/jl_group {kode}: only when no job level and no SO position uses it */
    public function delete_jl_group(Request $request): void
    {
        $kode = trim((string) $request->input('kode', ''));

        if ($kode === '') {
            $this->jsonFalse(['message' => 'Kode is required!']);
            return;
        }

        /** @var ?GroupTingkatJabatanModel $model */
        $model = GroupTingkatJabatanModel::where('kode', $kode)->first();
        if (!$model) {
            $this->jsonFalse(['message' => 'Job level group not found']);
            return;
        }

        $used = TingkatJabatanModel::where('kode_grup_tingkat_jabatan', $kode)->exists() ? 'mst_tingkat_jabatan'
            : (SODetailModel::where('kode_group_tingkat_jabatan', $kode)->exists() ? 'mst_struktur_organisasi_detail'
            : $this->used_by_foreign_key($model));
        if ($used) {
            $this->jsonFalse(['message' => 'Job level group is still used in ' . $used . ', it cannot be deleted']);
            return;
        }

        try {
            GroupTingkatJabatanModel::where('kode', $kode)->delete();
        } catch (Throwable $e) {
            Log::error($e);
            $this->jsonFalse(['message' => 'Failed to delete job level group']);
            return;
        }

        $this->jsonTrue(['message' => 'Job level group deleted successfully']);
    }

    /**
     * PUT system_org/tingkat_jabatan_group {kode, kode_grup_tingkat_jabatan}: puts a job level in a job level group, or
     * takes it out with an empty group. PUT tingkat_jabatan cannot clear the group: the empty value reaches the
     * foreign key as '' instead of NULL.
     */
    public function update_tingkat_jabatan_group(Request $request): void
    {
        $kode = trim((string) $request->input('kode', ''));
        $grup = trim((string) $request->input('kode_grup_tingkat_jabatan', ''));

        if ($kode === '') {
            $this->jsonFalse(['message' => 'Kode is required!']);
            return;
        }

        /** @var ?TingkatJabatanModel $model */
        $model = TingkatJabatanModel::where('kode', $kode)->first();
        if (!$model) {
            $this->jsonFalse(['message' => 'Tingkat jabatan not found']);
            return;
        }
        if ($grup !== '' && !GroupTingkatJabatanModel::where('kode', $grup)->exists()) {
            $this->jsonFalse(['message' => 'Job level group not found']);
            return;
        }

        $model->kode_grup_tingkat_jabatan = $grup === '' ? null : $grup;
        $model->updated_at = Carbon::now()->format('Y-m-d H:i:s');
        $model->updated_by = $this->getNik($request->bearerToken());
        $model->save();

        $this->jsonTrue(['message' => $grup === '' ? 'Job level removed from the group' : 'Job level added to the group']);
    }
}
