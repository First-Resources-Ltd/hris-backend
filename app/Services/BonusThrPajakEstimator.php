<?php

namespace App\Services;

use App\Models\BiodataModel;
use App\Models\TrnTunjanganModel;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Collection;

/**
 * Estimated monthly PPh-21 of a bonus / THR, saved by posting_bonus_thr. It does not use hitung_pajak and writes nothing itself.
 *
 * The TER rate is found from one month of income: the salary lines of last month (trn_gaji_final) + the rapel + the bonus just calculated.
 * The PPh is counted on the bonus lines only (what the bonus adds), not on last month's salary.
 * Only the lines that the employee's PPh template maps (the same monthly codes as hitung_pajak) are counted.
 * Salary and rapel are only read to find the rate, they are never part of the lines or the totals that are returned.
 */
class BonusThrPajakEstimator
{
    private const TIPE_PPH_21 = "PPh-21";
    private const TIPE_TUNJANGAN_PPH_21 = "Tunjangan PPh-21";

    ## Same as hitung_pajak: the monthly TER income adds up the PPh template codes 01-07 only (foreach ... if ($key > "07") break).
    ## Code 10 (pension contributions, D03 / D08) is not part of it, it only matters in the yearly calculation
    private const KODE_PPH_BULANAN_MAKS = "07";

    ## Gross-up repeats until the PPh stops changing, this stops a loop that never settles
    private const MAKS_ULANG = 50;

    /**
     * Relations on mst_biodata that estimasi() reads, to be merged with BonusThrCalculator::biodataRelations() (that one gives trn_gaji_final of the period).
     *
     * @return array<string, callable>
     */
    public function biodataRelations(Carbon $date_posting): array
    {
        return [
            ## Salary rows before the period month with their lines: last month is the base, older ones are the source of the rapel
            'trn_gaji_final_rapel' => function (Relation $query) use ($date_posting): void {
                $query->with('detail.komponen_gaji')->where('tanggal_periode', '<', $date_posting->copy()->startOfMonth()->format('Y-m-d'));
            },
            'trn_ptkp.ptkp_ter.pph_ter' => function (Relation $query) use ($date_posting): void {
                $query->berlaku($date_posting);
            },
            'trn_template_pph' => function (Relation $query) use ($date_posting): void {
                $query->with([
                    'template_pph.detail' => function (Relation $query): void {
                        $query->orderBy('kode_komponen_pph');
                    },
                ])->whereDate('tanggal_efektif', '<=', $date_posting)->orderBy('tanggal_efektif');
            }
        ];
    }

    /**
     * @param array<int, array{kode_komponen_gaji: string, upah: float|int, take_home_pay: int}> $hasil_bonus lines from BonusThrCalculator::hitung()
     * @param Carbon $date_posting cutoff of the bonus period
     * @param Carbon $date_posting_last_month cutoff of the month before
     * @param ?Collection $gaji_bulan_lalu salary lines of last month from hitung_gaji, used when last month has no saved trn_gaji_final lines
     *        (objects with kode_komponen_gaji, upah and komponen_gaji->iod); null reads the saved trn_gaji_final of last month
     * @return array{detail: array<int, array{kode_komponen_gaji: string, upah: int, take_home_pay: int}>, total_income: int, total_deduction: int, total_thp: int}
     *         detail holds only the tax lines (PPh-21 / Tunjangan PPh-21 components of the group), the bonus lines are the caller's
     */
    public function estimasi(TrnTunjanganModel $trn_tunjangan, BiodataModel $biodata, array $hasil_bonus, Carbon $date_posting, Carbon $date_posting_last_month, ?Collection $gaji_bulan_lalu = null): array
    {
        $komponen_group = $trn_tunjangan->grup_tunjangan->komponen_tunjangan->keyBy('kode_komponen_gaji');

        ## Income / deduction of a group component: from the component itself, what the totals and the tax base follow
        /** @var array<string, string> $iod */
        $iod = $komponen_group->map(fn($komponen): string => (string) $komponen->komponen_gaji->iod)->all();

        $baris_pajak = $this->barisPajak($komponen_group);

        $pph = ["netto" => 0, "gross" => 0];
        if (count($baris_pajak) > 0) {
            $dasar = $this->dasarPajak($biodata, $hasil_bonus, $iod, $date_posting, $date_posting_last_month, $gaji_bulan_lalu);
            $pph = $this->hitungPph($dasar["gross"], $dasar["netto"], $dasar["gross_gaji"] + $dasar["netto_gaji"], $this->tarifTer($biodata, $date_posting));
        }

        $detail = [];
        foreach ($baris_pajak as $kode => $tipe) {
            $upah = $tipe == self::TIPE_PPH_21 ? $pph["gross"] + $pph["netto"] : $pph["gross"];

            if ($upah != 0) {
                $detail[] = [
                    "kode_komponen_gaji" => $kode,
                    "upah" => $upah,
                    "take_home_pay" => (int) $komponen_group->get($kode)->komponen_gaji->take_home_pay
                ];
            }
        }

        ## Totals only of what is saved for this row: the bonus lines of the template group and the tax lines
        $total_income = 0;
        $total_deduction = 0;
        $total_thp = 0;
        foreach (array_merge($hasil_bonus, $detail) as $r) {
            $upah = (int) round((float) $r["upah"]);
            $income = ($iod[$r["kode_komponen_gaji"]] ?? "Income") == "Income";

            if ($income) {
                $total_income += $upah;
            } else {
                $total_deduction += $upah;
            }

            if ((int) $r["take_home_pay"] == 1) {
                $total_thp += $income ? $upah : -$upah;
            }
        }

        return [
            "detail" => $detail,
            "total_income" => $total_income,
            "total_deduction" => $total_deduction,
            "total_thp" => $total_thp
        ];
    }

