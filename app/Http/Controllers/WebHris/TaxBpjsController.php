<?php

namespace App\Http\Controllers\WebHris;

use App\Http\Controllers\BaseController;
use App\Models\BiodataModel;
use App\Models\BPJSKesehatanModel;
use App\Models\BPJSKomponenGajiModel;
use App\Models\BPJSTKDetailDateModel;
use App\Models\BPJSTKModel;
use App\Models\KomponenGajiModel;
use App\Models\KPPModel;
use App\Models\NPPBPJSKesModel;
use App\Models\NPPBPJSTKModel;
use App\Models\PPHTemplateDetailModel;
use App\Models\PPHTemplateModel;
use App\Models\PPHTERModel;
use App\Models\TipePTKPModel;
use App\Models\TrnBPJSKesModel;
use App\Models\TrnBPJSTKModel;
use App\Models\TrnGajiFinalDetailModel;
use App\Models\TrnGajiFinalModel;
use App\Models\TrnKPPModel;
use App\Models\TrnNPPBPJSKesModel;
use App\Models\TrnNPPBPJSTKModel;
use App\Models\TrnPPHTemplateModel;
use App\Models\TrnPPhMonthlyDetailModel;
use App\Models\TrnPPhMonthlyModel;
use App\Models\TrnPTKPModel;
use App\Models\TrnPTKPTERModel;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * New web-hris, group PPh 21 + BPJS (routes/web-hris/tax_bpjs.php). Reads what payroll already stored
 * (trn_gaji_final, trn_pph_monthly) per period, and adds the history rows the existing PATCH endpoints cannot
 * (an employee with no PTKP / KPP / PPh template / BPJS row yet, or a new effective date). Existing tables only.
 */
class TaxBpjsController extends BaseController
{
    ## PPh komponen 01 - 07 are the gross income (bruto) of a month, see mst_komponen_pph
    private const BRUTO_KOMPONEN = ['01', '02', '03', '04', '05', '06', '07'];

    /** GET tax_bpjs/pph21_monthly?period=YYYY-MM — one row per payroll (trn_gaji_final) of the month: PTKP, TER, bruto, PPh 21. */
    public function pph21_monthly(Request $request): void
    {
        $input = $request->all();
        $this->fieldValidation('PPh 21 monthly', $input, ['period' => 'required|date_format:Y-m']);

        $start = Carbon::createFromFormat('Y-m-d', $input['period'] . '-01')->startOfMonth();
        $end = $start->copy()->endOfMonth();

        $gaji = $this->gaji_final_of_month($start, $end);
        $niks = $gaji->pluck('nik')->unique()->values()->all();

        $komponen = $this->komponen_per_gaji($gaji->pluck('id')->all(), ['PPh-21', 'Tunjangan PPh-21']);
        $bruto = $this->pph_monthly_bruto($niks, $start, $end);
        $ptkp = $this->latest_per_nik((new TrnPTKPModel())->getTable(), 'tanggal_awal', $niks, $end, true);
        $ter = TrnPTKPTERModel::pluck('kode_ter', 'kode_ptkp');
        $template = $this->latest_per_nik((new TrnPPHTemplateModel())->getTable(), 'tanggal_efektif', $niks, $end);
        $template_nama = PPHTemplateModel::pluck('nama', 'id');
        $metode = $this->template_metode();
        $ter_rows = PPHTERModel::berlaku($end->format('Y-m-d'))->orderBy('pendapatan_mulai')->get();
        $nama = BiodataModel::whereIn('nik', $niks)->pluck('nama', 'nik');

        $data = $gaji->map(function ($row) use ($komponen, $bruto, $ptkp, $ter, $template, $template_nama, $metode, $ter_rows, $nama) {
            $kode_ptkp = $ptkp[$row->nik]->kode_tipe_ptkp ?? null;
            $kode_ter = isset($kode_ptkp) ? ($ter[$kode_ptkp] ?? null) : null;
            $bruto_nik = $bruto[$row->nik] ?? null;
            $id_template = $template[$row->nik]->id_template_pph ?? null;
            $rate = null;

            if (isset($kode_ter, $bruto_nik)) {
                $rate = $ter_rows->first(function ($ter_row) use ($kode_ter, $bruto_nik) {
                    return $ter_row->kode_ter === $kode_ter && $bruto_nik >= $ter_row->pendapatan_mulai && $bruto_nik <= $ter_row->pendapatan_akhir;
                })->persentase ?? null;
            }

            return [
                'id' => $row->id,
                'nik' => $row->nik,
                'nama' => $nama[$row->nik] ?? null,
                'tanggal_periode' => $row->tanggal_periode,
                'posted' => $row->tanggal_posting !== null,
                'is_pph_21_final' => (int) $row->is_pph_21_final === 1,
                'kode_tipe_ptkp' => $kode_ptkp,
                'kode_ter' => $kode_ter,
                'persentase_ter' => $rate,
                'bruto' => $bruto_nik ?? (int) $row->total_income,
                'bruto_dari_pph_monthly' => isset($bruto_nik),
                'pph_21' => (int) ($komponen[$row->id]['PPh-21'] ?? 0),
                'tunjangan_pph_21' => (int) ($komponen[$row->id]['Tunjangan PPh-21'] ?? 0),
                'id_template_pph' => $id_template,
                'nama_template_pph' => isset($id_template) ? ($template_nama[$id_template] ?? null) : null,
                'metode' => isset($id_template) ? ($metode[$id_template] ?? null) : null,
            ];
        })->values();

        $res['data'] = $data;
        $this->jsonTrue($res);
    }

