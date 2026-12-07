<?php

namespace App\Http\Controllers\WebHris;

use App\Http\Controllers\BaseController;
use Carbon\Carbon;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * New web-hris Payroll Management, Loan Administration and Reports screens (routes/web-hris/payroll.php).
 * Read endpoints that give the screens flat lists in one call, plus the few writes the existing payroll
 * endpoints do not have. Existing tables only.
 */
class PayrollWebController extends BaseController
{
    /** Full table name: 'pay', 'mst' (hr_master) or 'trn' (hr_transaksi) + table. */
    private function t(string $db, string $table): string
    {
        $names = ['pay' => 'db_payroll', 'mst' => 'db_hr_master', 'trn' => 'db_hr_transaksi'];

        return resolve('db_prefix') . resolve($names[$db]) . $table;
    }

    private function q(string $db, string $table, string $alias): Builder
    {
        return DB::table($this->t($db, $table) . ' as ' . $alias);
    }

    /** Unaliased table, for updates and deletes. */
    private function tb(string $db, string $table): Builder
    {
        return DB::table($this->t($db, $table));
    }

    private function actor(Request $request): string
    {
        return (string) ($request->attributes->get('nik') ?? $this->getNik($request->bearerToken()) ?? '');
    }

    /** First and last day of the months from..to (YYYY-MM); null when a value is not a month. */
    private function monthRange(mixed $from, mixed $to): ?array
    {
        $from = is_string($from) ? trim($from) : '';
        $to = is_string($to) && trim($to) !== '' ? trim($to) : $from;
        foreach ([$from, $to] as $month) {
            if (! preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $month)) {
                return null;
            }
        }