    /**
     * PPh-21 and Tunjangan PPh-21 components of the group, kode => type. Only what the template group has is saved.
     *
     * @return array<string, string>
     */
    private function barisPajak(Collection $komponen_group): array
    {
        $result = [];

        foreach ($komponen_group as $kode => $komponen) {
            $type = $komponen->type == "Hereditary" ? $komponen->komponen_gaji->type : $komponen->type;

            if (in_array($type, [self::TIPE_PPH_21, self::TIPE_TUNJANGAN_PPH_21])) {
                $result[(string) $kode] = $type;
            }
        }

        return $result;
    }

    /**
     * Taxed income split by the template "tipe" (Netto / Gross-up): the bonus lines (what the PPh is counted on, gross / netto) and
     * last month salary + rapel (gross_gaji / netto_gaji, only used to find the TER rate).
     *
     * @param array<int, array{kode_komponen_gaji: string, upah: float|int, take_home_pay: int}> $hasil_bonus
     * @param array<string, string> $iod
     * @return array{gross: float, netto: float, gross_gaji: float, netto_gaji: float}
     */
    private function dasarPajak(BiodataModel $biodata, array $hasil_bonus, array $iod, Carbon $date_posting, Carbon $date_posting_last_month, ?Collection $gaji_bulan_lalu): array
    {
        $template = $biodata->trn_template_pph->last()?->template_pph;

        if (!isset($template)) {
            return ["gross" => 0.0, "netto" => 0.0, "gross_gaji" => 0.0, "netto_gaji" => 0.0];
        }

        ## Every line that feeds the tax: [kode_komponen_gaji, signed upah], the bonus lines apart from the salary lines
        $baris_bonus = [];
        foreach ($hasil_bonus as $r) {
            $baris_bonus[] = [$r["kode_komponen_gaji"], (float) $r["upah"] * (($iod[$r["kode_komponen_gaji"]] ?? "Income") == "Income" ? 1 : -1)];
        }

        $baris_gaji = [];
        foreach ($this->barisGajiSebelumnya($biodata, $date_posting, $date_posting_last_month, $gaji_bulan_lalu) as $detail) {
            $baris_gaji[] = [$detail->kode_komponen_gaji, (float) $detail->upah * ($detail->komponen_gaji->iod == "Income" ? 1 : -1)];
        }

        $hasil = ["gross" => 0.0, "netto" => 0.0, "gross_gaji" => 0.0, "netto_gaji" => 0.0];
        foreach ($template->detail as $detail_pph) {
            $kode_pph = (string) $detail_pph->kode_komponen_pph;
            if ($kode_pph > self::KODE_PPH_BULANAN_MAKS) {
                continue;
            }

            foreach ([["", $baris_bonus], ["_gaji", $baris_gaji]] as [$akhiran, $baris]) {
                foreach ($baris as [$kode, $upah]) {
                    if ($kode != $detail_pph->kode_komponen_gaji) {
                        continue;
                    }

                    $hasil[($detail_pph->tipe == "Netto" ? "netto" : "gross") . $akhiran] += $upah;
                }
            }
        }

        return $hasil;
    }