    /** GET tax_bpjs/pph21_annual?period=YYYY-MM — the final (1721-A1) calculation of each employee in that year up to the month (trn_pph_monthly type final). */
    public function pph21_annual(Request $request): void
    {
        $input = $request->all();
        $this->fieldValidation('PPh 21 annual', $input, ['period' => 'required|date_format:Y-m']);

        $end = Carbon::createFromFormat('Y-m-d', $input['period'] . '-01')->endOfMonth();
        $start = $end->copy()->startOfYear();

        $monthly_table = (new TrnPPhMonthlyModel())->getTable();
        $detail_table = (new TrnPPhMonthlyDetailModel())->getTable();

        ## The last final calculation of each employee in the year (a re-posted month has a newer id)
        $final = DB::table($monthly_table)->where('type', 'final')
            ->whereBetween('tanggal_periode', [$start->format('Y-m-d'), $end->format('Y-m-d')])
            ->orderBy('tanggal_periode', 'desc')->orderBy('id', 'desc')->get()->unique('nik')->keyBy('id');

        $detail = DB::table($detail_table)->whereIn('id_trn_pph_monthly', $final->keys()->all())->get()
            ->groupBy('id_trn_pph_monthly')->map(function ($rows) {
                return $rows->pluck('upah', 'kode_komponen_pph');
            });

        $niks = $final->pluck('nik')->unique()->values()->all();
        $months = DB::table($monthly_table)->where('type', 'monthly')->whereIn('nik', $niks)
            ->whereBetween('tanggal_periode', [$start->format('Y-m-d'), $end->format('Y-m-d')])
            ->get()->groupBy('nik');
        $ptkp = $this->latest_per_nik((new TrnPTKPModel())->getTable(), 'tanggal_awal', $niks, $end, true);
        $nama = BiodataModel::whereIn('nik', $niks)->pluck('nama', 'nik');

        $data = $final->map(function ($row) use ($detail, $months, $ptkp, $nama) {
            $k = $detail[$row->id] ?? collect();
            $v = fn (string $kode): int => (int) ($k[$kode] ?? 0);
            $mos = ($months[$row->nik] ?? collect())->filter(fn ($m) => $m->tanggal_periode <= $row->tanggal_periode)
                ->map(fn ($m) => substr($m->tanggal_periode, 0, 7))->unique()->count();

            return [
                'id' => $row->id,
                'nik' => $row->nik,
                'nama' => $nama[$row->nik] ?? null,
                'tanggal_periode' => $row->tanggal_periode,
                'kode_tipe_ptkp' => $ptkp[$row->nik]->kode_tipe_ptkp ?? null,
                'bulan' => $mos,
                'bruto' => $v('08'),
                'biaya_jabatan' => $v('09'),
                'iuran_pensiun' => $v('10'),
                'neto' => $v('13'),
                'neto_sebelumnya' => $v('14'),
                'neto_disetahunkan' => $v('15'),
                'ptkp' => $v('16'),
                'pkp' => $v('17'),
                'pph_pkp' => $v('18'),
                'pph_masa_sebelumnya' => $v('19'),
                'pph_terutang' => $v('21'),
                'pph_dipotong' => $v('22'),
                'kurang_lebih_bayar' => $v('23'),
            ];
        })->sortBy('nik')->values();

        $res['data'] = $data;
        $this->jsonTrue($res);
    }

