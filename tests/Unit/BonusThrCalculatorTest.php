<?php

namespace Tests\Unit;

use App\Models\BiodataModel;
use App\Models\GrupTunjanganModel;
use App\Models\KomponenGajiModel;
use App\Models\KomponenTunjanganModel;
use App\Models\TemplateGajiModel;
use App\Models\TrnKomponenGajiModel;
use App\Models\TrnPenyesuaianGajiModel;
use App\Models\TrnTemplateGajiModel;
use App\Models\TrnTunjanganModel;
use App\Models\TunjanganModel;
use App\Services\BonusThrCalculator;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Collection;
use Tests\TestCase;

/**
 * Models are built in memory, nothing reads or writes the database.
 */
class BonusThrCalculatorTest extends TestCase
{
    /**
     * @param array<int, array<string, mixed>> $komponen_tunjangan
     * @param array<string, float|int> $sk_gaji kode => upah
     * @param array<string, float|int> $penyesuaian kode => upah
     */
    private function trnTunjangan(
        string $tanggal_bergabung,
        array $komponen_tunjangan,
        array $sk_gaji,
        array $penyesuaian = [],
        bool $dengan_template = true,
        string $acuan = 'Join Date',
        string $tanggal_sk = '2026-01-01'
    ): TrnTunjanganModel {
        $komponen = new Collection();
        foreach ($komponen_tunjangan as $item) {
            $komponen_gaji = (new KomponenGajiModel())->forceFill(['kode' => $item["kode"], 'type' => $item["gaji_type"] ?? 'Bonus & Allowance Item', 'take_home_pay' => 1]);

            $model = (new KomponenTunjanganModel())->forceFill([
                'kode_komponen_gaji' => $item["kode"],
                'type' => $item["type"] ?? 'Formula',
                'formula' => $item["formula"] ?? null,
            ]);
            $model->setRelation('komponen_gaji', $komponen_gaji);
            $komponen->push($model);
        }

        $grup = (new GrupTunjanganModel())->forceFill(['id' => 3, 'nama' => 'Natal']);
        $grup->setRelation('komponen_tunjangan', $komponen);
        $grup->setRelation('tunjangan', (new TunjanganModel())->forceFill(['acuan_tanggal_tunjangan' => $acuan]));

        $komponen_sk = new Collection();
        $id = 1;
        foreach ($sk_gaji as $kode => $upah) {
            $komponen_sk->push((new TrnKomponenGajiModel())->forceFill(['id' => $id++, 'kode_komponen_gaji' => $kode, 'upah' => $upah, 'tanggal_efektif' => $tanggal_sk]));
        }

        $adjustment = new Collection();
        foreach ($penyesuaian as $kode => $upah) {
            $adjustment->push((new TrnPenyesuaianGajiModel())->forceFill(['kode_komponen_gaji' => $kode, 'upah' => $upah, 'tanggal_periode' => '2026-11-15']));
        }

        $biodata = (new BiodataModel())->forceFill(['nik' => '2026000001', 'tanggal_bergabung' => $tanggal_bergabung]);
        $biodata->setRelation('trn_penyesuaian_gaji', $adjustment);
        if ($dengan_template) {
            $template = new TrnTemplateGajiModel();
            $template->setRelation('trn_komponen_gaji', $komponen_sk);
            $biodata->setRelation('trn_template_gaji', $template);
        } else {
            $biodata->setRelation('trn_template_gaji', null);
        }

        $trn = (new TrnTunjanganModel())->forceFill(['id' => 40, 'nik' => '2026000001', 'tanggal_periode' => '2026-11-15', 'tanggal_bergabung' => $tanggal_bergabung]);
        $trn->setRelation('grup_tunjangan', $grup);
        $trn->setRelation('biodata', $biodata);

        return $trn;
    }

    public function test_thr_is_prorated_by_days_from_the_join_date_to_the_inputted_date(): void
    {
        // joined 1 Aug 26, inputted date 15 Nov 26: 31 + 30 + 31 + 15 = 107 days, 107/365 of 2,200,000
        $trn = $this->trnTunjangan('2026-08-01', [['kode' => 'T01', 'formula' => 'I01+I02']], ['I01' => 2000000, 'I02' => 200000]);

        $hasil = (new BonusThrCalculator())->hitung($trn, $trn->biodata, Carbon::parse('2026-11-15'));

        $this->assertSame(['kode_komponen_gaji' => 'T01', 'upah' => 644932.0, 'take_home_pay' => 1], $hasil[0]);
    }

    public function test_skenario_1_joined_5_july_and_inputted_25_december_is_174_over_365(): void
    {
        // 26 (Jul) + 31 + 30 + 31 + 30 + 25 = 173 days after the join day, 174 counting the join day
        $trn = $this->trnTunjangan('2026-07-05', [['kode' => 'T01', 'formula' => 'I01']], ['I01' => 15000000]);

        $hasil = (new BonusThrCalculator())->hitung($trn, $trn->biodata, Carbon::parse('2026-12-25'));

        $this->assertSame(round(15000000 * 174 / 365), $hasil[0]["upah"]);
    }

    public function test_the_year_has_366_days_in_a_leap_year(): void
    {
        // 1 Jul 28 to 31 Dec 28 is 184 days, 184/366 of 3,660,000 is exactly 1,840,000 (184/365 would not be)
        $trn = $this->trnTunjangan('2028-07-01', [['kode' => 'T01', 'formula' => 'I01']], ['I01' => 3660000]);

        $hasil = (new BonusThrCalculator())->hitung($trn, $trn->biodata, Carbon::parse('2028-12-31'));

        $this->assertSame(1840000.0, $hasil[0]["upah"]);
    }

