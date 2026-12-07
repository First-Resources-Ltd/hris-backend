<?php

namespace App\Services;

use App\Models\BiodataModel;
use App\Models\TrnKomponenGajiModel;
use App\Models\TrnTunjanganModel;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Collection;

/**
 * Bonus / THR amounts of one employee. One place for the formula, so posting_bonus_thr (saves the rows),
 * bonus_thr_detail and bonus_thr_analysis (show a preview for rows that are not posted yet) give the same numbers.
 */
class BonusThrCalculator
{
    /**
     * Relations on mst_biodata that hitung() reads, for the bonus / THR period (the cutoff date of the month).
     * The current salary (salary template and its decree) and the proration days use the same date: the resign date of a resigned employee,
     * $tanggal_proses (the date inputted to posting) when not resigned. That date is per employee, so the decree rows of the template are
     * loaded whole and hitung() picks the ones in force. The adjustments and the salary row stay on the period month.
     *
     * @param Carbon|null $tanggal_proses the date inputted to posting, the cutoff date of the period when not given
     * @return array<string, callable>
     */
    public function biodataRelations(Carbon $date_posting, ?Carbon $tanggal_proses = null): array
    {
        $tanggal_gaji = ($tanggal_proses ?? $date_posting)->format('Y-m-d');

        return [
            'trn_penyesuaian_gaji' => function (Relation $query) use ($date_posting): void {
                $query->whereMonth('tanggal_periode', $date_posting->month)->whereYear('tanggal_periode', $date_posting->year);
            },
            'trn_template_gaji' => function (Relation $query) use ($tanggal_gaji): void {
                $query->with('trn_komponen_gaji')->where('tanggal_efektif', '<=', $tanggal_gaji)->orderBy('tanggal_efektif', 'desc')->orderBy('id', 'desc');
            },
            'trn_gaji_final' => function (Relation $query) use ($date_posting): void {
                $query->whereMonth('tanggal_periode', $date_posting->month)->whereYear('tanggal_periode', $date_posting->year);
            }
        ];
    }

    /**
     * The date the THR is counted to: the resign date of a resigned employee, $tanggal_proses (the date inputted to posting) when not resigned.
     */
    public function tanggalHitung(BiodataModel $biodata, Carbon $tanggal_proses): Carbon
    {
        $tanggal_resign = $biodata->tanggal_resign;

        return !empty($tanggal_resign) && $tanggal_resign != "0000-00-00" ? Carbon::parse($tanggal_resign) : $tanggal_proses;
    }

    /**
     * The current salary the THR is taken from: the decree group of the salary template with the latest tanggal_efektif on or before the
     * counting date (tanggalHitung), one row per component (the highest id when a code is repeated in the group, same as hitung_gaji).
     * hitung() and the Bonus / THR analysis report both read it from here, so the report shows the salary the amounts were calculated from.
     * Needs the biodata relations of biodataRelations().
     *
     * @param Carbon $tanggal_proses the date inputted to posting
     * @return Collection<string, TrnKomponenGajiModel> keyed by kode_komponen_gaji, empty when the employee has no salary template or decree
     */
    public function komponenGajiBerlaku(BiodataModel $biodata, Carbon $tanggal_proses): Collection
    {
        $tanggal = $this->tanggalHitung($biodata, $tanggal_proses);

        $grup = ($biodata->trn_template_gaji?->trn_komponen_gaji ?? collect())
            ->filter(fn($item): bool => Carbon::parse($item->tanggal_efektif)->startOfDay()->lte($tanggal))
            ->sortByDesc('tanggal_efektif')
            ->groupBy('tanggal_efektif')
            ->first() ?? collect();

        return $grup->sortBy('id')->keyBy('kode_komponen_gaji');
    }

    /**
     * Components of a saved bonus / THR row that is not posted yet, nothing is written.
     * Needs trn_tunjangan.grup_tunjangan.komponen_tunjangan.komponen_gaji, trn_tunjangan.grup_tunjangan.tunjangan
     * and the biodata relations of biodataRelations().
     * Components with zero amount are left out, the same as posting does. A row of an employee without salary
     * template has no amount to show.
     *
     * @param Carbon $tanggal_proses the date inputted to posting, the end of the days counted for the THR proration
     * @return array<int, array{kode_komponen_gaji: string, upah: float|int, take_home_pay: int}>
     */
    public function preview(TrnTunjanganModel $trn_tunjangan, Carbon $tanggal_proses): array
    {
        $biodata = $trn_tunjangan->biodata;

        if (!isset($biodata) || !isset($biodata->trn_template_gaji)) {
            return [];
        }

        return array_values(array_filter($this->hitung($trn_tunjangan, $biodata, $tanggal_proses), function (array $r): bool {
            return $r["upah"] != 0;
        }));
    }