    /** GET tax_bpjs/bpjs_premium?period=YYYY-MM — BPJS TK and Kesehatan premium per payroll of the month, from the posted/generated salary components. */
    public function bpjs_premium(Request $request): void
    {
        $input = $request->all();
        $this->fieldValidation('BPJS premium', $input, ['period' => 'required|date_format:Y-m']);

        $start = Carbon::createFromFormat('Y-m-d', $input['period'] . '-01')->startOfMonth();
        $end = $start->copy()->endOfMonth();

        $gaji = $this->gaji_final_of_month($start, $end);
        $niks = $gaji->pluck('nik')->unique()->values()->all();
        $ids = $gaji->pluck('id')->all();

        ## BPJS TK components by their formula (jht_p, jht_tk, jkk+jk, jp_p, jp_tk), Kesehatan by komponen type
        $formula = BPJSKomponenGajiModel::pluck('formula', 'kode_komponen_gaji');
        $tipe = KomponenGajiModel::where('type', 'LIKE', 'BPJS Kesehatan%')->where('iod', 'Income')->pluck('type', 'kode')
            ->merge(KomponenGajiModel::where('type', 'BPJS Kesehatan by Employee')->pluck('type', 'kode'))
            ->merge(KomponenGajiModel::where('type', 'BPJS Kesehatan Addition by Employee')->pluck('type', 'kode'));

        $detail = DB::table((new TrnGajiFinalDetailModel())->getTable())->whereIn('id_trn_gaji', $ids)
            ->whereIn('kode_komponen_gaji', $formula->keys()->merge($tipe->keys())->all())
            ->select('id_trn_gaji', 'kode_komponen_gaji', DB::raw('SUM(upah) as upah'))
            ->groupBy('id_trn_gaji', 'kode_komponen_gaji')->get()->groupBy('id_trn_gaji');

        ## JKK and JKM are one component (jkk+jk); split it with the rates of the employee's BPJS TK template
        $npp_tk = $this->latest_per_nik((new TrnNPPBPJSTKModel())->getTable(), 'tanggal_awal', $niks, $end);
        $rates = BPJSTKDetailDateModel::where('tanggal_efektif', '<=', $end->format('Y-m-d'))->orderBy('tanggal_efektif', 'desc')
            ->get()->unique('kode_bpjs_tk')->keyBy('kode_bpjs_tk');
        $nama = BiodataModel::whereIn('nik', $niks)->pluck('nama', 'nik');

        $data = $gaji->map(function ($row) use ($detail, $formula, $tipe, $npp_tk, $rates, $nama) {
            $sum = ['jht_p' => 0, 'jht_tk' => 0, 'jkk+jk' => 0, 'jp_p' => 0, 'jp_tk' => 0, 'kes_p' => 0, 'kes_tk' => 0];

            foreach ($detail[$row->id] ?? [] as $item) {
                $upah = (int) $item->upah;
                if (isset($formula[$item->kode_komponen_gaji]) && array_key_exists($formula[$item->kode_komponen_gaji], $sum)) {
                    $sum[$formula[$item->kode_komponen_gaji]] += $upah;
                } elseif (isset($tipe[$item->kode_komponen_gaji])) {
                    $sum[str_contains($tipe[$item->kode_komponen_gaji], 'by Employee') ? 'kes_tk' : 'kes_p'] += $upah;
                }
            }

            $kode_bpjs_tk = $npp_tk[$row->nik]->kode_bpjs ?? null;
            $rate = isset($kode_bpjs_tk) ? ($rates[$kode_bpjs_tk] ?? null) : null;
            $jkk_share = isset($rate) && ($rate->jkk + $rate->jk) > 0 ? $rate->jkk / ($rate->jkk + $rate->jk) : 1;
            $jkk = (int) round($sum['jkk+jk'] * $jkk_share);

            return [
                'id' => $row->id,
                'nik' => $row->nik,
                'nama' => $nama[$row->nik] ?? null,
                'tanggal_periode' => $row->tanggal_periode,
                'posted' => $row->tanggal_posting !== null,
                'total_income' => (int) $row->total_income,
                'kode_bpjs_tk' => $kode_bpjs_tk,
                'jkk' => $jkk,
                'jkm' => $sum['jkk+jk'] - $jkk,
                'jht_perusahaan' => $sum['jht_p'],
                'jht_karyawan' => $sum['jht_tk'],
                'jp_perusahaan' => $sum['jp_p'],
                'jp_karyawan' => $sum['jp_tk'],
                'kesehatan_perusahaan' => $sum['kes_p'],
                'kesehatan_karyawan' => $sum['kes_tk'],
            ];
        })->values();

        $res['data'] = $data;
        $this->jsonTrue($res);
    }