        return [$from . '-01', Carbon::parse($to . '-01')->endOfMonth()->format('Y-m-d')];
    }

    /**
     * GET web_hris/payroll/runs?from=YYYY-MM&to=YYYY-MM&kind=salary|thr
     * Every generated salary (trn_gaji_final) or bonus/THR (trn_tunjangan) row of the months, with the organisation it
     * was calculated for and its component amounts, plus the salary component master the amounts refer to.
     */
    public function runs(Request $request): void
    {
        $range = $this->monthRange($request->input('from'), $request->input('to'));
        if ($range === null) {
            $this->jsonFalse(['message' => 'from and to must be months (YYYY-MM)']);
        }
        $thr = $request->input('kind') === 'thr';

        $head = $thr ? $this->q('pay', 'trn_tunjangan', 'g') : $this->q('pay', 'trn_gaji_final', 'g');
        $head->leftJoin($this->t('mst', 'mst_biodata') . ' as b', 'b.nik', '=', 'g.nik')
            ->leftJoin($this->t('trn', 'trn_detail_perusahaan') . ' as dp', 'dp.id', '=', 'g.id_detail_perusahaan')
            ->leftJoin($this->t('mst', 'mst_perusahaan') . ' as pr', 'pr.kode', '=', 'dp.kode_perusahaan')
            ->leftJoin($this->t('mst', 'mst_lokasi') . ' as lp', 'lp.kode', '=', 'dp.kode_lokasi')
            ->leftJoin($this->t('trn', 'trn_posisi') . ' as tp', 'tp.id', '=', 'g.id_trn_posisi')
            ->leftJoin($this->t('mst', 'mst_posisi') . ' as po', 'po.kode', '=', 'tp.kode_posisi')
            ->leftJoin($this->t('trn', 'trn_department') . ' as td', 'td.id', '=', 'tp.id_trn_department')
            ->leftJoin($this->t('mst', 'mst_department') . ' as dep', 'dep.kode', '=', 'td.kode_department')
            ->leftJoin($this->t('mst', 'mst_lokasi') . ' as lf', 'lf.kode', '=', 'td.kode_lokasi')
            ->leftJoin($this->t('mst', 'mst_tingkat_jabatan') . ' as tj', 'tj.kode', '=', 'g.kode_tingkat_jabatan')
            ->leftJoin($this->t('mst', 'mst_tipe_karyawan') . ' as tk', 'tk.kode', '=', 'g.kode_tipe_karyawan')
            ->whereBetween('g.tanggal_periode', $range)
            ->select([
                'g.id', 'g.nik', 'b.nama', 'g.tanggal_posting', 'g.tanggal_periode', 'g.tanggal_bergabung', 'g.tanggal_resign',
                'dp.kode_perusahaan', 'pr.nama as nama_perusahaan', 'pr.kode_grup_bisnis', 'dp.kode_lokasi as kode_lokasi_payroll', 'lp.nama as nama_lokasi_payroll',
                'lp.kode_lokasi_grup', 'tp.kode_posisi', 'po.nama as nama_posisi', 'td.kode_department', 'dep.nama as nama_department',
                'td.kode_lokasi as kode_lokasi_fisik', 'lf.nama as nama_lokasi_fisik', 'g.kode_tingkat_jabatan', 'tj.nama as nama_tingkat_jabatan',
                'g.kode_tipe_karyawan', 'tk.nama as nama_tipe_karyawan', 'g.total_income', 'g.total_deduction', 'g.total_thp',
            ])
            ->orderBy('g.tanggal_periode')->orderBy('g.nik');

        if ($thr) {
            $head->leftJoin($this->t('pay', 'mst_grup_tunjangan') . ' as gt', 'gt.id', '=', 'g.id_grup_tunjangan')
                ->addSelect(['g.id_grup_tunjangan', 'gt.nama as nama_grup_tunjangan']);
        } else {
            $head->addSelect(['g.total_thp_upah', 'g.total_thp_non_upah', 'g.total_thp_ik', 'g.total_non_thp'])
                ->selectSub($this->q('pay', 'trn_payment_final', 'pf')->selectRaw('MAX(pf.tanggal_payment)')
                    ->whereColumn('pf.nik', 'g.nik')->whereColumn('pf.tanggal_periode', 'g.tanggal_periode'), 'tanggal_payment');
        }
        //# PTKP and KPP in force on the period date
        $head->selectSub($this->q('pay', 'trn_ptkp', 'pt')->select('pt.kode_tipe_ptkp')->whereColumn('pt.nik', 'g.nik')
            ->whereColumn('pt.tanggal_awal', '<=', 'g.tanggal_periode')->orderByDesc('pt.tanggal_awal')->limit(1), 'kode_ptkp')
            ->selectSub($this->q('pay', 'trn_kpp', 'kp')->select('kp.kode_kpp')->whereColumn('kp.nik', 'g.nik')
                ->whereColumn('kp.tanggal_awal', '<=', 'g.tanggal_periode')->orderByDesc('kp.tanggal_awal')->limit(1), 'kode_kpp');

        $rows = $head->get();

        $detail = $thr
            ? $this->q('pay', 'trn_tunjangan_detail', 'd')->join($this->t('pay', 'trn_tunjangan') . ' as g', 'g.id', '=', 'd.id_trn_tunjangan')
                ->select(['d.id_trn_tunjangan as id_head', 'd.kode_komponen_gaji', 'd.upah', 'd.tanggal_pembayaran'])
            : $this->q('pay', 'trn_gaji_final_detail', 'd')->join($this->t('pay', 'trn_gaji_final') . ' as g', 'g.id', '=', 'd.id_trn_gaji')
                ->select(['d.id_trn_gaji as id_head', 'd.kode_komponen_gaji', 'd.upah', 'd.tanggal_bayar as tanggal_pembayaran']);
        $items = $detail->whereBetween('g.tanggal_periode', $range)->get()->groupBy('id_head');

        $data = $rows->map(function (object $row) use ($items, $thr): array {
            $out = (array) $row;
            $list = $items->get($row->id, collect());
            $out['items'] = $list->map(fn (object $i): array => [$i->kode_komponen_gaji, (float) $i->upah])->values()->all();
            if ($thr) {
                $paid = $list->pluck('tanggal_pembayaran')->filter()->max();
                $out['tanggal_payment'] = $paid;
            }

            return $out;
        })->values();

        $komponen = $this->q('pay', 'mst_komponen_gaji', 'k')
            ->select(['k.kode', 'k.nama', 'k.iod', 'k.tipe_pembayaran', 'k.type', 'k.kode_grup_komponen_gaji', 'k.take_home_pay'])->get();

        $this->jsonTrue(['data' => $data, 'komponen' => $komponen]);
    }

    /** GET web_hris/payroll/loans: every loan (trn_pinjaman) as one flat row with its status. */
    public function loans(Request $request): void
    {
        $rows = $this->q('pay', 'trn_pinjaman', 'p')
            ->leftJoin($this->t('mst', 'mst_biodata') . ' as b', 'b.nik', '=', 'p.nik')
            ->leftJoin($this->t('pay', 'mst_tipe_pinjaman') . ' as tp', 'tp.kode', '=', 'p.kode_tipe_pinjaman')
            ->select([
                'p.id', 'p.nomor_pinjaman', 'p.nik', 'b.nama', 'p.kode_tipe_pinjaman', 'tp.nama as nama_tipe_pinjaman', 'p.harga', 'p.max_amount', 'p.tenor',
                'p.tanggal_diserahkan', 'p.tanggal_efektif', 'p.approved_at', 'p.approved_by', 'p.rejected_at', 'p.rejected_by', 'p.rejected_reason',
                'p.tanggal_eliminasi', 'p.eliminated_at', 'p.eliminated_reason', 'p.canceled_at', 'p.canceled_reason',
                'p.created_at', 'p.created_by', 'p.updated_at', 'p.updated_by',
            ])
            ->selectSub($this->q('pay', 'trn_pinjaman_detail', 'pd')->selectRaw('COALESCE(SUM(pd.harga), 0)')->whereColumn('pd.id_trn_pinjaman', 'p.id')
                ->whereNotNull('pd.tanggal_bayar'), 'paid')
            ->orderByDesc('p.id')->get()
            ->map(function (object $row): array {
                $out = (array) $row;
                $out['status'] = isset($row->canceled_at) ? 'Canceled'
                    : (isset($row->eliminated_at) ? 'Eliminated'
                        : (isset($row->approved_at) ? 'Approved' : (isset($row->rejected_at) ? 'Rejected' : 'Open')));

                return $out;
            });

        $this->jsonTrue(['data' => $rows]);
    }

    /**
     * GET web_hris/payroll/current_salary: per employee the salary template in force today and the latest amount of
     * every component of it (trn_komponen_gaji, effective today), with the basic salary picked out.
     */
    public function current_salary(Request $request): void
    {
        $today = Carbon::now()->format('Y-m-d');
        $templates = $this->q('pay', 'trn_template_gaji', 'tg')
            ->leftJoin($this->t('pay', 'mst_template_gaji') . ' as mt', 'mt.kode', '=', 'tg.kode_template_gaji')
            ->where('tg.tanggal_efektif', '<=', $today)
            ->select(['tg.id', 'tg.nik', 'tg.kode_template_gaji', 'mt.nama as nama_template_gaji', 'tg.tanggal_efektif'])
            ->orderBy('tg.tanggal_efektif')->orderBy('tg.id')->get()->keyBy('nik');

        $komponen = $this->q('pay', 'trn_komponen_gaji', 'kg')
            ->join($this->t('pay', 'mst_komponen_gaji') . ' as k', 'k.kode', '=', 'kg.kode_komponen_gaji')
            ->whereIn('kg.id_trn_template_gaji', $templates->pluck('id')->all())
            ->where('kg.tanggal_efektif', '<=', $today)
            ->select(['kg.id_trn_template_gaji', 'kg.kode_komponen_gaji', 'kg.upah', 'kg.tanggal_efektif', 'kg.nomor_surat', 'kg.id', 'k.nama', 'k.iod', 'k.type'])
            ->orderBy('kg.tanggal_efektif')->orderBy('kg.id')->get()->groupBy('id_trn_template_gaji');

        $data = $templates->values()->map(function (object $tpl) use ($komponen): array {
            //# latest row per component (rows are ordered by date, so the last one wins)
            $latest = $komponen->get($tpl->id, collect())->keyBy('kode_komponen_gaji');
            $basic = $latest->filter(fn (object $k): bool => $k->iod === 'Income' && preg_match('/basic salary|gaji pokok/i', (string) $k->nama) === 1);
            $last = $latest->sortBy('tanggal_efektif')->last();

            return [
                'nik' => $tpl->nik,
                'kode_template_gaji' => $tpl->kode_template_gaji,
                'nama_template_gaji' => $tpl->nama_template_gaji,
                'tanggal_efektif_template' => $tpl->tanggal_efektif,
                'basic' => (float) $basic->sum('upah'),
                'fixed_income' => (float) $latest->filter(fn (object $k): bool => $k->iod === 'Income')->sum('upah'),
                'last_nomor_surat' => $last->nomor_surat ?? null,
                'last_tanggal_efektif' => $last->tanggal_efektif ?? null,
                'komponen' => $latest->values()->map(fn (object $k): array => [$k->kode_komponen_gaji, $k->nama, $k->iod, (float) $k->upah])->all(),
            ];
        });

        $this->jsonTrue(['data' => $data]);
    }

    /** GET web_hris/payroll/jadwal_gaji: every salary by schedule (trn_jadwal_gaji) with its approval fields. */
    public function jadwal_gaji(Request $request): void
    {
        $rows = $this->q('pay', 'trn_jadwal_gaji', 'j')
            ->leftJoin($this->t('mst', 'mst_biodata') . ' as b', 'b.nik', '=', 'j.nik')
            ->leftJoin($this->t('pay', 'mst_komponen_gaji') . ' as k', 'k.kode', '=', 'j.kode_komponen_gaji')
            ->select(['j.*', 'b.nama as nama_lengkap', 'k.nama as nama_komponen_gaji'])
            ->orderByDesc('j.id')->get();

        $this->jsonTrue(['data' => $rows]);
    }

    /** PUT web_hris/payroll/jadwal_gaji: edit a salary by schedule that is not approved, rejected or eliminated yet. */
    public function update_jadwal_gaji(Request $request): void
    {
        $id = $request->input('id');
        $row = $this->q('pay', 'trn_jadwal_gaji', 'j')->where('j.id', $id)->first();
        if ($row === null) {
            $this->jsonFalse(['message' => 'Salary by schedule not found']);
        }
        if (isset($row->approved_at) || isset($row->rejected_at) || isset($row->eliminated_at)) {
            $this->jsonFalse(['message' => 'Only salary by schedule that is not approved, rejected or eliminated can be edited']);
        }

        $set = [];
        foreach (['nomor', 'kode_komponen_gaji', 'tanggal_awal', 'tanggal_akhir', 'interval_per_periode', 'upah_per_periode', 'deskripsi'] as $key) {
            if ($request->exists($key)) {
                $set[$key] = $request->input($key) === '' ? null : $request->input($key);
            }
        }
        foreach (['kode_komponen_gaji', 'tanggal_awal', 'tanggal_akhir', 'interval_per_periode', 'upah_per_periode'] as $key) {
            if (array_key_exists($key, $set) && $set[$key] === null) {
                $this->jsonFalse(['message' => str_replace('_', ' ', ucfirst($key)) . ' is required']);
            }
        }
        if (isset($set['kode_komponen_gaji']) && ! $this->q('pay', 'mst_komponen_gaji', 'k')->where('k.kode', $set['kode_komponen_gaji'])->exists()) {
            $this->jsonFalse(['message' => 'Salary component is not valid']);
        }
        foreach (['tanggal_awal', 'tanggal_akhir'] as $key) {
            if (isset($set[$key]) && ! preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $set[$key])) {
                $this->jsonFalse(['message' => str_replace('_', ' ', ucfirst($key)) . ' must be a date (YYYY-MM-DD)']);
            }
        }
        $awal = $set['tanggal_awal'] ?? $row->tanggal_awal;
        $akhir = $set['tanggal_akhir'] ?? $row->tanggal_akhir;
        if ($akhir < $awal) {
            $this->jsonFalse(['message' => 'End date must be on or after start date']);
        }
        foreach (['interval_per_periode', 'upah_per_periode'] as $key) {
            if (isset($set[$key]) && (! is_numeric($set[$key]) || (float) $set[$key] <= 0)) {
                $this->jsonFalse(['message' => str_replace('_', ' ', ucfirst($key)) . ' must be more than 0']);
            }
        }

        $set['updated_at'] = Carbon::now()->format('Y-m-d H:i:s');
        $set['updated_by'] = $this->actor($request);
        $this->tb('pay', 'trn_jadwal_gaji')->where('id', $id)->update($set);

        $this->jsonTrue(['message' => 'Salary by schedule updated successfully']);
    }

    /**
     * PUT web_hris/payroll/template_gaji_items {kode, komponen: [kode...], kode_perusahaan: '' | kode | [kode...]}
     * Sets the salary components of a template (mst_template_gaji_detail; existing rows keep their formula) and the
     * companies it belongs to (trn_template_gaji_perusahaan, one row per company; empty = all companies).
     * kode_perusahaan left out = companies unchanged.
     */
    public function template_gaji_items(Request $request): void
    {
        $kode = (string) $request->input('kode', '');
        if ($kode === '' || ! $this->q('pay', 'mst_template_gaji', 't')->where('t.kode', $kode)->exists()) {
            $this->jsonFalse(['message' => 'Salary template not found']);
        }
        $komponen = $request->input('komponen');
        if (! is_array($komponen)) {
            $this->jsonFalse(['message' => 'komponen must be a list of salary component codes']);
        }
        $komponen = array_values(array_unique(array_filter(array_map('strval', $komponen), fn (string $k): bool => $k !== '')));
        $known = $this->q('pay', 'mst_komponen_gaji', 'k')->whereIn('k.kode', $komponen)->pluck('k.kode')->all();
        if (count($known) !== count($komponen)) {
            $this->jsonFalse(['message' => 'Salary component is not valid: ' . implode(', ', array_diff($komponen, $known))]);
        }
        // null = leave the companies as they are; [] = all companies; otherwise the list of company codes
        $perusahaan = null;
        if ($request->exists('kode_perusahaan')) {
            $raw = $request->input('kode_perusahaan', '');
            $list = is_array($raw) ? $raw : explode(',', (string) $raw);
            $perusahaan = array_values(array_unique(array_filter(array_map(fn ($v): string => trim((string) $v), $list), fn (string $v): bool => $v !== '')));
            $knownCo = $this->q('mst', 'mst_perusahaan', 'p')->whereIn('p.kode', $perusahaan)->pluck('p.kode')->all();
            if (count($knownCo) !== count($perusahaan)) {
                $this->jsonFalse(['message' => 'Company is not valid: ' . implode(', ', array_diff($perusahaan, $knownCo))]);
            }
        }

        $nik = $this->actor($request);
        $now = Carbon::now()->format('Y-m-d H:i:s');
        try {
            DB::beginTransaction();
            $this->tb('pay', 'mst_template_gaji_detail')->where('kode_template_gaji', $kode)->whereNotIn('kode_komponen_gaji', $komponen)->delete();
            $have = $this->q('pay', 'mst_template_gaji_detail', 'd')->where('d.kode_template_gaji', $kode)->pluck('d.kode_komponen_gaji')->all();
            foreach (array_diff($komponen, $have) as $k) {
                DB::table($this->t('pay', 'mst_template_gaji_detail'))->insert([
                    'kode_template_gaji' => $kode, 'kode_komponen_gaji' => $k,
                    'created_at' => $now, 'updated_at' => $now, 'created_by' => $nik, 'updated_by' => $nik,
                ]);
            }
            if ($perusahaan !== null) {
                // remove the companies that are no longer ticked (all of them for "all companies"), add the new ones;
                // a company that stays keeps its row (and its is_default)
                $this->tb('pay', 'trn_template_gaji_perusahaan')->where('kode_template_gaji', $kode)
                    ->when($perusahaan !== [], fn (Builder $q): Builder => $q->whereNotIn('kode_perusahaan', $perusahaan))->delete();
                $haveCo = $this->q('pay', 'trn_template_gaji_perusahaan', 'tp')->where('tp.kode_template_gaji', $kode)->pluck('tp.kode_perusahaan')->all();
                foreach (array_diff($perusahaan, $haveCo) as $co) {
                    DB::table($this->t('pay', 'trn_template_gaji_perusahaan'))->insert([
                        'kode_perusahaan' => $co, 'kode_template_gaji' => $kode, 'is_default' => 0,
                        'created_at' => $now, 'updated_at' => $now, 'created_by' => $nik, 'updated_by' => $nik,
                    ]);
                }
            }
            DB::commit();
        } catch (Throwable $e) {
            DB::rollBack();
            Log::error($e);
            $this->jsonFalse(['message' => 'There is an error saving the salary template components']);
        }

        $this->jsonTrue(['message' => 'Salary template components saved']);
    }

    /** GET web_hris/payroll/template_gaji_items: component codes and company of every salary template. */
    public function template_gaji_items_list(Request $request): void
    {
        $detail = $this->q('pay', 'mst_template_gaji_detail', 'd')->orderBy('d.id')->get(['d.kode_template_gaji', 'd.kode_komponen_gaji'])->groupBy('kode_template_gaji');
        $company = $this->q('pay', 'trn_template_gaji_perusahaan', 'tp')
            ->leftJoin($this->t('mst', 'mst_perusahaan') . ' as p', 'p.kode', '=', 'tp.kode_perusahaan')
            ->orderBy('tp.id')->get(['tp.kode_template_gaji', 'tp.kode_perusahaan', 'p.nama as nama_perusahaan'])->groupBy('kode_template_gaji');
        $data = $this->q('pay', 'mst_template_gaji', 't')->orderBy('t.kode')->get(['t.kode'])->map(fn (object $t): array => [
            'kode' => $t->kode,
            'komponen' => $detail->get($t->kode, collect())->pluck('kode_komponen_gaji')->values()->all(),
            'perusahaan' => $company->get($t->kode, collect())->map(fn (object $c): array => [$c->kode_perusahaan, $c->nama_perusahaan])->values()->all(),
        ]);

        $this->jsonTrue(['data' => $data]);
    }

    /** GET web_hris/payroll/umr: every minimum wage row, active and inactive (GET umr lists only the active ones). */
    public function umr(Request $request): void
    {
        $rows = $this->q('pay', 'mst_umr', 'u')
            ->leftJoin($this->t('mst', 'mst_kota') . ' as k', 'k.kode', '=', 'u.kode_kota')
            ->select(['u.*', 'k.nama as nama_kota'])->orderBy('k.nama')->orderByDesc('u.tanggal_efektif')->get();

        $this->jsonTrue(['data' => $rows]);
    }

    /** DELETE web_hris/payroll/umr {id}: an inactive minimum wage row. */
    public function delete_umr(Request $request): void
    {
        $row = $this->q('pay', 'mst_umr', 'u')->where('u.id', $request->input('id'))->first();
        if ($row === null) {
            $this->jsonFalse(['message' => 'UMR not found']);
        }
        if ((int) $row->aktif === 1) {
            $this->jsonFalse(['message' => 'UMR is still active, inactivate it first before deleting']);
        }
        $this->tb('pay', 'mst_umr')->where('id', $row->id)->delete();

        $this->jsonTrue(['message' => 'UMR deleted successfully']);
    }

    /** DELETE web_hris/payroll/kriteria_gaji {id}: an inactive salary by criteria header with its detail. */
    public function delete_kriteria_gaji(Request $request): void
    {
        $row = $this->q('pay', 'mst_kriteria_gaji', 'k')->where('k.id', $request->input('id'))->first();
        if ($row === null) {
            $this->jsonFalse(['message' => 'Salary by criteria not found']);
        }
        if ((int) $row->aktif === 1) {
            $this->jsonFalse(['message' => 'Salary by criteria is still active, inactivate it first before deleting']);
        }
        try {
            DB::beginTransaction();
            $this->tb('pay', 'mst_kriteria_gaji_detail')->where('id_kriteria_gaji', $row->id)->delete();
            $this->tb('pay', 'mst_kriteria_gaji')->where('id', $row->id)->delete();
            DB::commit();
        } catch (Throwable $e) {
            DB::rollBack();
            Log::error($e);
            $this->jsonFalse(['message' => 'There is an error deleting salary by criteria']);
        }

        $this->jsonTrue(['message' => 'Salary by criteria deleted successfully']);
    }

    /** DELETE web_hris/payroll/pinjaman_komponen_gaji {id}: one loan type to salary component link. */
    public function delete_pinjaman_komponen_gaji(Request $request): void
    {
        $deleted = $this->tb('pay', 'mst_pinjaman_komponen_gaji')->where('id', $request->input('id'))->delete();
        if ($deleted === 0) {
            $this->jsonFalse(['message' => 'Loan salary component not found']);
        }

        $this->jsonTrue(['message' => 'Loan salary component deleted successfully']);
    }
}