    /**
     * Lines of last month salary (trn_gaji_final) and the rapel, read as they are saved.
     * Rapel = unpaid lines of the older salary rows. It applies when the salary row of the period says rapel >= 1 (first),
     * otherwise when the start date (the first tanggal_efektif of the salary decrees, as hitung_gaji) is after the cutoff of last month.
     *
     * @return Collection<int, \App\Models\TrnGajiFinalDetailModel>
     */
    private function barisGajiSebelumnya(BiodataModel $biodata, Carbon $date_posting, Carbon $date_posting_last_month, ?Collection $gaji_bulan_lalu): Collection
    {
        $baris_gaji = $biodata->trn_gaji_final_rapel ?? collect();

        $is_bulan_lalu = function ($item) use ($date_posting_last_month): bool {
            $tanggal = Carbon::parse($item->tanggal_periode);

            return $tanggal->month == $date_posting_last_month->month && $tanggal->year == $date_posting_last_month->year;
        };

        ## Last month salary: the saved lines, or the lines from hitung_gaji when the caller found no saved ones
        $result = $gaji_bulan_lalu ?? $baris_gaji->filter($is_bulan_lalu)->pluck('detail')->flatten();

        if (!$this->adaRapel($biodata, $date_posting_last_month)) {
            return $result;
        }

        $lebih_lama = $baris_gaji->reject($is_bulan_lalu);

        return $result->merge($lebih_lama->pluck('detail')->flatten()->filter(fn($detail): bool => !isset($detail->tanggal_bayar)));
    }

    private function adaRapel(BiodataModel $biodata, Carbon $date_posting_last_month): bool
    {
        if ((int) ($biodata->trn_gaji_final->rapel ?? 0) >= 1) {
            return true;
        }

        $start_date = $biodata->trn_template_gaji?->trn_komponen_gaji->pluck('tanggal_efektif')
            ->filter()
            ->map(fn($tanggal): Carbon => Carbon::parse($tanggal))
            ->min();

        return isset($start_date) && $start_date->gt($date_posting_last_month);
    }

    /**
     * Whether last month has saved salary lines (trn_gaji_final row with detail). When not, the caller counts last month with hitung_gaji.
     */
    public function adaGajiBulanLalu(BiodataModel $biodata, Carbon $date_posting_last_month): bool
    {
        return ($biodata->trn_gaji_final_rapel ?? collect())->contains(function ($item) use ($date_posting_last_month): bool {
            $tanggal = Carbon::parse($item->tanggal_periode);

            return $tanggal->month == $date_posting_last_month->month
                && $tanggal->year == $date_posting_last_month->year
                && count($item->detail) > 0;
        });
    }

    /**
     * TER rows of the PTKP that is valid in the period, null when the employee has no PTKP.
     */
    private function tarifTer(BiodataModel $biodata, Carbon $date_posting): ?Collection
    {
        $trn_ptkp = $biodata->trn_ptkp
            ->filter(fn($item): bool => Carbon::parse($item->tanggal_awal)->lte($date_posting))
            ->sortBy('tanggal_awal')
            ->last();

        return $trn_ptkp?->ptkp_ter?->pph_ter;
    }

    /**
     * Same TER loop as hitung_pajak: the Tunjangan PPh-21 is part of the gross, so it repeats until the PPh settles.
     * $gross / $netto are the bonus lines the PPh is counted on. $penghasilan_gaji (last month salary + rapel) only goes into the income
     * that picks the TER rate, it is never taxed here.
     *
     * @return array{netto: int, gross: int}
     */
    private function hitungPph(float $gross, float $netto, float $penghasilan_gaji, ?Collection $ter): array
    {
        if (!isset($ter)) {
            return ["netto" => 0, "gross" => 0];
        }

        $tunjangan_pph = 0;
        $pph_netto = 0;
        $pph_gross = 0;

        if ($gross <= 0) {
            return ["netto" => (int) round($netto * $this->persentase($ter, $netto + $penghasilan_gaji) / 100), "gross" => 0];
        }

        $pph_last = null;
        for ($i = 0; $i < self::MAKS_ULANG; $i++) {
            $persentase = $this->persentase($ter, $gross + $tunjangan_pph + $netto + $penghasilan_gaji);
            $pph_netto = (int) round($netto * $persentase / 100);
            $pph_gross = (int) round(($gross + $tunjangan_pph) * $persentase / 100);
            $tunjangan_pph = $pph_gross;

            if ($pph_last === $pph_gross + $pph_netto) {
                break;
            }

            $pph_last = $pph_gross + $pph_netto;
        }

        return ["netto" => $pph_netto, "gross" => $pph_gross];
    }

    private function persentase(Collection $ter, float $penghasilan): float
    {
        $baris = $ter->where('pendapatan_mulai', '<=', $penghasilan)->where('pendapatan_akhir', '>=', $penghasilan)->first();

        return (float) ($baris->persentase ?? 0);
    }
}