    /**
     * POST tax_bpjs/employee_assign — {type: ptkp|kpp|template_pph|npp_kes|npp_tk, nik, tanggal, kode?, kode_bpjs?, kode_npp?}
     * A new history row from tanggal (the PATCH update_employee_* endpoints only change the code of an existing row).
     * npp_kes / npp_tk: a code that is not sent is copied from the employee's current row.
     */
    public function employee_assign(Request $request): void
    {
        $input = $request->all();
        $this->fieldValidation('Employee assignment', $input, [
            'type' => 'required|in:ptkp,kpp,template_pph,npp_kes,npp_tk',
            'nik' => 'required|string',
            'tanggal' => 'required|date_format:Y-m-d',
            'kode' => 'nullable',
            'kode_bpjs' => 'nullable|string',
            'kode_npp' => 'nullable|string',
        ]);

        $type = $input['type'];
        $target = $input['nik'];
        $tanggal = $input['tanggal'];
        $kode = isset($input['kode']) && $input['kode'] !== '' ? (string) $input['kode'] : null;

        if (!BiodataModel::where('nik', $target)->exists()) {
            $this->jsonFalse('Employee not found');
        }

        if (in_array($type, ['ptkp', 'kpp', 'template_pph'], true) && $kode === null) {
            $this->jsonFalse('Kode is required!');
        }

        ## Same rule as the PATCH endpoints: a month already posted in payroll keeps what it was calculated with
        if (TrnGajiFinalModel::where('nik', $target)->whereNotNull('tanggal_posting')->where('tanggal_periode', '>=', $tanggal)->exists()) {
            $this->jsonFalse('Payroll has been posted on or after ' . $tanggal . ', choose a later date');
        }

        $nik = $this->getNik($request->bearerToken());

        switch ($type) {
            case 'ptkp':
                if (!TipePTKPModel::where('kode', $kode)->exists()) {
                    $this->jsonFalse('PTKP type not found');
                }
                $this->refuse_same_date(TrnPTKPModel::class, 'tanggal_awal', $target, $tanggal);
                $model = new TrnPTKPModel();
                $model->kode_tipe_ptkp = $kode;
                $model->tanggal_awal = $tanggal;
                break;

            case 'kpp':
                if (!KPPModel::where('kode', $kode)->where('aktif', 1)->exists()) {
                    $this->jsonFalse('KPP not found');
                }
                $this->refuse_same_date(TrnKPPModel::class, 'tanggal_awal', $target, $tanggal);
                $model = new TrnKPPModel();
                $model->kode_kpp = $kode;
                $model->tanggal_awal = $tanggal;
                break;

            case 'template_pph':
                /** @var ?PPHTemplateModel $template */
                $template = PPHTemplateModel::where('id', $kode)->where('aktif', 1)->first();
                if (!isset($template)) {
                    $this->jsonFalse('PPh template not found');
                }
                if (!$template->isBerlaku($tanggal)) {
                    $this->jsonFalse('PPh template is not active on ' . $tanggal);
                }
                $this->refuse_same_date(TrnPPHTemplateModel::class, 'tanggal_efektif', $target, $tanggal);
                $model = new TrnPPHTemplateModel();
                $model->id_template_pph = $template->id;
                $model->tanggal_efektif = $tanggal;
                break;

            default:
                $kes = $type === 'npp_kes';
                $class = $kes ? TrnNPPBPJSKesModel::class : TrnNPPBPJSTKModel::class;
                $current = $class::where('nik', $target)->where('tanggal_awal', '<=', $tanggal)
                    ->orderBy('tanggal_awal', 'desc')->orderBy('id', 'desc')->first();
                $kode_bpjs = ($input['kode_bpjs'] ?? '') !== '' ? $input['kode_bpjs'] : ($current->kode_bpjs ?? null);
                $kode_npp = ($input['kode_npp'] ?? '') !== '' ? $input['kode_npp'] : ($current->kode_npp ?? null);

                if ($kode_bpjs === null && !$kes) {
                    $this->jsonFalse('BPJS TK template is required!');
                }
                if ($kode_bpjs !== null && !($kes ? BPJSKesehatanModel::class : BPJSTKModel::class)::where('kode', $kode_bpjs)->where('aktif', 1)->exists()) {
                    $this->jsonFalse(($kes ? 'BPJS Kesehatan' : 'BPJS TK') . ' template not found');
                }
                if ($kode_npp !== null && !($kes ? NPPBPJSKesModel::class : NPPBPJSTKModel::class)::where('kode', $kode_npp)->where('aktif', 1)->exists()) {
                    $this->jsonFalse(($kes ? 'BU BPJS Kesehatan' : 'NPP BPJS TK') . ' not found');
                }
                $this->refuse_same_date($class, 'tanggal_awal', $target, $tanggal);

                $model = new $class();
                $model->kode_bpjs = $kode_bpjs;
                $model->kode_npp = $kode_npp;
                $model->tanggal_awal = $tanggal;
                $model->tanggal_akhir = ($input['tanggal_akhir'] ?? '') !== '' ? $input['tanggal_akhir'] : null;
        }

        $model->nik = $target;
        $model->created_by = $nik;
        $model->updated_by = $nik;
        $model->save();

        $res['message'] = 'Saved from ' . $tanggal;
        $res['data'] = ['id' => $model->id];
        $this->jsonTrue($res);
    }

