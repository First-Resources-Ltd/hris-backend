<?php

namespace Tests\Unit;

use App\Models\BiodataModel;
use App\Models\GrupTunjanganModel;
use App\Models\KomponenGajiModel;
use App\Models\KomponenTunjanganModel;
use App\Models\PPHTemplateDetailModel;
use App\Models\PPHTemplateModel;
use App\Models\PPHTERModel;
use App\Models\TrnGajiFinalDetailModel;
use App\Models\TrnGajiFinalModel;
use App\Models\TrnKomponenGajiModel;
use App\Models\TrnPPHTemplateModel;
use App\Models\TrnPTKPModel;
use App\Models\TrnPTKPTERModel;
use App\Models\TrnTemplateGajiModel;
use App\Models\TrnTunjanganModel;
use App\Services\BonusThrPajakEstimator;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Collection;
use Tests\TestCase;

/**
 * Models are built in memory, nothing reads or writes the database.
 */
class BonusThrPajakEstimatorTest extends TestCase
{
    private function komponenGaji(string $kode, string $iod, string $type): KomponenGajiModel
    {
        return (new KomponenGajiModel())->forceFill(['kode' => $kode, 'iod' => $iod, 'type' => $type, 'take_home_pay' => 1]);
    }

    /**
     * @param array<int, array{0: string, 1: string, 2: string}> $komponen_group [kode, iod, type]
     * @param array<int, array{0: string, 1: string}> $template_pph [kode_komponen_gaji, tipe]
     * @param array<string, int> $gaji_bulan_lalu kode => upah of the salary row of Oct 26
     * @param array<string, int> $gaji_lama kode => upah of an older unpaid salary row (Aug 26)
     * @param array<int, array{0: int, 1: int, 2: float}> $ter [mulai, akhir, persentase]
     */
    private function biodata(
        array $komponen_group,
        array $template_pph,
        array $gaji_bulan_lalu,
        array $ter,
        array $gaji_lama = [],
        int $rapel = 0,
        string $tanggal_sk = '2026-01-01',
        bool $dengan_ptkp = true
    ): array {
        $komponen = new Collection();
        foreach ($komponen_group as [$kode, $iod, $type]) {
            $model = (new KomponenTunjanganModel())->forceFill(['kode_komponen_gaji' => $kode, 'type' => 'Hereditary', 'formula' => null]);
            $model->setRelation('komponen_gaji', $this->komponenGaji($kode, $iod, $type));
            $komponen->push($model);
        }

        $grup = (new GrupTunjanganModel())->forceFill(['id' => 3]);
        $grup->setRelation('komponen_tunjangan', $komponen);

        $trn = (new TrnTunjanganModel())->forceFill(['id' => 40, 'nik' => '2026000001']);
        $trn->setRelation('grup_tunjangan', $grup);

        $baris = function (string $periode, array $lines): TrnGajiFinalModel {
            $row = (new TrnGajiFinalModel())->forceFill(['tanggal_periode' => $periode]);
            $detail = new Collection();
            foreach ($lines as $kode => $upah) {
                $line = (new TrnGajiFinalDetailModel())->forceFill(['kode_komponen_gaji' => $kode, 'upah' => $upah, 'tanggal_bayar' => null]);
                $line->setRelation('komponen_gaji', $this->komponenGaji($kode, 'Income', 'Salary'));
                $detail->push($line);
            }
            $row->setRelation('detail', $detail);

            return $row;
        };

        $rows = new Collection([$baris('2026-10-15', $gaji_bulan_lalu)]);
        if (count($gaji_lama) > 0) {
            $rows->push($baris('2026-08-15', $gaji_lama));
        }

        $detail_pph = new Collection();
        foreach ($template_pph as [$kode, $tipe]) {
            $detail_pph->push((new PPHTemplateDetailModel())->forceFill(['kode_komponen_gaji' => $kode, 'kode_komponen_pph' => '01', 'tipe' => $tipe]));
        }
        $template = new PPHTemplateModel();
        $template->setRelation('detail', $detail_pph);
        $trn_template_pph = (new TrnPPHTemplateModel())->forceFill(['tanggal_efektif' => '2026-01-01']);
        $trn_template_pph->setRelation('template_pph', $template);

        $ter_rows = new Collection();
        foreach ($ter as [$mulai, $akhir, $persen]) {
            $ter_rows->push((new PPHTERModel())->forceFill(['pendapatan_mulai' => $mulai, 'pendapatan_akhir' => $akhir, 'persentase' => $persen]));
        }
        $ptkp_ter = new TrnPTKPTERModel();
        $ptkp_ter->setRelation('pph_ter', $ter_rows);
        $ptkp = (new TrnPTKPModel())->forceFill(['tanggal_awal' => '2026-01-01', 'kode_tipe_ptkp' => 'TK0']);
        $ptkp->setRelation('ptkp_ter', $ptkp_ter);

        $template_gaji = new TrnTemplateGajiModel();
        $template_gaji->setRelation('trn_komponen_gaji', new Collection([
            (new TrnKomponenGajiModel())->forceFill(['kode_komponen_gaji' => 'I01', 'upah' => 1, 'tanggal_efektif' => $tanggal_sk])
        ]));

        $biodata = (new BiodataModel())->forceFill(['nik' => '2026000001']);
        $biodata->setRelation('trn_gaji_final_rapel', $rows);
        $biodata->setRelation('trn_gaji_final', (new TrnGajiFinalModel())->forceFill(['rapel' => $rapel]));
        $biodata->setRelation('trn_template_pph', new Collection([$trn_template_pph]));
        $biodata->setRelation('trn_ptkp', new Collection($dengan_ptkp ? [$ptkp] : []));
        $biodata->setRelation('trn_template_gaji', $template_gaji);
        $trn->setRelation('biodata', $biodata);

        return [$trn, $biodata];
    }