    /**
     * Share of the THR the employee has earned on $tanggal_proses, 1 at most.
     * Days are counted from the reference date to $tanggal_proses, both days included, over the days of that year (365, 366 in a leap year).
     * The reference date follows mst_tunjangan.acuan_tanggal_tunjangan: "Join Date" is tanggal_bergabung, "Start Date" is the first
     * tanggal_efektif of the salary decrees, which is how hitung_gaji finds the start date. A group without setting uses the join date.
     */
    private function rasioThr(TrnTunjanganModel $trn_tunjangan, BiodataModel $biodata, Carbon $tanggal_proses): float
    {
        $acuan = $trn_tunjangan->grup_tunjangan->tunjangan?->acuan_tanggal_tunjangan;

        $tanggal_acuan = null;
        if ($acuan == "Start Date") {
            /** @var ?Carbon $tanggal_acuan */
            $tanggal_acuan = $biodata->trn_template_gaji->trn_komponen_gaji->pluck('tanggal_efektif')
                ->filter()
                ->map(fn($tanggal) => Carbon::parse($tanggal))
                ->min();
        }

        $tanggal_acuan ??= Carbon::parse($trn_tunjangan->tanggal_bergabung ?? $biodata->tanggal_bergabung);

        $awal = $tanggal_acuan->copy()->startOfDay();
        $akhir = $tanggal_proses->copy()->startOfDay();

        if ($awal->gt($akhir)) {
            return 0.0;
        }

        $hari_setahun = $akhir->isLeapYear() ? 366 : 365;
        $hari = (int) $awal->diffInDays($akhir) + 1;

        return min($hari, $hari_setahun) / $hari_setahun;
    }

    /**
     * PPh-21 dan Tunjangan PPh-21 tidak dihitung di sini, karena posting_gaji memasukkan bonus/THR
     * ke gaji bulan yang sama sebelum hitung_pajak (PPh TER dari total bruto sebulan)
     *
     * @param Carbon $tanggal_proses the date inputted to posting, the end of the days counted for the THR proration
     * @return array<int, array{kode_komponen_gaji: string, upah: float|int, take_home_pay: int}>
     */
    public function hitung(TrnTunjanganModel $trn_tunjangan, BiodataModel $biodata, Carbon $tanggal_proses): array
    {
        $penyesuaian_gaji = $biodata->trn_penyesuaian_gaji->sortByDesc('tanggal_periode')->unique('kode_komponen_gaji')->values();

        ## Karyawan yang sudah resign dihitung sampai tanggal resign, bukan tanggal yang diinput: SK gaji yang berlaku dan hari prorate memakai tanggal yang sama
        $tanggal_hitung = $this->tanggalHitung($biodata, $tanggal_proses);

        ## SK gaji yang berlaku pada tanggal itu (grup tanggal_efektif terbaru, sama dengan hitung_gaji), satu baris per komponen
        ## Laporan Bonus / THR membaca SK gaji yang sama lewat komponenGajiBerlaku()
        $komponen_gaji = $this->komponenGajiBerlaku($biodata, $tanggal_proses);

        ## THR di-prorate per hari (hari / 365, 366 di tahun kabisat) dari tanggal bergabung atau start date (acuan_tanggal_tunjangan)
        ## sampai tanggal yang diinput saat posting (atau tanggal resign), kedua hari dihitung. Maksimal 1 (tidak lebih dari setahun)
        $rasio_thr = $this->rasioThr($trn_tunjangan, $biodata, $tanggal_hitung);

        $result = [];

        foreach ($trn_tunjangan->grup_tunjangan->komponen_tunjangan as $komponen) {

            $type = $komponen->type == "Hereditary" ? $komponen->komponen_gaji->type : $komponen->type;

            if (in_array($type, ["PPh-21", "Tunjangan PPh-21"])) {
                continue;
            }

            if ($type == "Editable") {
                ## Bonus diinput lewat penyesuaian gaji, nilainya final (tidak di-prorate)
                $upah = (float) ($penyesuaian_gaji->where('kode_komponen_gaji', $komponen->kode_komponen_gaji)->first()->upah ?? 0);
            } else if (isset($komponen->formula)) {
                ## THR dari formula komponen SK gaji, contoh I01+I02+I16+I99
                preg_match_all('/([+-]?[^+-]+)/', $komponen->formula, $formula_komponen);

                $upah = 0;
                foreach ($formula_komponen[0] as $item) {
                    $item = trim($item);
                    $pengali = str_starts_with($item, '-') ? -1 : 1;
                    $kode = trim(ltrim($item, '+-'));

                    $upah += (float) ($komponen_gaji->get($kode)->upah ?? 0) * $pengali;
                }

                $upah = round($upah * $rasio_thr);
            } else {
                ## Komponen tanpa formula ambil dari SK gaji
                $upah = round((float) ($komponen_gaji->get($komponen->kode_komponen_gaji)->upah ?? 0) * $rasio_thr);
            }

            $result[] = [
                "kode_komponen_gaji" => $komponen->kode_komponen_gaji,
                "upah" => $upah,
                "take_home_pay" => $komponen->komponen_gaji->take_home_pay
            ];
        }

        return $result;
    }
}