    /**
     * POST tax_bpjs/employee_membership — {type: kes|tk, nik, nomor_member, tanggal_membership, tanggal_akhir?}
     * Changes the employee's latest membership (trn_bpjs_kes / trn_bpjs_tk), or adds the first one.
     */
    public function employee_membership(Request $request): void
    {
        $input = $request->all();
        $this->fieldValidation('BPJS membership', $input, [
            'type' => 'required|in:kes,tk',
            'nik' => 'required|string',
            'nomor_member' => ($input['type'] ?? '') === 'tk' ? 'required|string|max:20' : 'nullable|string|max:20',
            'tanggal_membership' => 'required|date_format:Y-m-d',
            'tanggal_akhir' => 'nullable|date_format:Y-m-d|after_or_equal:tanggal_membership',
        ]);

        if (!BiodataModel::where('nik', $input['nik'])->exists()) {
            $this->jsonFalse('Employee not found');
        }

        $class = $input['type'] === 'kes' ? TrnBPJSKesModel::class : TrnBPJSTKModel::class;
        $nik = $this->getNik($request->bearerToken());

        $model = $class::where('nik', $input['nik'])->orderBy('tanggal_membership', 'desc')->orderBy('id', 'desc')->first();
        if (!isset($model)) {
            $model = new $class();
            $model->nik = $input['nik'];
            $model->created_by = $nik;
        }

        $model->nomor_member = ($input['nomor_member'] ?? '') !== '' ? $input['nomor_member'] : null;
        $model->tanggal_membership = $input['tanggal_membership'];
        $model->tanggal_akhir = ($input['tanggal_akhir'] ?? '') !== '' ? $input['tanggal_akhir'] : null;
        $model->updated_by = $nik;
        $model->save();

        $res['message'] = 'BPJS membership saved';
        $this->jsonTrue($res);
    }