    private function estimasi(TrnTunjanganModel $trn, BiodataModel $biodata, int $bonus): array
    {
        $hasil = [['kode_komponen_gaji' => 'T01', 'upah' => $bonus, 'take_home_pay' => 1]];

        return (new BonusThrPajakEstimator())->estimasi($trn, $biodata, $hasil, Carbon::parse('2026-11-15'), Carbon::parse('2026-10-15'));
    }

    public function test_ter_rate_comes_from_last_month_salary_plus_the_bonus_but_the_tax_is_on_the_bonus_only(): void
    {
        // salary 8,000,000 + bonus 4,000,000 = 12,000,000 falls in the 10% row, applied to the bonus only: PPh-21 400,000
        [$trn, $biodata] = $this->biodata(
            [['T01', 'Income', 'Bonus & Allowance Item'], ['D04', 'Deduction', 'PPh-21']],
            [['I01', 'Netto'], ['T01', 'Netto']],
            ['I01' => 8000000],
            [[0, 10000000, 5.0], [10000001, 99999999, 10.0]]
        );

        $hasil = $this->estimasi($trn, $biodata, 4000000);

        $this->assertSame([['kode_komponen_gaji' => 'D04', 'upah' => 400000, 'take_home_pay' => 1]], $hasil["detail"]);
        $this->assertSame(4000000, $hasil["total_income"]);
        $this->assertSame(400000, $hasil["total_deduction"]);
        $this->assertSame(3600000, $hasil["total_thp"]);
    }

    public function test_salary_is_not_part_of_the_totals_or_the_lines(): void
    {
        [$trn, $biodata] = $this->biodata(
            [['T01', 'Income', 'Bonus & Allowance Item'], ['D04', 'Deduction', 'PPh-21']],
            [['I01', 'Netto'], ['T01', 'Netto']],
            ['I01' => 8000000],
            [[0, 99999999, 10.0]]
        );

        $hasil = $this->estimasi($trn, $biodata, 4000000);

        $this->assertSame(['D04'], array_column($hasil["detail"], 'kode_komponen_gaji'));
        $this->assertSame(4000000, $hasil["total_income"]);
    }

    public function test_a_group_without_a_tax_component_saves_no_tax_line(): void
    {
        [$trn, $biodata] = $this->biodata(
            [['T01', 'Income', 'Bonus & Allowance Item']],
            [['I01', 'Netto'], ['T01', 'Netto']],
            ['I01' => 8000000],
            [[0, 99999999, 10.0]]
        );

        $hasil = $this->estimasi($trn, $biodata, 4000000);

        $this->assertSame([], $hasil["detail"]);
        $this->assertSame(4000000, $hasil["total_income"]);
        $this->assertSame(0, $hasil["total_deduction"]);
        $this->assertSame(4000000, $hasil["total_thp"]);
    }

    public function test_no_ptkp_means_no_tax_line(): void
    {
        [$trn, $biodata] = $this->biodata(
            [['T01', 'Income', 'Bonus & Allowance Item'], ['D04', 'Deduction', 'PPh-21']],
            [['I01', 'Netto'], ['T01', 'Netto']],
            ['I01' => 8000000],
            [[0, 99999999, 10.0]],
            [],
            0,
            '2026-01-01',
            false
        );

        $this->assertSame([], $this->estimasi($trn, $biodata, 4000000)["detail"]);
    }

    public function test_only_components_mapped_in_the_pph_template_are_taxed(): void
    {
        // I02 is not mapped, so only I01 8,000,000 + bonus 4,000,000 = 12,000,000 picks the 10% row, applied to the bonus: 400,000
        [$trn, $biodata] = $this->biodata(
            [['T01', 'Income', 'Bonus & Allowance Item'], ['D04', 'Deduction', 'PPh-21']],
            [['I01', 'Netto'], ['T01', 'Netto']],
            ['I01' => 8000000, 'I02' => 50000000],
            [[0, 20000000, 10.0], [20000001, 999999999, 30.0]]
        );

        $this->assertSame(400000,$this->estimasi($trn, $biodata, 4000000)["detail"][0]["upah"]);
    }