    public function test_start_date_group_counts_from_the_first_salary_decree_not_the_join_date(): void
    {
        // join date 1 Jan 25 is ignored, the first salary decree is 5 Jul 26: 174 days to 25 Dec 26
        $trn = $this->trnTunjangan('2025-01-01', [['kode' => 'T01', 'formula' => 'I01']], ['I01' => 15000000], [], true, 'Start Date', '2026-07-05');

        $hasil = (new BonusThrCalculator())->hitung($trn, $trn->biodata, Carbon::parse('2026-12-25'));

        $this->assertSame(round(15000000 * 174 / 365), $hasil[0]["upah"]);
    }

    public function test_join_date_group_ignores_the_salary_decree_date(): void
    {
        $trn = $this->trnTunjangan('2026-07-05', [['kode' => 'T01', 'formula' => 'I01']], ['I01' => 15000000], [], true, 'Join Date', '2026-01-01');

        $hasil = (new BonusThrCalculator())->hitung($trn, $trn->biodata, Carbon::parse('2026-12-25'));

        $this->assertSame(round(15000000 * 174 / 365), $hasil[0]["upah"]);
    }

    public function test_a_group_without_setting_counts_from_the_join_date(): void
    {
        $trn = $this->trnTunjangan('2026-07-05', [['kode' => 'T01', 'formula' => 'I01']], ['I01' => 15000000]);
        $trn->grup_tunjangan->setRelation('tunjangan', null);

        $hasil = (new BonusThrCalculator())->hitung($trn, $trn->biodata, Carbon::parse('2026-12-25'));

        $this->assertSame(round(15000000 * 174 / 365), $hasil[0]["upah"]);
    }

    public function test_thr_is_nothing_before_the_start_and_not_more_than_a_full_year_after_it(): void
    {
        $sebelum = $this->trnTunjangan('2026-12-01', [['kode' => 'T01', 'formula' => 'I01']], ['I01' => 1000000]);
        $this->assertSame(0.0, (new BonusThrCalculator())->hitung($sebelum, $sebelum->biodata, Carbon::parse('2026-11-30'))[0]["upah"]);

        $lama = $this->trnTunjangan('2024-06-02', [['kode' => 'T01', 'formula' => 'I01']], ['I01' => 1000000]);
        $this->assertSame(1000000.0, (new BonusThrCalculator())->hitung($lama, $lama->biodata, Carbon::parse('2026-12-25'))[0]["upah"]);
    }

    public function test_thr_is_not_prorated_after_twelve_months_and_formula_can_subtract(): void
    {
        $trn = $this->trnTunjangan('2024-06-02', [['kode' => 'T01', 'formula' => 'I01+I02-I03']], ['I01' => 5000000, 'I02' => 1500000, 'I03' => 500000]);

        $hasil = (new BonusThrCalculator())->hitung($trn, $trn->biodata, Carbon::parse('2026-11-15'));

        $this->assertSame(6000000.0, $hasil[0]["upah"]);
    }

    public function test_component_without_formula_is_taken_from_the_salary_decree(): void
    {
        $trn = $this->trnTunjangan('2024-06-02', [['kode' => 'T04', 'formula' => null]], ['T04' => 625000]);

        $hasil = (new BonusThrCalculator())->hitung($trn, $trn->biodata, Carbon::parse('2026-11-15'));

        $this->assertSame(625000.0, $hasil[0]["upah"]);
    }

    public function test_editable_bonus_comes_from_the_salary_adjustment_and_is_not_prorated(): void
    {
        // joined this month, still gets the full adjustment amount
        $trn = $this->trnTunjangan('2026-11-01', [['kode' => 'B01', 'type' => 'Editable']], [], ['B01' => 10000000]);

        $hasil = (new BonusThrCalculator())->hitung($trn, $trn->biodata, Carbon::parse('2026-11-15'));

        $this->assertSame(10000000.0, $hasil[0]["upah"]);
    }

    public function test_pph21_components_are_not_calculated(): void
    {
        $trn = $this->trnTunjangan('2024-06-02', [
            ['kode' => 'T01', 'formula' => 'I01'],
            ['kode' => 'P21', 'type' => 'PPh-21'],
        ], ['I01' => 1000000]);

        $hasil = (new BonusThrCalculator())->hitung($trn, $trn->biodata, Carbon::parse('2026-11-15'));

        $this->assertSame(['T01'], array_column($hasil, 'kode_komponen_gaji'));
    }

    public function test_preview_leaves_out_zero_amounts_like_posting_does(): void
    {
        $trn = $this->trnTunjangan('2024-06-02', [
            ['kode' => 'T01', 'formula' => 'I01'],
            ['kode' => 'T04', 'formula' => 'I99'],
        ], ['I01' => 1000000]);

        $hasil = (new BonusThrCalculator())->preview($trn, Carbon::parse('2026-11-15'));

        $this->assertSame(['T01'], array_column($hasil, 'kode_komponen_gaji'));
    }

    public function test_preview_is_empty_for_an_employee_without_salary_template(): void
    {
        $trn = $this->trnTunjangan('2024-06-02', [['kode' => 'T01', 'formula' => 'I01']], [], [], false);

        $this->assertSame([], (new BonusThrCalculator())->preview($trn, Carbon::parse('2026-11-15')));
    }

    public function test_biodata_relations_cover_what_the_formula_reads(): void
    {
        $relasi = (new BonusThrCalculator())->biodataRelations(Carbon::parse('2026-11-15'));

        $this->assertSame(['trn_penyesuaian_gaji', 'trn_template_gaji', 'trn_gaji_final'], array_keys($relasi));
    }
}