    ## trn_gaji_final of the month (one row per employee, a rapel row of the same month is added to it)
    private function gaji_final_of_month(Carbon $start, Carbon $end): Collection
    {
        return DB::table((new TrnGajiFinalModel())->getTable())
            ->whereBetween('tanggal_periode', [$start->format('Y-m-d'), $end->format('Y-m-d')])
            ->where('rapel', 0)->orderBy('nik')->get();
    }

    ## [id_trn_gaji => [komponen type => total upah]] for the komponen gaji types asked
    private function komponen_per_gaji(array $ids, array $types): Collection
    {
        $kode = KomponenGajiModel::whereIn('type', $types)->pluck('type', 'kode');

        return DB::table((new TrnGajiFinalDetailModel())->getTable())->whereIn('id_trn_gaji', $ids)
            ->whereIn('kode_komponen_gaji', $kode->keys()->all())->get()
            ->groupBy('id_trn_gaji')->map(function ($rows) use ($kode) {
                $out = [];
                foreach ($rows as $row) {
                    $type = $kode[$row->kode_komponen_gaji];
                    $out[$type] = ($out[$type] ?? 0) + (int) $row->upah;
                }
                return $out;
            });
    }

    ## [nik => bruto] from trn_pph_monthly type monthly of the month, komponen PPh 01 - 07
    private function pph_monthly_bruto(array $niks, Carbon $start, Carbon $end): Collection
    {
        $monthly_table = (new TrnPPhMonthlyModel())->getTable();
        $detail_table = (new TrnPPhMonthlyDetailModel())->getTable();

        return DB::table($monthly_table . ' as m')->join($detail_table . ' as d', 'd.id_trn_pph_monthly', '=', 'm.id')
            ->where('m.type', 'monthly')->whereIn('m.nik', $niks)
            ->whereBetween('m.tanggal_periode', [$start->format('Y-m-d'), $end->format('Y-m-d')])
            ->whereIn('d.kode_komponen_pph', self::BRUTO_KOMPONEN)
            ->groupBy('m.nik')->select('m.nik', DB::raw('SUM(d.upah) as bruto'))
            ->pluck('bruto', 'nik')->map(fn ($v) => (int) $v);
    }

    ## [nik => latest row on $end] of a history table (date column <= $end, newest first); $null_date_ok: a row without date counts
    private function latest_per_nik(string $table, string $date_column, array $niks, Carbon $end, bool $null_date_ok = false): Collection
    {
        return DB::table($table)->whereIn('nik', $niks)
            ->where(function ($query) use ($date_column, $end, $null_date_ok) {
                $query->where($date_column, '<=', $end->format('Y-m-d'));
                if ($null_date_ok) {
                    $query->orWhereNull($date_column);
                }
            })
            ->orderBy($date_column, 'desc')->orderBy('id', 'desc')->get()->unique('nik')->keyBy('nik');
    }

    ## [id_template_pph => method name of the screen]: every detail Netto = PPh Gross, every detail Gross Up = PPh Gross Up, both = PPh Mix
    private function template_metode(): Collection
    {
        return PPHTemplateDetailModel::where('aktif', 1)->get()->groupBy('id_pph_template')->map(function ($rows) {
            $tipe = $rows->pluck('tipe')->unique();
            if ($tipe->count() > 1) {
                return 'PPh Mix';
            }
            return $tipe->first() === 'Gross Up' ? 'PPh Gross Up' : 'PPh Gross';
        });
    }

    ## One history row per employee and date: the same date is changed with the PATCH update_employee_* endpoint instead
    private function refuse_same_date(string $class, string $date_column, string $target, string $tanggal): void
    {
        if ($class::where('nik', $target)->where($date_column, $tanggal)->exists()) {
            $this->jsonFalse('The employee already has a row from ' . $tanggal . ', edit that row instead');
        }
    }
}