    public function test_rapel_is_added_when_the_salary_row_has_rapel_flag(): void
    {
        // unpaid older salary 10,000,000 joins the rate: 8,000,000 + 10,000,000 + 4,000,000 = 22,000,000 picks 20%, applied to the bonus: 800,000
        [$trn, $biodata] = $this->biodata(
            [['T01', 'Income', 'Bonus & Allowance Item'], ['D04', 'Deduction', 'PPh-21']],
            [['I01', 'Netto'], ['T01', 'Netto']],
            ['I01' => 8000000],
            [[0, 20000000, 10.0], [20000001, 999999999, 20.0]],
            ['I01' => 10000000],
            1
        );

        $this->assertSame(800000,$this->estimasi($trn, $biodata, 4000000)["detail"][0]["upah"]);
    }

    public function test_rapel_is_added_when_the_start_date_is_after_last_month_cutoff(): void
    {
        [$trn, $biodata] = $this->biodata(
            [['T01', 'Income', 'Bonus & Allowance Item'], ['D04', 'Deduction', 'PPh-21']],
            [['I01', 'Netto'], ['T01', 'Netto']],
            ['I01' => 8000000],
            [[0, 20000000, 10.0], [20000001, 999999999, 20.0]],
            ['I01' => 10000000],
            0,
            '2026-11-01'
        );

        $this->assertSame(800000,$this->estimasi($trn, $biodata, 4000000)["detail"][0]["upah"]);
    }

    public function test_rapel_is_left_out_without_the_flag_and_with_an_old_start_date(): void
    {
        [$trn, $biodata] = $this->biodata(
            [['T01', 'Income', 'Bonus & Allowance Item'], ['D04', 'Deduction', 'PPh-21']],
            [['I01', 'Netto'], ['T01', 'Netto']],
            ['I01' => 8000000],
            [[0, 20000000, 10.0], [20000001, 999999999, 20.0]],
            ['I01' => 10000000]
        );

        $this->assertSame(400000,$this->estimasi($trn, $biodata, 4000000)["detail"][0]["upah"]);
    }

    public function test_gross_up_gives_a_tax_allowance_that_covers_the_tax(): void
    {
        // flat 5%: allowance t = 5% of (bonus + t), bonus 4,000,000 gives t = 210,526 (the 5,500,000 salary only picks the rate, it is not taxed)
        [$trn, $biodata] = $this->biodata(
            [['T01', 'Income', 'Bonus & Allowance Item'], ['D04', 'Deduction', 'PPh-21'], ['I52', 'Income', 'Tunjangan PPh-21']],
            [['I01', 'Gross Up'], ['T01', 'Gross Up']],
            ['I01' => 5500000],
            [[0, 999999999, 5.0]]
        );

        $hasil = $this->estimasi($trn, $biodata, 4000000);
        $upah = array_column($hasil["detail"], 'upah', 'kode_komponen_gaji');

        $this->assertEqualsWithDelta(210526, $upah["D04"], 5);
        $this->assertSame($upah["D04"], $upah["I52"]);
        $this->assertSame(4000000 + $upah["I52"], $hasil["total_income"]);
        $this->assertSame($upah["D04"], $hasil["total_deduction"]);
    }

    public function test_salary_lines_from_hitung_gaji_replace_the_saved_last_month_lines(): void
    {
        // no saved lines of last month: 8,000,000 from hitung_gaji + bonus 4,000,000 = 12,000,000 picks 10%, applied to the bonus: 400,000
        [$trn, $biodata] = $this->biodata(
            [['T01', 'Income', 'Bonus & Allowance Item'], ['D04', 'Deduction', 'PPh-21']],
            [['I01', 'Netto'], ['T01', 'Netto']],
            [],
            [[0, 10000000, 5.0], [10000001, 99999999, 10.0]]
        );

        $baris = (object) ['kode_komponen_gaji' => 'I01', 'upah' => 8000000, 'komponen_gaji' => $this->komponenGaji('I01', 'Income', 'Salary')];
        $hasil = (new BonusThrPajakEstimator())->estimasi(
            $trn,
            $biodata,
            [['kode_komponen_gaji' => 'T01', 'upah' => 4000000, 'take_home_pay' => 1]],
            Carbon::parse('2026-11-15'),
            Carbon::parse('2026-10-15'),
            new Collection([$baris])
        );

        $this->assertSame(400000, $hasil["detail"][0]["upah"]);
    }

    public function test_last_month_counts_as_saved_only_when_the_row_has_lines(): void
    {
        [, $biodata] = $this->biodata([['T01', 'Income', 'Bonus & Allowance Item']], [], ['I01' => 8000000], []);
        [, $biodata_kosong] = $this->biodata([['T01', 'Income', 'Bonus & Allowance Item']], [], [], []);
        $estimator = new BonusThrPajakEstimator();

        $this->assertTrue($estimator->adaGajiBulanLalu($biodata, Carbon::parse('2026-10-15')));
        $this->assertFalse($estimator->adaGajiBulanLalu($biodata_kosong, Carbon::parse('2026-10-15')));
        $this->assertFalse($estimator->adaGajiBulanLalu($biodata, Carbon::parse('2026-09-15')));
    }
}
