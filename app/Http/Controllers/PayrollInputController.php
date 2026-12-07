<?php

namespace App\Http\Controllers;

use App\Models\BiayaJabatanModel;
use App\Models\BPJSKesehatanDetailDateModel;
use App\Models\BPJSKesehatanDetailModel;
use App\Models\BPJSKesehatanFormulaModel;
use App\Models\BPJSKesehatanModel;
use App\Models\BPJSKomponenGajiModel;
use App\Models\BPJSTKDetailDateModel;
use App\Models\BPJSTKDetailModel;
use App\Models\BPJSTKFormulaModel;
use App\Models\BPJSTKJobLevelModel;
use App\Models\BPJSTKModel;
use App\Models\EliminasiPinjamanModel;
use App\Models\GrupKomponenGajiModel;
use App\Models\GrupTunjanganModel;
use App\Models\KomponenGajiModel;
use App\Models\KomponenPPHModel;
use App\Models\KomponenTunjanganModel;
use App\Models\KPPDetailModel;
use App\Models\KPPModel;
use App\Models\BiodataModel;
use App\Models\KriteriaGajiDetailModel;
use App\Models\KriteriaGajiModel;
use App\Models\KriteriaTemplateGajiModel;
use App\Models\KriteriaTunjanganModel;
use App\Models\NPPBPJSKesDetailModel;
use App\Models\NPPBPJSKesModel;
use App\Models\NPPBPJSTKDetailModel;
use App\Models\NPPBPJSTKModel;
use App\Models\NPWPPerusahaanModel;
use App\Models\PelanggaranKomponenGajiDetailModel;
use App\Models\PelanggaranKomponenGajiModel;
use App\Models\PerusahaanModel;
use App\Models\PinjamanKomponenGajiModel;
use App\Models\PPHPajakModel;
use App\Models\PPHPesangonModel;
use App\Models\PPHTemplateDetailKriteriaModel;
use App\Models\PPHTemplateDetailModel;
use App\Models\PPHTemplateModel;
use App\Models\PPHTERModel;
use App\Models\PTKPModel;
use App\Models\TemplateGajiDetailModel;
use App\Models\TemplateGajiModel;
use App\Models\TingkatJabatanModel;
use App\Models\TingkatPeringatanModel;
use App\Models\TipeKaryawanModel;
use App\Models\TipePinjamanModel;
use App\Models\TrnDetailPerusahaanModel;
use App\Models\TunjanganModel;
use App\Models\TunjanganPrestasiModel;
use App\Models\UMRModel;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

class PayrollInputController extends BaseController
{
    public function insert_payroll_biaya_jabatan(Request $request)
    {
        $input = $request->all();

        $tanggal_awal = $input['tanggal_awal'] ?? '';
        $persentase = $input['persentase'] ?? '';
        $maximum_biaya = $input['maximum_biaya'] ?? '';

        if ($tanggal_awal === '' || $persentase === '' || $maximum_biaya === '') {
            $res['message'] = 'Tanggal awal, persentase, and maximum biaya is required!';
            return $this->jsonFalse($res);
        }

        $token = $request->bearerToken();
        $nik = $this->getNik($token);

        $model = new BiayaJabatanModel();

        $message = $this->fill_biaya_jabatan($model, $input);
        if ($message !== null) {
            $res['message'] = $message;
            return $this->jsonFalse($res);
        }

        $model->created_at = Carbon::now()->format('Y-m-d H:i:s');
        $model->updated_at = Carbon::now()->format('Y-m-d H:i:s');
        $model->created_by = $nik;
        $model->updated_by = $nik;

        $model->save();

        $res['message'] = 'Biaya jabatan created successfully';
        return $this->jsonTrue($res);
    }

    public function update_payroll_biaya_jabatan(Request $request)
    {
        $input = $request->all();

        $id = $input['id'] ?? '';
        $tanggal_awal = $input['tanggal_awal'] ?? '';
        $persentase = $input['persentase'] ?? '';
        $maximum_biaya = $input['maximum_biaya'] ?? '';

        if ($id === '' || $tanggal_awal === '' || $persentase === '' || $maximum_biaya === '') {
            $res['message'] = 'ID, tanggal awal, persentase, and maximum biaya is required!';
            return $this->jsonFalse($res);
        }

        $token = $request->bearerToken();
        $nik = $this->getNik($token);

        $model = BiayaJabatanModel::where('id', $id)->first();

        if (!$model) {
            $res['message'] = 'Biaya jabatan not found';
            return $this->jsonFalse($res);
        }

        $message = $this->fill_biaya_jabatan($model, $input);
        if ($message !== null) {
            $res['message'] = $message;
            return $this->jsonFalse($res);
        }

        $model->updated_by = $nik;
        $model->updated_at = Carbon::now()->format('Y-m-d H:i:s');
        $model->save();

        $res['message'] = 'Biaya jabatan updated successfully';
        return $this->jsonTrue($res);
    }

    ## Copies only mst_biaya_jabatan columns that are sent (empty tanggal_akhir = no end, aktif not sent = unchanged, 1 on a new row). Returns the error message or null
    private function fill_biaya_jabatan(BiayaJabatanModel $model, array $input): ?string
    {
        $message = $this->validate_aktif($input);
        if ($message !== null) {
            return $message;
        }

        foreach (['tanggal_awal', 'tanggal_akhir', 'persentase', 'maximum_biaya', 'aktif'] as $key) {
            if (array_key_exists($key, $input)) {
                $model->{$key} = $key === 'tanggal_akhir' && $input[$key] === '' ? null : $input[$key];
            }
        }

        if ($model->tanggal_akhir !== null && $model->tanggal_akhir < $model->tanggal_awal) {
            return 'Tanggal akhir must be on or after tanggal awal!';
        }

        return null;
    }

    public function insert_payroll_bpjs_kes(Request $request)
    {
        $input = $request->all();

        ## premi_maks, perusahaan and karyawan are in mst_bpjs_kes_detail_date, see insert_payroll_bpjs_kes_detail_date
        $kode = $input['kode'] ?? '';
        $nama = $input['nama'] ?? '';
        $tipe_bpjs = $input['tipe_bpjs'] ?? 'by Current Salary';

        if ($kode === '' || $nama === '') {
            $res['message'] = 'Kode and nama is required!';
            return $this->jsonFalse($res);
        }
        if (!in_array($tipe_bpjs, ['by Actual Salary', 'by Current Salary'])) {
            $res['message'] = 'Tipe BPJS is invalid!';
            return $this->jsonFalse($res);
        }
        if (BPJSKesehatanModel::where('kode', $kode)->exists()) {
            $res['message'] = 'Kode already exists!';
            return $this->jsonFalse($res);
        }

        $token = $request->bearerToken();
        $nik = $this->getNik($token);

        $model = new BPJSKesehatanModel();

        $model->kode = $kode;
        $model->nama = $nama;
        $model->tipe_bpjs = $tipe_bpjs;
        $model->aktif = $input['aktif'] ?? 1;
        $model->created_at = Carbon::now()->format('Y-m-d H:i:s');
        $model->updated_at = Carbon::now()->format('Y-m-d H:i:s');
        $model->created_by = $nik;
        $model->updated_by = $nik;

        $model->save();

        $res['message'] = 'BPJS Kesehatan created successfully';
        return $this->jsonTrue($res);
    }

    public function update_payroll_bpjs_kes(Request $request)
    {
        $input = $request->all();

        ## premi_maks, perusahaan and karyawan are in mst_bpjs_kes_detail_date, see update_payroll_bpjs_kes_detail_date
        $kode = $input['kode'] ?? '';
        $nama = $input['nama'] ?? '';
        $tipe_bpjs = $input['tipe_bpjs'] ?? 'by Current Salary';

        if ($kode === '' || $nama === '') {
            $res['message'] = 'Kode and nama is required!';
            return $this->jsonFalse($res);
        }
        if (!in_array($tipe_bpjs, ['by Actual Salary', 'by Current Salary'])) {
            $res['message'] = 'Tipe BPJS is invalid!';
            return $this->jsonFalse($res);
        }

        $token = $request->bearerToken();
        $nik = $this->getNik($token);

        $model = BPJSKesehatanModel::where('kode', $kode)->first();

        if (!$model) {
            $res['message'] = 'BPJS Kesehatan not found';
            return $this->jsonFalse($res);
        }

        $model->nama = $nama;
        $model->tipe_bpjs = $tipe_bpjs;
        $model->aktif = $input['aktif'] ?? 1;
        $model->updated_by = $nik;
        $model->updated_at = Carbon::now()->format('Y-m-d H:i:s');
        $model->save();

        $res['message'] = 'BPJS Kesehatan updated successfully';
        return $this->jsonTrue($res);
    }

    ## Rate of a BPJS Kesehatan from tanggal_efektif, one row per kode_bpjs and tanggal_efektif
    ## tanggal_akhir is optional, empty means it has no end (2999-12-31, same default as mst_bpjs_tk_detail_date)
    public function insert_payroll_bpjs_kes_detail_date(Request $request)
    {
        $input = $request->all();

        $kode_bpjs = $input['kode_bpjs'] ?? '';
        $tanggal_efektif = $input['tanggal_efektif'] ?? '';
        $tanggal_akhir = $input['tanggal_akhir'] ?? '';
        $premi_maks = $input['premi_maks'] ?? '';
        $perusahaan = $input['perusahaan'] ?? '';
        $karyawan = $input['karyawan'] ?? '';
        $min_gaji = $input['min_gaji'] ?? '';

        if ($kode_bpjs === '' || $tanggal_efektif === '' || $premi_maks === '' || $perusahaan === '' || $karyawan === '' || $min_gaji === '') {
            $res['message'] = 'Kode BPJS, tanggal efektif, premi maks, perusahaan, karyawan, and min gaji is required!';
            return $this->jsonFalse($res);
        }

        $tanggal_efektif = $this->normalizeDate($tanggal_efektif, $reason);
        if ($tanggal_efektif === false) {
            $res['message'] = 'Tanggal efektif is invalid, ' . $reason;
            return $this->jsonFalse($res);
        }

        $tanggal_akhir = $tanggal_akhir === '' ? '2999-12-31' : $this->normalizeDate($tanggal_akhir, $reason);
        if ($tanggal_akhir === false) {
            $res['message'] = 'Tanggal akhir is invalid, ' . $reason;
            return $this->jsonFalse($res);
        }
        if ($tanggal_akhir < $tanggal_efektif) {
            $res['message'] = 'Tanggal akhir must be on or after tanggal efektif!';
            return $this->jsonFalse($res);
        }

        if (!is_numeric($premi_maks) || !is_numeric($perusahaan) || !is_numeric($karyawan) || !is_numeric($min_gaji)) {
            $res['message'] = 'Premi maks, perusahaan, karyawan, and min gaji must be a number!';
            return $this->jsonFalse($res);
        }
        if (!BPJSKesehatanModel::where('kode', $kode_bpjs)->exists()) {
            $res['message'] = 'Kode BPJS Kesehatan not found!';
            return $this->jsonFalse($res);
        }
        if (BPJSKesehatanDetailDateModel::where('kode_bpjs', $kode_bpjs)->where('tanggal_efektif', $tanggal_efektif)->exists()) {
            $res['message'] = 'BPJS Kesehatan rate for tanggal efektif ' . $tanggal_efektif . ' already exists!';
            return $this->jsonFalse($res);
        }

        $token = $request->bearerToken();
        $nik = $this->getNik($token);

        $model = new BPJSKesehatanDetailDateModel();

        $model->kode_bpjs = $kode_bpjs;
        $model->tanggal_efektif = $tanggal_efektif;
        $model->tanggal_akhir = $tanggal_akhir;
        $model->premi_maks = $premi_maks;
        $model->perusahaan = $perusahaan;
        $model->karyawan = $karyawan;
        $model->min_gaji = $min_gaji;
        $model->created_at = Carbon::now()->format('Y-m-d H:i:s');
        $model->updated_at = Carbon::now()->format('Y-m-d H:i:s');
        $model->created_by = $nik;
        $model->updated_by = $nik;

        $model->save();

        $res['message'] = 'BPJS Kesehatan detail date created successfully';
        return $this->jsonTrue($res);
    }

    public function update_payroll_bpjs_kes_detail_date(Request $request)
    {
        $input = $request->all();

        $id = $input['id'] ?? '';
        $premi_maks = $input['premi_maks'] ?? '';
        $perusahaan = $input['perusahaan'] ?? '';
        $karyawan = $input['karyawan'] ?? '';
        $min_gaji = $input['min_gaji'] ?? '';

        if ($id === '' || $premi_maks === '' || $perusahaan === '' || $karyawan === '' || $min_gaji === '') {
            $res['message'] = 'ID, premi maks, perusahaan, karyawan, and min gaji is required!';
            return $this->jsonFalse($res);
        }
        if (!is_numeric($premi_maks) || !is_numeric($perusahaan) || !is_numeric($karyawan) || !is_numeric($min_gaji)) {
            $res['message'] = 'Premi maks, perusahaan, karyawan, and min gaji must be a number!';
            return $this->jsonFalse($res);
        }

        $token = $request->bearerToken();
        $nik = $this->getNik($token);

        $model = BPJSKesehatanDetailDateModel::where('id', $id)->first();

        if (!$model) {
            $res['message'] = 'BPJS Kesehatan detail date not found';
            return $this->jsonFalse($res);
        }
        if (BPJSKesehatanDetailDateModel::where('kode_bpjs', $model->kode_bpjs)->where('tanggal_efektif', '>', $model->tanggal_efektif)->exists()) {
            $res['message'] = 'Only the latest BPJS Kesehatan rate can be updated!';
            return $this->jsonFalse($res);
        }

        $this->update_detail_date_history($model, [
            "premi_maks" => $premi_maks,
            "perusahaan" => $perusahaan,
            "karyawan" => $karyawan,
            "min_gaji" => $min_gaji,
        ], $nik);

        $res['message'] = 'BPJS Kesehatan detail date updated successfully';
        return $this->jsonTrue($res);
    }

    ## Update of a BPJS rate (mst_bpjs_kes_detail_date / mst_bpjs_tk_detail_date) keeps the history:
    ## the current row ends at the last day of last month, a new row with $values starts the 1st of this month until 2999-12-31
    ## A row that already starts this month or later is updated in place, ending it last month would end it before it starts
    private function update_detail_date_history($model, array $values, $nik)
    {
        $first_of_month = Carbon::now()->firstOfMonth();

        if (Carbon::parse($model->tanggal_efektif)->gte($first_of_month)) {
            foreach ($values as $key => $value) {
                $model->{$key} = $value;
            }

            $model->updated_by = $nik;
            $model->updated_at = Carbon::now()->format('Y-m-d H:i:s');
            $model->save();
            return;
        }

        try {
            DB::beginTransaction();

            ## Copy before ending the current row, so the new row keeps the kode and the values that are not changed
            $new_model = $model->replicate();

            $model->tanggal_akhir = Carbon::now()->subMonthNoOverflow()->lastOfMonth()->format('Y-m-d');
            $model->updated_by = $nik;
            $model->updated_at = Carbon::now()->format('Y-m-d H:i:s');
            $model->save();

            foreach ($values as $key => $value) {
                $new_model->{$key} = $value;
            }

            $new_model->tanggal_efektif = $first_of_month->format('Y-m-d');
            $new_model->tanggal_akhir = '2999-12-31';
            $new_model->created_at = Carbon::now()->format('Y-m-d H:i:s');
            $new_model->updated_at = Carbon::now()->format('Y-m-d H:i:s');
            $new_model->created_by = $nik;
            $new_model->updated_by = $nik;
            $new_model->save();

            DB::commit();
        } catch (Throwable $e) {
            DB::rollBack();
            throw $e;
        }
    }

    public function insert_payroll_bpjs_kes_detail(Request $request)
    {
        $input = $request->all();

        $kode_bpjs_kes = $input['kode_bpjs_kes'] ?? '';
        $kode_tingkat_jabatan = $input['kode_tingkat_jabatan'] ?? '';

        if ($kode_bpjs_kes === '' || $kode_tingkat_jabatan === '') {
            $res['message'] = 'Kode BPJS Kesehatan and kode tingkat jabatan is required!';
            return $this->jsonFalse($res);
        }
        if (!BPJSKesehatanModel::where('kode', $kode_bpjs_kes)->exists()) {
            $res['message'] = 'Kode BPJS Kesehatan not found!';
            return $this->jsonFalse($res);
        }
        if (!TingkatJabatanModel::where('kode', $kode_tingkat_jabatan)->exists()) {
            $res['message'] = 'Kode tingkat jabatan not found!';
            return $this->jsonFalse($res);
        }
        if (BPJSKesehatanDetailModel::where('kode_bpjs_kes', $kode_bpjs_kes)
            ->where('kode_tingkat_jabatan', $kode_tingkat_jabatan)
            ->exists()) {
            $res['message'] = 'BPJS Kesehatan detail for this tingkat jabatan already exists!';
            return $this->jsonFalse($res);
        }

        $token = $request->bearerToken();
        $nik = $this->getNik($token);

        $model = new BPJSKesehatanDetailModel();

        foreach ($input as $key => $value) {
            $model->{$key} = $value;
        }

        $model->created_at = Carbon::now()->format('Y-m-d H:i:s');
        $model->updated_at = Carbon::now()->format('Y-m-d H:i:s');
        $model->created_by = $nik;
        $model->updated_by = $nik;

        $model->save();

        $res['message'] = 'BPJS Kesehatan detail created successfully';
        return $this->jsonTrue($res);
    }

    public function update_payroll_bpjs_kes_detail(Request $request)
    {
        $input = $request->all();

        $id = $input['id'] ?? '';
        $kode_bpjs_kes = $input['kode_bpjs_kes'] ?? '';
        $kode_tingkat_jabatan = $input['kode_tingkat_jabatan'] ?? '';

        if ($id === '' || $kode_bpjs_kes === '' || $kode_tingkat_jabatan === '') {
            $res['message'] = 'ID, kode BPJS Kesehatan, and kode tingkat jabatan is required!';
            return $this->jsonFalse($res);
        }
        if (!BPJSKesehatanModel::where('kode', $kode_bpjs_kes)->exists()) {
            $res['message'] = 'Kode BPJS Kesehatan not found!';
            return $this->jsonFalse($res);
        }
        if (!TingkatJabatanModel::where('kode', $kode_tingkat_jabatan)->exists()) {
            $res['message'] = 'Kode tingkat jabatan not found!';
            return $this->jsonFalse($res);
        }

        $token = $request->bearerToken();
        $nik = $this->getNik($token);

        $model = BPJSKesehatanDetailModel::where('id', $id)->first();

        if (!$model) {
            $res['message'] = 'BPJS Kesehatan detail not found';
            return $this->jsonFalse($res);
        }

        if (BPJSKesehatanDetailModel::where('kode_bpjs_kes', $kode_bpjs_kes)
            ->where('kode_tingkat_jabatan', $kode_tingkat_jabatan)
            ->where('id', '!=', $id)
            ->exists()) {
            $res['message'] = 'BPJS Kesehatan detail for this tingkat jabatan already exists!';
            return $this->jsonFalse($res);
        }

        foreach ($input as $key => $value) {
            $model->{$key} = $value;
        }

        $model->updated_by = $nik;
        $model->updated_at = Carbon::now()->format('Y-m-d H:i:s');
        $model->save();

        $res['message'] = 'BPJS Kesehatan detail updated successfully';
        return $this->jsonTrue($res);
    }

    public function insert_payroll_bpjs_kes_formula(Request $request)
    {
        $input = $request->all();

        $kode_template_gaji = $input['kode_template_gaji'] ?? '';
        $kode_bpjs_kes = $input['kode_bpjs_kes'] ?? '';
        $formula = $input['formula'] ?? '';

        if ($kode_template_gaji === '' || $kode_bpjs_kes === '' || $formula === '') {
            $res['message'] = 'Kode template gaji, kode BPJS Kesehatan, and formula is required!';
            return $this->jsonFalse($res);
        }
        if (!TemplateGajiModel::where('kode', $kode_template_gaji)->exists()) {
            $res['message'] = 'Kode template gaji not found!';
            return $this->jsonFalse($res);
        }
        if (!BPJSKesehatanModel::where('kode', $kode_bpjs_kes)->exists()) {
            $res['message'] = 'Kode BPJS Kesehatan not found!';
            return $this->jsonFalse($res);
        }
        if (BPJSKesehatanFormulaModel::where('kode_template_gaji', $kode_template_gaji)->where('kode_bpjs_kes', $kode_bpjs_kes)->exists()) {
            $res['message'] = 'Formula for this template and BPJS already exists!';
            return $this->jsonFalse($res);
        }

        $token = $request->bearerToken();
        $nik = $this->getNik($token);

        $model = new BPJSKesehatanFormulaModel();

        ## Assigned per column, min_gaji moved to mst_bpjs_kes_detail_date and would fail the insert if still sent
        $model->kode_template_gaji = $kode_template_gaji;
        $model->kode_bpjs_kes = $kode_bpjs_kes;
        $model->formula = $formula;
        $model->created_at = Carbon::now()->format('Y-m-d H:i:s');
        $model->updated_at = Carbon::now()->format('Y-m-d H:i:s');
        $model->created_by = $nik;
        $model->updated_by = $nik;

        $model->save();

        $res['message'] = 'BPJS Kesehatan formula created successfully';
        return $this->jsonTrue($res);
    }

    public function update_payroll_bpjs_kes_formula(Request $request)
    {
        $input = $request->all();

        $id = $input['id'] ?? '';
        $kode_template_gaji = $input['kode_template_gaji'] ?? '';
        $kode_bpjs_kes = $input['kode_bpjs_kes'] ?? '';
        $formula = $input['formula'] ?? '';

        if ($id === '' || $kode_template_gaji === '' || $kode_bpjs_kes === '' || $formula === '') {
            $res['message'] = 'ID, kode template gaji, kode BPJS Kesehatan, and formula is required!';
            return $this->jsonFalse($res);
        }
        if (!TemplateGajiModel::where('kode', $kode_template_gaji)->exists()) {
            $res['message'] = 'Kode template gaji not found!';
            return $this->jsonFalse($res);
        }
        if (!BPJSKesehatanModel::where('kode', $kode_bpjs_kes)->exists()) {
            $res['message'] = 'Kode BPJS Kesehatan not found!';
            return $this->jsonFalse($res);
        }

        $token = $request->bearerToken();
        $nik = $this->getNik($token);

        $model = BPJSKesehatanFormulaModel::where('id', $id)->first();

        if (!$model) {
            $res['message'] = 'BPJS Kesehatan formula not found';
            return $this->jsonFalse($res);
        }
        if (BPJSKesehatanFormulaModel::where('kode_template_gaji', $kode_template_gaji)->where('kode_bpjs_kes', $kode_bpjs_kes)->where('id', '!=', $id)->exists()) {
            $res['message'] = 'Formula for this template and BPJS already exists!';
            return $this->jsonFalse($res);
        }

        ## Assigned per column, min_gaji moved to mst_bpjs_kes_detail_date and would fail the update if still sent
        $model->kode_template_gaji = $kode_template_gaji;
        $model->kode_bpjs_kes = $kode_bpjs_kes;
        $model->formula = $formula;
        $model->updated_by = $nik;
        $model->updated_at = Carbon::now()->format('Y-m-d H:i:s');
        $model->save();

        $res['message'] = 'BPJS Kesehatan formula updated successfully';
        return $this->jsonTrue($res);
    }

    public function insert_payroll_bpjs_komponen_gaji(Request $request)
    {
        $input = $request->all();

        $kode_komponen_gaji = $input['kode_komponen_gaji'] ?? '';
        $formula = $input['formula'] ?? '';

        if ($kode_komponen_gaji === '' || $formula === '') {
            $res['message'] = 'Kode komponen gaji and formula is required!';
            return $this->jsonFalse($res);
        }
        if (!KomponenGajiModel::where('kode', $kode_komponen_gaji)->exists()) {
            $res['message'] = 'Kode komponen gaji not found!';
            return $this->jsonFalse($res);
        }
        if (BPJSKomponenGajiModel::where('kode_komponen_gaji', $kode_komponen_gaji)->where('formula', $formula)->exists()) {
            $res['message'] = 'BPJS komponen gaji already exists!';
            return $this->jsonFalse($res);
        }

        $token = $request->bearerToken();
        $nik = $this->getNik($token);

        $model = new BPJSKomponenGajiModel();

        foreach ($input as $key => $value) {
            $model->{$key} = $value;
        }

        $model->created_at = Carbon::now()->format('Y-m-d H:i:s');
        $model->updated_at = Carbon::now()->format('Y-m-d H:i:s');
        $model->created_by = $nik;
        $model->updated_by = $nik;

        $model->save();

        $res['message'] = 'BPJS komponen gaji created successfully';
        return $this->jsonTrue($res);
    }

    public function update_payroll_bpjs_komponen_gaji(Request $request)
    {
        $input = $request->all();

        $id = $input['id'] ?? '';
        $kode_komponen_gaji = $input['kode_komponen_gaji'] ?? '';
        $formula = $input['formula'] ?? '';

        if ($id === '' || $kode_komponen_gaji === '' || $formula === '') {
            $res['message'] = 'ID, kode komponen gaji, and formula is required!';
            return $this->jsonFalse($res);
        }
        if (!KomponenGajiModel::where('kode', $kode_komponen_gaji)->exists()) {
            $res['message'] = 'Kode komponen gaji not found!';
            return $this->jsonFalse($res);
        }

        $token = $request->bearerToken();
        $nik = $this->getNik($token);

        $model = BPJSKomponenGajiModel::where('id', $id)->first();

        if (!$model) {
            $res['message'] = 'BPJS komponen gaji not found';
            return $this->jsonFalse($res);
        }
        if (BPJSKomponenGajiModel::where('kode_komponen_gaji', $kode_komponen_gaji)->where('formula', $formula)->where('id', '!=', $id)->exists()) {
            $res['message'] = 'BPJS komponen gaji already exists!';
            return $this->jsonFalse($res);
        }

        foreach ($input as $key => $value) {
            $model->{$key} = $value;
        }

        $model->updated_by = $nik;
        $model->updated_at = Carbon::now()->format('Y-m-d H:i:s');
        $model->save();

        $res['message'] = 'BPJS komponen gaji updated successfully';
        return $this->jsonTrue($res);
    }

    public function insert_payroll_bpjs_tk(Request $request)
    {
        $input = $request->all();

        $kode = $input['kode'] ?? '';
        $formula = $input['formula'] ?? '';
        $tipe_bpjs = $input['tipe_bpjs'] ?? 'by Actual Salary';
        $tanggal_awal = is_scalar($input['tanggal_awal'] ?? null) ? trim($input['tanggal_awal']) : '';
        $tanggal_akhir = is_scalar($input['tanggal_akhir'] ?? null) && trim($input['tanggal_akhir']) !== '' ? trim($input['tanggal_akhir']) : null;

        if ($kode === '' || $formula === '' || $tanggal_awal === '') {
            $res['message'] = 'Kode, formula and tanggal awal is required!';
            return $this->jsonFalse($res);
        }
        if (!in_array($formula, ['Highest UMP vs Salary', 'Salary Template', 'Job Level'])) {
            $res['message'] = 'Formula is invalid!';
            return $this->jsonFalse($res);
        }
        if (!in_array($tipe_bpjs, ['by Actual Salary', 'by Current Salary'])) {
            $res['message'] = 'Tipe BPJS is invalid!';
            return $this->jsonFalse($res);
        }
        if ($message = $this->validate_tanggal_berlaku($tanggal_awal, $tanggal_akhir)) {
            $res['message'] = $message;
            return $this->jsonFalse($res);
        }
        if (BPJSTKModel::where('kode', $kode)->exists()) {
            $res['message'] = 'Kode already exists!';
            return $this->jsonFalse($res);
        }

        $token = $request->bearerToken();
        $nik = $this->getNik($token);

        $model = new BPJSTKModel();

        foreach ($input as $key => $value) {
            $model->{$key} = $value;
        }

        $model->formula = $formula;
        $model->tipe_bpjs = $tipe_bpjs;
        $model->tanggal_awal = $tanggal_awal;
        $model->tanggal_akhir = $tanggal_akhir;
        $model->aktif = $input['aktif'] ?? 1;
        $model->created_at = Carbon::now()->format('Y-m-d H:i:s');
        $model->updated_at = Carbon::now()->format('Y-m-d H:i:s');
        $model->created_by = $nik;
        $model->updated_by = $nik;

        $model->save();

        $res['message'] = 'BPJS TK created successfully';
        return $this->jsonTrue($res);
    }

    public function update_payroll_bpjs_tk(Request $request)
    {
        $input = $request->all();

        $kode = $input['kode'] ?? '';
        $formula = $input['formula'] ?? '';
        $tipe_bpjs = $input['tipe_bpjs'] ?? 'by Actual Salary';

        if ($kode === '' || $formula === '') {
            $res['message'] = 'Kode and formula is required!';
            return $this->jsonFalse($res);
        }
        if (!in_array($formula, ['Highest UMP vs Salary', 'Salary Template', 'Job Level'])) {
            $res['message'] = 'Formula is invalid!';
            return $this->jsonFalse($res);
        }
        if (!in_array($tipe_bpjs, ['by Actual Salary', 'by Current Salary'])) {
            $res['message'] = 'Tipe BPJS is invalid!';
            return $this->jsonFalse($res);
        }

        $token = $request->bearerToken();
        $nik = $this->getNik($token);

        $model = BPJSTKModel::where('kode', $kode)->first();

        if (!$model) {
            $res['message'] = 'BPJS TK not found';
            return $this->jsonFalse($res);
        }

        ## Only the sent dates are changed, an empty tanggal_akhir removes the end date
        $tanggal_awal = array_key_exists('tanggal_awal', $input) ? (is_scalar($input['tanggal_awal']) ? trim($input['tanggal_awal']) : '') : (string) $model->tanggal_awal;
        $tanggal_akhir = array_key_exists('tanggal_akhir', $input) ? (is_scalar($input['tanggal_akhir']) && trim($input['tanggal_akhir']) !== '' ? trim($input['tanggal_akhir']) : null) : $model->tanggal_akhir;

        if ($tanggal_awal === '') {
            $res['message'] = 'Tanggal awal is required!';
            return $this->jsonFalse($res);
        }
        if ($message = $this->validate_tanggal_berlaku($tanggal_awal, $tanggal_akhir)) {
            $res['message'] = $message;
            return $this->jsonFalse($res);
        }

        foreach ($input as $key => $value) {
            $model->{$key} = $value;
        }

        $model->formula = $formula;
        $model->tipe_bpjs = $tipe_bpjs;
        $model->tanggal_awal = $tanggal_awal;
        $model->tanggal_akhir = $tanggal_akhir;
        $model->aktif = $input['aktif'] ?? 1;
        $model->updated_by = $nik;
        $model->updated_at = Carbon::now()->format('Y-m-d H:i:s');
        $model->save();

        $res['message'] = 'BPJS TK updated successfully';
        return $this->jsonTrue($res);
    }

    public function insert_payroll_bpjs_tk_detail(Request $request)
    {
        $input = $request->all();

        $kode_bpjs_tk = $input['kode_bpjs_tk'] ?? '';
        $id_detail_perusahaan = $input['id_detail_perusahaan'] ?? '';
        $kode_tipe_karyawan = $input['kode_tipe_karyawan'] ?? '';

        if ($kode_bpjs_tk === '' || $id_detail_perusahaan === '' || $kode_tipe_karyawan === '') {
            $res['message'] = 'Kode BPJS TK, ID detail perusahaan, and kode tipe karyawan is required!';
            return $this->jsonFalse($res);
        }
        if (!BPJSTKModel::where('kode', $kode_bpjs_tk)->exists()) {
            $res['message'] = 'Kode BPJS TK not found!';
            return $this->jsonFalse($res);
        }
        if (!TrnDetailPerusahaanModel::where('id', $id_detail_perusahaan)->exists()) {
            $res['message'] = 'ID detail perusahaan not found!';
            return $this->jsonFalse($res);
        }
        if (!TipeKaryawanModel::where('kode', $kode_tipe_karyawan)->exists()) {
            $res['message'] = 'Kode tipe karyawan not found!';
            return $this->jsonFalse($res);
        }
        if (BPJSTKDetailModel::where('kode_bpjs_tk', $kode_bpjs_tk)->where('id_detail_perusahaan', $id_detail_perusahaan)->where('kode_tipe_karyawan', $kode_tipe_karyawan)->exists()) {
            $res['message'] = 'BPJS TK detail already exists!';
            return $this->jsonFalse($res);
        }

        $token = $request->bearerToken();
        $nik = $this->getNik($token);

        $model = new BPJSTKDetailModel();

        foreach ($input as $key => $value) {
            $model->{$key} = $value;
        }

        $model->created_at = Carbon::now()->format('Y-m-d H:i:s');
        $model->updated_at = Carbon::now()->format('Y-m-d H:i:s');
        $model->created_by = $nik;
        $model->updated_by = $nik;

        $model->save();

        $res['message'] = 'BPJS TK detail created successfully';
        return $this->jsonTrue($res);
    }

    public function update_payroll_bpjs_tk_detail(Request $request)
    {
        $input = $request->all();

        $id = $input['id'] ?? '';
        $kode_bpjs_tk = $input['kode_bpjs_tk'] ?? '';
        $id_detail_perusahaan = $input['id_detail_perusahaan'] ?? '';
        $kode_tipe_karyawan = $input['kode_tipe_karyawan'] ?? '';

        if ($id === '' || $kode_bpjs_tk === '' || $id_detail_perusahaan === '' || $kode_tipe_karyawan === '') {
            $res['message'] = 'ID, kode BPJS TK, ID detail perusahaan, and kode tipe karyawan is required!';
            return $this->jsonFalse($res);
        }
        if (!BPJSTKModel::where('kode', $kode_bpjs_tk)->exists()) {
            $res['message'] = 'Kode BPJS TK not found!';
            return $this->jsonFalse($res);
        }
        if (!TrnDetailPerusahaanModel::where('id', $id_detail_perusahaan)->exists()) {
            $res['message'] = 'ID detail perusahaan not found!';
            return $this->jsonFalse($res);
        }
        if (!TipeKaryawanModel::where('kode', $kode_tipe_karyawan)->exists()) {
            $res['message'] = 'Kode tipe karyawan not found!';
            return $this->jsonFalse($res);
        }

        $token = $request->bearerToken();
        $nik = $this->getNik($token);

        $model = BPJSTKDetailModel::where('id', $id)->first();

        if (!$model) {
            $res['message'] = 'BPJS TK detail not found';
            return $this->jsonFalse($res);
        }
        if (BPJSTKDetailModel::where('kode_bpjs_tk', $kode_bpjs_tk)->where('id_detail_perusahaan', $id_detail_perusahaan)->where('kode_tipe_karyawan', $kode_tipe_karyawan)->where('id', '!=', $id)->exists()) {
            $res['message'] = 'BPJS TK detail already exists!';
            return $this->jsonFalse($res);
        }

        foreach ($input as $key => $value) {
            $model->{$key} = $value;
        }

        $model->updated_by = $nik;
        $model->updated_at = Carbon::now()->format('Y-m-d H:i:s');
        $model->save();

        $res['message'] = 'BPJS TK detail updated successfully';
        return $this->jsonTrue($res);
    }

    public function insert_payroll_bpjs_tk_detail_date(Request $request)
    {
        $input = $request->all();

        $kode_bpjs_tk = $input['kode_bpjs_tk'] ?? '';
        $tanggal_efektif = $input['tanggal_efektif'] ?? '';
        $jkk = $input['jkk'] ?? '';
        $jk = $input['jk'] ?? '';
        $jpk = $input['jpk'] ?? '';
        $jht_p = $input['jht_p'] ?? '';
        $jht_tk = $input['jht_tk'] ?? '';
        $jp_p = $input['jp_p'] ?? '';
        $jp_tk = $input['jp_tk'] ?? '';
        $min_gaji = $input['min_gaji'] ?? '';
        $maks_gaji_jp = $input['maks_gaji_jp'] ?? '';

        if ($kode_bpjs_tk === '' || $tanggal_efektif === '' || $jkk === '' || $jk === '' || $jpk === '' || $jht_p === '' || $jht_tk === '' || $jp_p === '' || $jp_tk === '' || $min_gaji === '' || $maks_gaji_jp === '') {
            $res['message'] = 'Kode BPJS TK, tanggal efektif, all rate fields, min gaji, and maks gaji JP are required!';
            return $this->jsonFalse($res);
        }
        if (!is_numeric($min_gaji) || !is_numeric($maks_gaji_jp)) {
            $res['message'] = 'Min gaji and maks gaji JP must be numeric!';
            return $this->jsonFalse($res);
        }
        if (!BPJSTKModel::where('kode', $kode_bpjs_tk)->exists()) {
            $res['message'] = 'Kode BPJS TK not found!';
            return $this->jsonFalse($res);
        }

        $token = $request->bearerToken();
        $nik = $this->getNik($token);

        $model = new BPJSTKDetailDateModel();

        foreach ($input as $key => $value) {
            $model->{$key} = $value;
        }

        $model->maks_umur_jp = $input['maks_umur_jp'] ?? 60;
        $model->created_at = Carbon::now()->format('Y-m-d H:i:s');
        $model->updated_at = Carbon::now()->format('Y-m-d H:i:s');
        $model->created_by = $nik;
        $model->updated_by = $nik;

        $model->save();

        $res['message'] = 'BPJS TK detail date created successfully';
        return $this->jsonTrue($res);
    }

    public function update_payroll_bpjs_tk_detail_date(Request $request)
    {
        $input = $request->all();

        $id = $input['id'] ?? '';
        $jkk = $input['jkk'] ?? '';
        $jk = $input['jk'] ?? '';
        $jpk = $input['jpk'] ?? '';
        $jht_p = $input['jht_p'] ?? '';
        $jht_tk = $input['jht_tk'] ?? '';
        $jp_p = $input['jp_p'] ?? '';
        $jp_tk = $input['jp_tk'] ?? '';
        $min_gaji = $input['min_gaji'] ?? '';
        $maks_gaji_jp = $input['maks_gaji_jp'] ?? '';

        if ($id === '' || $jkk === '' || $jk === '' || $jpk === '' || $jht_p === '' || $jht_tk === '' || $jp_p === '' || $jp_tk === '' || $min_gaji === '' || $maks_gaji_jp === '') {
            $res['message'] = 'ID, all rate fields, min gaji, and maks gaji JP are required!';
            return $this->jsonFalse($res);
        }
        if (!is_numeric($min_gaji) || !is_numeric($maks_gaji_jp)) {
            $res['message'] = 'Min gaji and maks gaji JP must be numeric!';
            return $this->jsonFalse($res);
        }

        $token = $request->bearerToken();
        $nik = $this->getNik($token);

        $model = BPJSTKDetailDateModel::where('id', $id)->first();

        if (!$model) {
            $res['message'] = 'BPJS TK detail date not found';
            return $this->jsonFalse($res);
        }
        if (BPJSTKDetailDateModel::where('kode_bpjs_tk', $model->kode_bpjs_tk)->where('tanggal_efektif', '>', $model->tanggal_efektif)->exists()) {
            $res['message'] = 'Only the latest BPJS TK rate can be updated!';
            return $this->jsonFalse($res);
        }

        $this->update_detail_date_history($model, [
            "jkk" => $jkk,
            "jk" => $jk,
            "jpk" => $jpk,
            "jht_p" => $jht_p,
            "jht_tk" => $jht_tk,
            "jp_p" => $jp_p,
            "jp_tk" => $jp_tk,
            "maks_umur_jp" => $input['maks_umur_jp'] ?? 60,
            "min_gaji" => $min_gaji,
            "maks_gaji_jp" => $maks_gaji_jp,
        ], $nik);

        $res['message'] = 'BPJS TK detail date updated successfully';
        return $this->jsonTrue($res);
    }

    public function insert_payroll_bpjs_tk_formula(Request $request)
    {
        $input = $request->all();

        $kode_template_gaji = $input['kode_template_gaji'] ?? '';
        $kode_bpjs_tk = $input['kode_bpjs_tk'] ?? '';
        $formula = $input['formula'] ?? '';

        if ($kode_template_gaji === '' || $kode_bpjs_tk === '' || $formula === '') {
            $res['message'] = 'Kode template gaji, kode BPJS TK, and formula is required!';
            return $this->jsonFalse($res);
        }
        if (!TemplateGajiModel::where('kode', $kode_template_gaji)->exists()) {
            $res['message'] = 'Kode template gaji not found!';
            return $this->jsonFalse($res);
        }
        if (!BPJSTKModel::where('kode', $kode_bpjs_tk)->exists()) {
            $res['message'] = 'Kode BPJS TK not found!';
            return $this->jsonFalse($res);
        }
        if (BPJSTKFormulaModel::where('kode_template_gaji', $kode_template_gaji)->where('kode_bpjs_tk', $kode_bpjs_tk)->exists()) {
            $res['message'] = 'BPJS TK formula for this template and BPJS already exists!';
            return $this->jsonFalse($res);
        }

        $token = $request->bearerToken();
        $nik = $this->getNik($token);

        $model = new BPJSTKFormulaModel();

        ## Assigned per column, min_gaji / max_gaji_jp moved to mst_bpjs_tk_detail_date and would fail the insert if still sent
        $model->kode_template_gaji = $kode_template_gaji;
        $model->kode_bpjs_tk = $kode_bpjs_tk;
        $model->formula = $formula;
        $model->created_at = Carbon::now()->format('Y-m-d H:i:s');
        $model->updated_at = Carbon::now()->format('Y-m-d H:i:s');
        $model->created_by = $nik;
        $model->updated_by = $nik;

        $model->save();

        $res['message'] = 'BPJS TK formula created successfully';
        return $this->jsonTrue($res);
    }

    public function update_payroll_bpjs_tk_formula(Request $request)
    {
        $input = $request->all();

        $id = $input['id'] ?? '';
        $kode_template_gaji = $input['kode_template_gaji'] ?? '';
        $kode_bpjs_tk = $input['kode_bpjs_tk'] ?? '';
        $formula = $input['formula'] ?? '';

        if ($id === '' || $kode_template_gaji === '' || $kode_bpjs_tk === '' || $formula === '') {
            $res['message'] = 'ID, kode template gaji, kode BPJS TK, and formula is required!';
            return $this->jsonFalse($res);
        }
        if (!TemplateGajiModel::where('kode', $kode_template_gaji)->exists()) {
            $res['message'] = 'Kode template gaji not found!';
            return $this->jsonFalse($res);
        }
        if (!BPJSTKModel::where('kode', $kode_bpjs_tk)->exists()) {
            $res['message'] = 'Kode BPJS TK not found!';
            return $this->jsonFalse($res);
        }

        $token = $request->bearerToken();
        $nik = $this->getNik($token);

        $model = BPJSTKFormulaModel::where('id', $id)->first();

        if (!$model) {
            $res['message'] = 'BPJS TK formula not found';
            return $this->jsonFalse($res);
        }
        if (BPJSTKFormulaModel::where('kode_template_gaji', $kode_template_gaji)->where('kode_bpjs_tk', $kode_bpjs_tk)->where('id', '!=', $id)->exists()) {
            $res['message'] = 'BPJS TK formula for this template and BPJS already exists!';
            return $this->jsonFalse($res);
        }

        ## Assigned per column, min_gaji / max_gaji_jp moved to mst_bpjs_tk_detail_date and would fail the update if still sent
        $model->kode_template_gaji = $kode_template_gaji;
        $model->kode_bpjs_tk = $kode_bpjs_tk;
        $model->formula = $formula;
        $model->updated_by = $nik;
        $model->updated_at = Carbon::now()->format('Y-m-d H:i:s');
        $model->save();

        $res['message'] = 'BPJS TK formula updated successfully';
        return $this->jsonTrue($res);
    }

    public function insert_payroll_bpjs_tk_job_level(Request $request)
    {
        $input = $request->all();

        $kode_bpjs_tk = $input['kode_bpjs_tk'] ?? '';
        $kode_tingkat_jabatan = $input['kode_tingkat_jabatan'] ?? '';
        $formula = $input['formula'] ?? '';

        if ($kode_bpjs_tk === '' || $kode_tingkat_jabatan === '' || $formula === '') {
            $res['message'] = 'Kode BPJS TK, kode tingkat jabatan, and formula is required!';
            return $this->jsonFalse($res);
        }
        if (!BPJSTKModel::where('kode', $kode_bpjs_tk)->exists()) {
            $res['message'] = 'Kode BPJS TK not found!';
            return $this->jsonFalse($res);
        }
        if (!TingkatJabatanModel::where('kode', $kode_tingkat_jabatan)->exists()) {
            $res['message'] = 'Kode tingkat jabatan not found!';
            return $this->jsonFalse($res);
        }
        if (BPJSTKJobLevelModel::where('kode_bpjs_tk', $kode_bpjs_tk)->where('kode_tingkat_jabatan', $kode_tingkat_jabatan)->exists()) {
            $res['message'] = 'BPJS TK job level for this BPJS and tingkat jabatan already exists!';
            return $this->jsonFalse($res);
        }

        $token = $request->bearerToken();
        $nik = $this->getNik($token);

        $model = new BPJSTKJobLevelModel();

        foreach ($input as $key => $value) {
            $model->{$key} = $value;
        }

        $model->created_at = Carbon::now()->format('Y-m-d H:i:s');
        $model->updated_at = Carbon::now()->format('Y-m-d H:i:s');
        $model->created_by = $nik;
        $model->updated_by = $nik;

        $model->save();

        $res['message'] = 'BPJS TK job level created successfully';
        return $this->jsonTrue($res);
    }

    public function update_payroll_bpjs_tk_job_level(Request $request)
    {
        $input = $request->all();

        $id = $input['id'] ?? '';
        $kode_bpjs_tk = $input['kode_bpjs_tk'] ?? '';
        $kode_tingkat_jabatan = $input['kode_tingkat_jabatan'] ?? '';
        $formula = $input['formula'] ?? '';

        if ($id === '' || $kode_bpjs_tk === '' || $kode_tingkat_jabatan === '' || $formula === '') {
            $res['message'] = 'ID, kode BPJS TK, kode tingkat jabatan, and formula is required!';
            return $this->jsonFalse($res);
        }
        if (!BPJSTKModel::where('kode', $kode_bpjs_tk)->exists()) {
            $res['message'] = 'Kode BPJS TK not found!';
            return $this->jsonFalse($res);
        }
        if (!TingkatJabatanModel::where('kode', $kode_tingkat_jabatan)->exists()) {
            $res['message'] = 'Kode tingkat jabatan not found!';
            return $this->jsonFalse($res);
        }

        $token = $request->bearerToken();
        $nik = $this->getNik($token);

        $model = BPJSTKJobLevelModel::where('id', $id)->first();

        if (!$model) {
            $res['message'] = 'BPJS TK job level not found';
            return $this->jsonFalse($res);
        }
        if (BPJSTKJobLevelModel::where('kode_bpjs_tk', $kode_bpjs_tk)->where('kode_tingkat_jabatan', $kode_tingkat_jabatan)->where('id', '!=', $id)->exists()) {
            $res['message'] = 'BPJS TK job level for this BPJS and tingkat jabatan already exists!';
            return $this->jsonFalse($res);
        }

        foreach ($input as $key => $value) {
            $model->{$key} = $value;
        }

        $model->updated_by = $nik;
        $model->updated_at = Carbon::now()->format('Y-m-d H:i:s');
        $model->save();

        $res['message'] = 'BPJS TK job level updated successfully';
        return $this->jsonTrue($res);
    }

    public function insert_payroll_eliminasi_pinjaman(Request $request)
    {
        $input = $request->all();

        $kode = $input['kode'] ?? '';
        $nama = $input['nama'] ?? '';

        if ($kode === '' || $nama === '') {
            $res['message'] = 'Kode and nama is required!';
            return $this->jsonFalse($res);
        }
        if (EliminasiPinjamanModel::where('kode', $kode)->exists()) {
            $res['message'] = 'Kode already exists!';
            return $this->jsonFalse($res);
        }

        $token = $request->bearerToken();
        $nik = $this->getNik($token);

        $model = new EliminasiPinjamanModel();

        foreach ($input as $key => $value) {
            $model->{$key} = $value;
        }

        $model->aktif = $input['aktif'] ?? 1;
        $model->created_at = Carbon::now()->format('Y-m-d H:i:s');
        $model->updated_at = Carbon::now()->format('Y-m-d H:i:s');
        $model->created_by = $nik;
        $model->updated_by = $nik;

        $model->save();

        $res['message'] = 'Eliminasi pinjaman created successfully';
        return $this->jsonTrue($res);
    }

    public function update_payroll_eliminasi_pinjaman(Request $request)
    {
        $input = $request->all();

        $kode = $input['kode'] ?? '';
        $nama = $input['nama'] ?? '';

        if ($kode === '' || $nama === '') {
            $res['message'] = 'Kode and nama is required!';
            return $this->jsonFalse($res);
        }

        $token = $request->bearerToken();
        $nik = $this->getNik($token);

        $model = EliminasiPinjamanModel::where('kode', $kode)->first();

        if (!$model) {
            $res['message'] = 'Eliminasi pinjaman not found';
            return $this->jsonFalse($res);
        }

        foreach ($input as $key => $value) {
            $model->{$key} = $value;
        }

        $model->aktif = $input['aktif'] ?? 1;
        $model->updated_by = $nik;
        $model->updated_at = Carbon::now()->format('Y-m-d H:i:s');
        $model->save();

        $res['message'] = 'Eliminasi pinjaman updated successfully';
        return $this->jsonTrue($res);
    }

    public function insert_payroll_grup_komponen_gaji(Request $request)
    {
        $input = $request->all();

        $kode = $input['kode'] ?? '';
        $nama = $input['nama'] ?? '';

        if ($kode === '' || $nama === '') {
            $res['message'] = 'Kode and nama is required!';
            return $this->jsonFalse($res);
        }
        if (GrupKomponenGajiModel::where('kode', $kode)->exists()) {
            $res['message'] = 'Kode already exists!';
            return $this->jsonFalse($res);
        }

        $token = $request->bearerToken();
        $nik = $this->getNik($token);

        $model = new GrupKomponenGajiModel();

        foreach ($input as $key => $value) {
            $model->{$key} = $value;
        }

        $model->aktif = $input['aktif'] ?? 1;
        $model->created_at = Carbon::now()->format('Y-m-d H:i:s');
        $model->updated_at = Carbon::now()->format('Y-m-d H:i:s');
        $model->created_by = $nik;
        $model->updated_by = $nik;

        $model->save();

        $res['message'] = 'Grup komponen gaji created successfully';
        return $this->jsonTrue($res);
    }

    public function update_payroll_grup_komponen_gaji(Request $request)
    {
        $input = $request->all();

        $kode = $input['kode'] ?? '';
        $nama = $input['nama'] ?? '';

        if ($kode === '' || $nama === '') {
            $res['message'] = 'Kode and nama is required!';
            return $this->jsonFalse($res);
        }

        $token = $request->bearerToken();
        $nik = $this->getNik($token);

        $model = GrupKomponenGajiModel::where('kode', $kode)->first();

        if (!$model) {
            $res['message'] = 'Grup komponen gaji not found';
            return $this->jsonFalse($res);
        }

        foreach ($input as $key => $value) {
            $model->{$key} = $value;
        }

        $model->aktif = $input['aktif'] ?? 1;
        $model->updated_by = $nik;
        $model->updated_at = Carbon::now()->format('Y-m-d H:i:s');
        $model->save();

        $res['message'] = 'Grup komponen gaji updated successfully';
        return $this->jsonTrue($res);
    }

    public function delete_payroll_grup_komponen_gaji(Request $request)
    {
        $input = $request->all();

        $kode = $input['kode'] ?? '';

        if ($kode === '') {
            $res['message'] = 'Kode is required!';
            return $this->jsonFalse($res);
        }

        $model = GrupKomponenGajiModel::where('kode', $kode)->first();

        if (!$model) {
            $res['message'] = 'Grup komponen gaji not found';
            return $this->jsonFalse($res);
        }

        ## Deleting grup komponen gaji is only allowed when it is inactive (aktif = 0)
        if ($model->aktif == 1) {
            $res['message'] = 'Grup komponen gaji is still active, inactivate it first before deleting';
            return $this->jsonFalse($res);
        }

        ## Deleting grup komponen gaji is only allowed when no table that has foreign key to it (including its detail) is using it
        if ($used_in = $this->used_by_foreign_key($model)) {
            $res['message'] = 'Grup komponen gaji is still used in ' . $used_in . ', it cannot be deleted';
            return $this->jsonFalse($res);
        }

        try {
            GrupKomponenGajiModel::where('kode', $kode)->delete();
        } catch (Throwable $e) {
            Log::error($e);
            $res['message'] = 'Failed to delete grup komponen gaji';
            return $this->jsonFalse($res);
        }

        $res['message'] = 'Grup komponen gaji deleted successfully';
        return $this->jsonTrue($res);
    }

    public function delete_payroll_komponen_pph(Request $request)
    {
        $input = $request->all();

        $kode = $input['kode'] ?? '';

        if ($kode === '') {
            $res['message'] = 'Kode is required!';
            return $this->jsonFalse($res);
        }

        $model = KomponenPPHModel::where('kode', $kode)->first();

        if (!$model) {
            $res['message'] = 'Komponen PPH not found';
            return $this->jsonFalse($res);
        }

        ## Deleting komponen pph is only allowed when it is inactive (aktif = 0)
        if ($model->aktif == 1) {
            $res['message'] = 'Komponen PPH is still active, inactivate it first before deleting';
            return $this->jsonFalse($res);
        }

        ## Deleting komponen pph is only allowed when no table that has foreign key to it is using it
        if ($used_in = $this->used_by_foreign_key($model)) {
            $res['message'] = 'Komponen PPH is still used in ' . $used_in . ', it cannot be deleted';
            return $this->jsonFalse($res);
        }

        try {
            KomponenPPHModel::where('kode', $kode)->delete();
        } catch (Throwable $e) {
            Log::error($e);
            $res['message'] = 'Failed to delete komponen pph';
            return $this->jsonFalse($res);
        }

        $res['message'] = 'Komponen PPH deleted successfully';
        return $this->jsonTrue($res);
    }

    public function delete_payroll_kpp(Request $request)
    {
        $input = $request->all();

        $kode = $input['kode'] ?? '';

        if ($kode === '') {
            $res['message'] = 'Kode is required!';
            return $this->jsonFalse($res);
        }

        $model = KPPModel::where('kode', $kode)->first();

        if (!$model) {
            $res['message'] = 'KPP not found';
            return $this->jsonFalse($res);
        }

        ## Deleting kpp is only allowed when it is inactive (aktif = 0)
        if ($model->aktif == 1) {
            $res['message'] = 'KPP is still active, inactivate it first before deleting';
            return $this->jsonFalse($res);
        }

        ## Deleting kpp is only allowed when no table that has foreign key to it (including its detail) is using it
        if ($used_in = $this->used_by_foreign_key($model)) {
            $res['message'] = 'KPP is still used in ' . $used_in . ', it cannot be deleted';
            return $this->jsonFalse($res);
        }

        try {
            KPPModel::where('kode', $kode)->delete();
        } catch (Throwable $e) {
            Log::error($e);
            $res['message'] = 'Failed to delete kpp';
            return $this->jsonFalse($res);
        }

        $res['message'] = 'KPP deleted successfully';
        return $this->jsonTrue($res);
    }

    public function delete_payroll_template_gaji(Request $request)
    {
        $input = $request->all();

        $kode = $input['kode'] ?? '';

        if ($kode === '') {
            $res['message'] = 'Kode is required!';
            return $this->jsonFalse($res);
        }

        $model = TemplateGajiModel::where('kode', $kode)->first();

        if (!$model) {
            $res['message'] = 'Template gaji not found';
            return $this->jsonFalse($res);
        }

        ## Deleting template gaji is only allowed when no table that has foreign key to it (including its detail) is using it
        if ($used_in = $this->used_by_foreign_key($model)) {
            $res['message'] = 'Template gaji is still used in ' . $used_in . ', it cannot be deleted';
            return $this->jsonFalse($res);
        }

        try {
            TemplateGajiModel::where('kode', $kode)->delete();
        } catch (Throwable $e) {
            Log::error($e);
            $res['message'] = 'Failed to delete template gaji';
            return $this->jsonFalse($res);
        }

        $res['message'] = 'Template gaji deleted successfully';
        return $this->jsonTrue($res);
    }

    public function insert_payroll_grup_tunjangan(Request $request)
    {
        $input = $request->all();

        $nama = $input['nama'] ?? '';

        if ($nama === '') {
            $res['message'] = 'Nama is required!';
            return $this->jsonFalse($res);
        }

        $token = $request->bearerToken();
        $nik = $this->getNik($token);

        $model = new GrupTunjanganModel();

        foreach ($input as $key => $value) {
            $model->{$key} = $value;
        }

        $model->aktif = $input['aktif'] ?? 1;
        $model->created_at = Carbon::now()->format('Y-m-d H:i:s');
        $model->updated_at = Carbon::now()->format('Y-m-d H:i:s');
        $model->created_by = $nik;
        $model->updated_by = $nik;

        $model->save();

        $res['message'] = 'Grup tunjangan created successfully';
        return $this->jsonTrue($res);
    }

    public function update_payroll_grup_tunjangan(Request $request)
    {
        $input = $request->all();

        $id = $input['id'] ?? '';
        $nama = $input['nama'] ?? '';

        if ($id === '' || $nama === '') {
            $res['message'] = 'ID and nama is required!';
            return $this->jsonFalse($res);
        }

        $token = $request->bearerToken();
        $nik = $this->getNik($token);

        $model = GrupTunjanganModel::where('id', $id)->first();

        if (!$model) {
            $res['message'] = 'Grup tunjangan not found';
            return $this->jsonFalse($res);
        }

        foreach ($input as $key => $value) {
            $model->{$key} = $value;
        }

        $model->aktif = $input['aktif'] ?? 1;
        $model->updated_by = $nik;
        $model->updated_at = Carbon::now()->format('Y-m-d H:i:s');
        $model->save();

        $res['message'] = 'Grup tunjangan updated successfully';
        return $this->jsonTrue($res);
    }

    public function insert_payroll_komponen_gaji(Request $request)
    {
        $input = $request->all();

        $kode = $input['kode'] ?? '';
        $nama = $input['nama'] ?? '';
        $iod = $input['iod'] ?? '';

        if ($kode === '' || $nama === '' || $iod === '') {
            $res['message'] = 'Kode, nama, and iod are required!';
            return $this->jsonFalse($res);
        }

        $existing = KomponenGajiModel::where('kode', $kode)->first();

        if ($existing) {
            $res['message'] = 'Komponen gaji already exists!';
            return $this->jsonFalse($res);
        }

        $token = $request->bearerToken();
        $nik = $this->getNik($token);

        $model = new KomponenGajiModel();

        foreach ($input as $key => $value) {
            $model->{$key} = $value;
        }

        $model->aktif = $input['aktif'] ?? 1;
        $model->created_at = Carbon::now()->format('Y-m-d H:i:s');
        $model->updated_at = Carbon::now()->format('Y-m-d H:i:s');
        $model->created_by = $nik;
        $model->updated_by = $nik;

        $model->save();

        $res['message'] = 'Komponen gaji created successfully';
        return $this->jsonTrue($res);
    }

    public function update_payroll_komponen_gaji(Request $request)
    {
        $input = $request->all();

        $kode = $input['kode'] ?? '';

        if ($kode === '') {
            $res['message'] = 'Kode is required!';
            return $this->jsonFalse($res);
        }

        $token = $request->bearerToken();
        $nik = $this->getNik($token);

        $model = KomponenGajiModel::where('kode', $kode)->first();

        if (!$model) {
            $res['message'] = 'Komponen gaji not found';
            return $this->jsonFalse($res);
        }

        foreach ($input as $key => $value) {
            $model->{$key} = $value;
        }

        $model->aktif = $input['aktif'] ?? 1;
        $model->updated_by = $nik;
        $model->updated_at = Carbon::now()->format('Y-m-d H:i:s');

        $model->save();

        $res['message'] = 'Komponen gaji updated successfully';
        return $this->jsonTrue($res);
    }

    public function delete_payroll_komponen_gaji(Request $request)
    {
        $input = $request->all();

        $kode = $input['kode'] ?? '';

        if ($kode === '') {
            $res['message'] = 'Kode is required!';
            return $this->jsonFalse($res);
        }

        $model = KomponenGajiModel::where('kode', $kode)->first();

        if (!$model) {
            $res['message'] = 'Komponen gaji not found';
            return $this->jsonFalse($res);
        }

        ## Deleting komponen gaji is only allowed when it is inactive (aktif = 0)
        if ($model->aktif == 1) {
            $res['message'] = 'Komponen gaji is still active, inactivate it first before deleting';
            return $this->jsonFalse($res);
        }

        ## Deleting komponen gaji is only allowed when no table that has foreign key to it is using it
        if ($used_in = $this->used_by_foreign_key($model)) {
            $res['message'] = 'Komponen gaji is still used in ' . $used_in . ', it cannot be deleted';
            return $this->jsonFalse($res);
        }

        try {
            KomponenGajiModel::where('kode', $kode)->delete();
        } catch (Throwable $e) {
            Log::error($e);
            $res['message'] = 'Failed to delete komponen gaji';
            return $this->jsonFalse($res);
        }

        $res['message'] = 'Komponen gaji deleted successfully';
        return $this->jsonTrue($res);
    }

    public function insert_payroll_komponen_pph(Request $request)
    {
        $input = $request->all();

        $kode = $input['kode'] ?? '';
        $nama = $input['nama'] ?? '';

        if ($kode === '' || $nama === '') {
            $res['message'] = 'Kode and nama are required!';
            return $this->jsonFalse($res);
        }

        $existing = KomponenPPHModel::where('kode', $kode)->first();

        if ($existing) {
            $res['message'] = 'Komponen PPH already exists!';
            return $this->jsonFalse($res);
        }

        $token = $request->bearerToken();
        $nik = $this->getNik($token);

        $model = new KomponenPPHModel();

        foreach ($input as $key => $value) {
            $model->{$key} = $value;
        }

        $model->aktif = $input['aktif'] ?? 1;
        $model->created_at = Carbon::now()->format('Y-m-d H:i:s');
        $model->updated_at = Carbon::now()->format('Y-m-d H:i:s');
        $model->created_by = $nik;
        $model->updated_by = $nik;

        $model->save();

        $res['message'] = 'Komponen PPH created successfully';
        return $this->jsonTrue($res);
    }

    public function update_payroll_komponen_pph(Request $request)
    {
        $input = $request->all();

        $kode = $input['kode'] ?? '';

        if ($kode === '') {
            $res['message'] = 'Kode is required!';
            return $this->jsonFalse($res);
        }

        $token = $request->bearerToken();
        $nik = $this->getNik($token);

        $model = KomponenPPHModel::where('kode', $kode)->first();

        if (!$model) {
            $res['message'] = 'Komponen PPH not found';
            return $this->jsonFalse($res);
        }

        foreach ($input as $key => $value) {
            $model->{$key} = $value;
        }

        $model->aktif = $input['aktif'] ?? 1;
        $model->updated_by = $nik;
        $model->updated_at = Carbon::now()->format('Y-m-d H:i:s');

        $model->save();

        $res['message'] = 'Komponen PPH updated successfully';
        return $this->jsonTrue($res);
    }

    public function insert_payroll_komponen_tunjangan(Request $request)
    {
        $input = $request->all();

        $id_grup_tunjangan = $input['id_grup_tunjangan'] ?? '';
        $kode_komponen_gaji = $input['kode_komponen_gaji'] ?? '';
        $kode_template_gaji = $input['kode_template_gaji'] ?? '';

        if ($id_grup_tunjangan === '' || $kode_komponen_gaji === '' || $kode_template_gaji === '') {
            $res['message'] = 'ID grup tunjangan, kode komponen gaji, and kode template gaji are required!';
            return $this->jsonFalse($res);
        }

        $token = $request->bearerToken();
        $nik = $this->getNik($token);

        $model = new KomponenTunjanganModel();

        foreach ($input as $key => $value) {
            $model->{$key} = $value;
        }

        $model->created_at = Carbon::now()->format('Y-m-d H:i:s');
        $model->updated_at = Carbon::now()->format('Y-m-d H:i:s');
        $model->created_by = $nik;
        $model->updated_by = $nik;

        $model->save();

        $res['message'] = 'Komponen tunjangan created successfully';
        return $this->jsonTrue($res);
    }

    public function update_payroll_komponen_tunjangan(Request $request)
    {
        $input = $request->all();

        $id = $input['id'] ?? '';

        if ($id === '') {
            $res['message'] = 'ID is required!';
            return $this->jsonFalse($res);
        }

        $token = $request->bearerToken();
        $nik = $this->getNik($token);

        $model = KomponenTunjanganModel::where('id', $id)->first();

        if (!$model) {
            $res['message'] = 'Komponen tunjangan not found';
            return $this->jsonFalse($res);
        }

        foreach ($input as $key => $value) {
            $model->{$key} = $value;
        }

        $model->updated_by = $nik;
        $model->updated_at = Carbon::now()->format('Y-m-d H:i:s');

        $model->save();

        $res['message'] = 'Komponen tunjangan updated successfully';
        return $this->jsonTrue($res);
    }

    public function insert_payroll_kpp(Request $request)
    {
        $input = $request->all();

        $kode = $input['kode'] ?? '';
        $nama = $input['nama'] ?? '';

        if ($kode === '' || $nama === '') {
            $res['message'] = 'Kode and nama are required!';
            return $this->jsonFalse($res);
        }

        $existing = KPPModel::where('kode', $kode)->first();

        if ($existing) {
            $res['message'] = 'KPP already exists!';
            return $this->jsonFalse($res);
        }

        $token = $request->bearerToken();
        $nik = $this->getNik($token);

        $model = new KPPModel();

        foreach ($input as $key => $value) {
            $model->{$key} = $value;
        }

        $model->aktif = $input['aktif'] ?? 1;
        $model->created_at = Carbon::now()->format('Y-m-d H:i:s');
        $model->updated_at = Carbon::now()->format('Y-m-d H:i:s');
        $model->created_by = $nik;
        $model->updated_by = $nik;

        $model->save();

        $res['message'] = 'KPP created successfully';
        return $this->jsonTrue($res);
    }

    public function update_payroll_kpp(Request $request)
    {
        $input = $request->all();

        $kode = $input['kode'] ?? '';

        if ($kode === '') {
            $res['message'] = 'Kode is required!';
            return $this->jsonFalse($res);
        }

        $token = $request->bearerToken();
        $nik = $this->getNik($token);

        $model = KPPModel::where('kode', $kode)->first();

        if (!$model) {
            $res['message'] = 'KPP not found';
            return $this->jsonFalse($res);
        }

        foreach ($input as $key => $value) {
            $model->{$key} = $value;
        }

        $model->aktif = $input['aktif'] ?? 1;
        $model->updated_by = $nik;
        $model->updated_at = Carbon::now()->format('Y-m-d H:i:s');

        $model->save();

        $res['message'] = 'KPP updated successfully';
        return $this->jsonTrue($res);
    }

    public function insert_payroll_kpp_detail(Request $request)
    {
        $input = $request->all();

        $kode_kpp = $input['kode_kpp'] ?? '';
        $kode_perusahaan = $input['kode_perusahaan'] ?? '';
        $kode_lokasi = $input['kode_lokasi'] ?? '';
        $kode_tingkat_jabatan = $input['kode_tingkat_jabatan'] ?? '';

        if ($kode_kpp === '' || $kode_perusahaan === '' || $kode_lokasi === '' || $kode_tingkat_jabatan === '') {
            $res['message'] = 'Kode KPP, kode perusahaan, kode lokasi, and kode tingkat jabatan are required!';
            return $this->jsonFalse($res);
        }

        $token = $request->bearerToken();
        $nik = $this->getNik($token);

        $model = new KPPDetailModel();

        foreach ($input as $key => $value) {
            $model->{$key} = $value;
        }

        $model->aktif = $input['aktif'] ?? 1;
        $model->created_at = Carbon::now()->format('Y-m-d H:i:s');
        $model->updated_at = Carbon::now()->format('Y-m-d H:i:s');
        $model->created_by = $nik;
        $model->updated_by = $nik;

        $model->save();

        $res['message'] = 'KPP detail created successfully';
        return $this->jsonTrue($res);
    }

    public function update_payroll_kpp_detail(Request $request)
    {
        $input = $request->all();

        $id = $input['id'] ?? '';

        if ($id === '') {
            $res['message'] = 'ID is required!';
            return $this->jsonFalse($res);
        }

        $token = $request->bearerToken();
        $nik = $this->getNik($token);

        $model = KPPDetailModel::where('id', $id)->first();

        if (!$model) {
            $res['message'] = 'KPP detail not found';
            return $this->jsonFalse($res);
        }

        $mapping_fields = ['kode_kpp', 'kode_perusahaan', 'kode_lokasi', 'kode_tingkat_jabatan'];
        $mapping_changed = false;

        foreach ($mapping_fields as $field) {
            if (isset($input[$field]) && $input[$field] != $model->{$field}) {
                $mapping_changed = true;
            }
        }

        if ($mapping_changed) {
            if ((int) $model->aktif === 0) {
                $res['message'] = 'KPP detail is inactive!';
                return $this->jsonFalse($res);
            }

            $new_values = [];

            foreach ($mapping_fields as $field) {
                $new_values[$field] = $input[$field] ?? $model->{$field};
            }

            if (KPPDetailModel::where('kode_perusahaan', $new_values['kode_perusahaan'])
                ->where('kode_lokasi', $new_values['kode_lokasi'])
                ->where('kode_tingkat_jabatan', $new_values['kode_tingkat_jabatan'])
                ->where('aktif', 1)->where('id', '!=', $id)->exists()) {
                $res['message'] = 'KPP detail already exists!';
                return $this->jsonFalse($res);
            }

            try {
                DB::beginTransaction();

                $model->aktif = 0;
                $model->updated_by = $nik;
                $model->updated_at = Carbon::now()->format('Y-m-d H:i:s');
                $model->save();

                $new_model = new KPPDetailModel();

                foreach ($new_values as $key => $value) {
                    $new_model->{$key} = $value;
                }

                $new_model->aktif = $input['aktif'] ?? 1;
                $new_model->created_at = Carbon::now()->format('Y-m-d H:i:s');
                $new_model->updated_at = Carbon::now()->format('Y-m-d H:i:s');
                $new_model->created_by = $nik;
                $new_model->updated_by = $nik;
                $new_model->save();

                DB::commit();
            } catch (Throwable $e) {
                DB::rollBack();
                throw $e;
            }

            $res['message'] = 'KPP detail updated successfully';
            return $this->jsonTrue($res);
        }

        foreach ($input as $key => $value) {
            $model->{$key} = $value;
        }

        $model->aktif = $input['aktif'] ?? 1;
        $model->updated_by = $nik;
        $model->updated_at = Carbon::now()->format('Y-m-d H:i:s');

        $model->save();

        $res['message'] = 'KPP detail updated successfully';
        return $this->jsonTrue($res);
    }

    ## Header of a salary criteria, one per komponen gaji
    ## Criteria is sent as kriteria, keyed by input_referensi, e.g. {"kode_lokasi_fisik": 1, "kode_tingkat_jabatan": null, "kode_tipe_karyawan": 1}, see kriteria_map
    ## tabel_referensi and input_referensi can still be sent as a list or as a ; separated value, e.g. ["mst_lokasi", "mst_tipe_karyawan"] and ["kode_lokasi_fisik", "kode_tipe_karyawan"]
    public function insert_payroll_kriteria_gaji(Request $request)
    {
        $input = $request->all();

        $kode_komponen_gaji = is_scalar($input['kode_komponen_gaji'] ?? null) ? trim($input['kode_komponen_gaji']) : '';

        if ($kode_komponen_gaji === '') {
            $res['message'] = 'Kode komponen gaji is required!';
            return $this->jsonFalse($res);
        }

        if (!KomponenGajiModel::where('kode', $kode_komponen_gaji)->exists()) {
            $res['message'] = 'Komponen gaji not found';
            return $this->jsonFalse($res);
        }

        $tanggal_awal = is_scalar($input['tanggal_awal'] ?? null) ? trim($input['tanggal_awal']) : '';
        $tanggal_akhir = is_scalar($input['tanggal_akhir'] ?? null) && trim($input['tanggal_akhir']) !== '' ? trim($input['tanggal_akhir']) : null;

        if ($tanggal_awal === '') {
            $res['message'] = 'Tanggal awal is required!';
            return $this->jsonFalse($res);
        }

        if ($message = $this->validate_tanggal_berlaku($tanggal_awal, $tanggal_akhir)) {
            $res['message'] = $message;
            return $this->jsonFalse($res);
        }

        if ($error = $this->kriteria_period_error($kode_komponen_gaji, $tanggal_awal, $tanggal_akhir, null)) {
            $res['message'] = $error;
            return $this->jsonFalse($res);
        }

        if (array_key_exists('kriteria', $input)) {
            [$tables, $inputs, $error] = $this->kriteria_map($input['kriteria']);
        } else {
            $tables = $this->kriteria_parts($input['tabel_referensi'] ?? null);
            $inputs = $this->kriteria_parts($input['input_referensi'] ?? null);
        }

        $error ??= $this->kriteria_referensi_error($tables, $inputs);
        if (isset($error)) {
            $res['message'] = $error;
            return $this->jsonFalse($res);
        }

        foreach (['prorate', 'aktif'] as $key) {
            if (isset($input[$key]) && !$this->is_flag($input[$key])) {
                $res['message'] = ucfirst($key) . ' must be 1/0';
                return $this->jsonFalse($res);
            }
        }

        $token = $request->bearerToken();
        $nik = $this->getNik($token);

        $model = new KriteriaGajiModel();

        $model->kode_komponen_gaji = $kode_komponen_gaji;
        $model->tabel_referensi = implode(';', $tables);
        $model->input_referensi = implode(';', $inputs);
        $model->tanggal_awal = $tanggal_awal;
        $model->tanggal_akhir = $tanggal_akhir;
        $model->prorate = $input['prorate'] ?? 1;
        $model->aktif = $input['aktif'] ?? 1;
        $model->created_at = Carbon::now()->format('Y-m-d H:i:s');
        $model->updated_at = Carbon::now()->format('Y-m-d H:i:s');
        $model->created_by = $nik;
        $model->updated_by = $nik;

        $model->save();

        $res['message'] = 'Kriteria gaji created successfully';
        $res['data'] = ['id' => $model->id];
        return $this->jsonTrue($res);
    }

    ## Only the sent fields are updated
    ## The header can't be edited once it has detail, because the detail nilai follows its tabel_referensi order
    public function update_payroll_kriteria_gaji(Request $request)
    {
        $input = $request->all();

        $id = $input['id'] ?? '';

        if ($id === '') {
            $res['message'] = 'ID is required!';
            return $this->jsonFalse($res);
        }

        $model = KriteriaGajiModel::where('id', $id)->first();

        if (!$model) {
            $res['message'] = 'Kriteria gaji not found';
            return $this->jsonFalse($res);
        }

        ## The period can still be changed when the header has detail, e.g. to close it with tanggal_akhir before a new period starts
        $only_period = empty(array_diff(array_keys($input), ['id', 'tanggal_awal', 'tanggal_akhir']));
        if (!$only_period && $model->detail()->exists()) {
            $res['message'] = 'Kriteria gaji can\'t be edited because it already has detail, only tanggal awal and tanggal akhir can be changed';
            return $this->jsonFalse($res);
        }

        if (array_key_exists('kode_komponen_gaji', $input)) {
            $kode_komponen_gaji = is_scalar($input['kode_komponen_gaji']) ? trim($input['kode_komponen_gaji']) : '';

            if ($kode_komponen_gaji === '') {
                $res['message'] = 'Kode komponen gaji is required!';
                return $this->jsonFalse($res);
            }

            if (!KomponenGajiModel::where('kode', $kode_komponen_gaji)->exists()) {
                $res['message'] = 'Komponen gaji not found';
                return $this->jsonFalse($res);
            }

            $model->kode_komponen_gaji = $kode_komponen_gaji;
        }

        ## Only the sent dates are changed, an empty tanggal_akhir removes the end date
        $tanggal_awal = array_key_exists('tanggal_awal', $input) ? (is_scalar($input['tanggal_awal']) ? trim($input['tanggal_awal']) : '') : (string) $model->tanggal_awal;
        $tanggal_akhir = array_key_exists('tanggal_akhir', $input) ? (is_scalar($input['tanggal_akhir']) && trim($input['tanggal_akhir']) !== '' ? trim($input['tanggal_akhir']) : null) : $model->tanggal_akhir;

        if ($tanggal_awal === '') {
            $res['message'] = 'Tanggal awal is required!';
            return $this->jsonFalse($res);
        }

        if ($message = $this->validate_tanggal_berlaku($tanggal_awal, $tanggal_akhir)) {
            $res['message'] = $message;
            return $this->jsonFalse($res);
        }

        if ($error = $this->kriteria_period_error($model->kode_komponen_gaji, $tanggal_awal, $tanggal_akhir, (int) $model->id)) {
            $res['message'] = $error;
            return $this->jsonFalse($res);
        }

        $model->tanggal_awal = $tanggal_awal;
        $model->tanggal_akhir = $tanggal_akhir;

        if (array_key_exists('kriteria', $input) || array_key_exists('tabel_referensi', $input) || array_key_exists('input_referensi', $input)) {
            $old_tables = KriteriaGajiModel::split_kriteria($model->tabel_referensi);
            $error = null;

            if (array_key_exists('kriteria', $input)) {
                [$tables, $inputs, $error] = $this->kriteria_map($input['kriteria']);
            } else {
                $tables = array_key_exists('tabel_referensi', $input) ? $this->kriteria_parts($input['tabel_referensi']) : $old_tables;
                $inputs = array_key_exists('input_referensi', $input) ? $this->kriteria_parts($input['input_referensi']) : KriteriaGajiModel::split_kriteria($model->input_referensi);
            }

            $error ??= $this->kriteria_referensi_error($tables, $inputs);
            if (isset($error)) {
                $res['message'] = $error;
                return $this->jsonFalse($res);
            }

            $model->tabel_referensi = implode(';', $tables);
            $model->input_referensi = implode(';', $inputs);
        }

        foreach (['prorate', 'aktif'] as $key) {
            if (array_key_exists($key, $input)) {
                if (!$this->is_flag($input[$key])) {
                    $res['message'] = ucfirst($key) . ' must be 1/0';
                    return $this->jsonFalse($res);
                }

                $model->{$key} = $input[$key];
            }
        }

        $token = $request->bearerToken();
        $nik = $this->getNik($token);

        $model->updated_by = $nik;
        $model->updated_at = Carbon::now()->format('Y-m-d H:i:s');

        $model->save();

        $res['message'] = 'Kriteria gaji updated successfully';
        return $this->jsonTrue($res);
    }

    ## Upah of one combination of criteria in a header
    ## nilai can be sent keyed by the header's input_referensi in any order, e.g. {"kode_tipe_karyawan": "PMN", "kode_lokasi_fisik": "SS37"}
    ## or as a list or a ; separated value, in the order of the header's tabel_referensi, e.g. ["SS37", "PMN"]
    public function insert_payroll_kriteria_gaji_detail(Request $request)
    {
        $input = $request->all();

        $id_kriteria_gaji = $input['id_kriteria_gaji'] ?? '';

        if ($id_kriteria_gaji === '') {
            $res['message'] = 'ID kriteria gaji is required!';
            return $this->jsonFalse($res);
        }

        $header = KriteriaGajiModel::where('id', $id_kriteria_gaji)->first();

        if (!$header) {
            $res['message'] = 'Kriteria gaji not found';
            return $this->jsonFalse($res);
        }

        [$nilai, $error] = $this->kriteria_nilai($header, $input['nilai'] ?? null);
        if (isset($error)) {
            $res['message'] = $error;
            return $this->jsonFalse($res);
        }

        if (KriteriaGajiDetailModel::where('id_kriteria_gaji', $header->id)->where('nilai', $nilai)->exists()) {
            $res['message'] = 'Kriteria gaji detail of this nilai already exists!';
            return $this->jsonFalse($res);
        }

        if (!isset($input['upah']) || filter_var($input['upah'], FILTER_VALIDATE_INT) === false) {
            $res['message'] = 'Upah must be inputted as a whole number';
            return $this->jsonFalse($res);
        }

        if (isset($input['aktif']) && !$this->is_flag($input['aktif'])) {
            $res['message'] = 'Aktif must be 1/0';
            return $this->jsonFalse($res);
        }

        $token = $request->bearerToken();
        $nik = $this->getNik($token);

        $model = new KriteriaGajiDetailModel();

        $model->id_kriteria_gaji = $header->id;
        $model->nilai = $nilai;
        $model->upah = (int)$input['upah'];
        $model->aktif = $input['aktif'] ?? 1;
        $model->created_at = Carbon::now()->format('Y-m-d H:i:s');
        $model->updated_at = Carbon::now()->format('Y-m-d H:i:s');
        $model->created_by = $nik;
        $model->updated_by = $nik;

        $model->save();

        $res['message'] = 'Kriteria gaji detail created successfully';
        $res['data'] = ['id' => $model->id];
        return $this->jsonTrue($res);
    }

    ## Only the sent fields are updated, nilai is checked again when it or the header is changed
    public function update_payroll_kriteria_gaji_detail(Request $request)
    {
        $input = $request->all();

        $id = $input['id'] ?? '';

        if ($id === '') {
            $res['message'] = 'ID is required!';
            return $this->jsonFalse($res);
        }

        $model = KriteriaGajiDetailModel::where('id', $id)->first();

        if (!$model) {
            $res['message'] = 'Kriteria gaji detail not found';
            return $this->jsonFalse($res);
        }

        if (array_key_exists('id_kriteria_gaji', $input) || array_key_exists('nilai', $input)) {
            $header = KriteriaGajiModel::where('id', $input['id_kriteria_gaji'] ?? $model->id_kriteria_gaji)->first();

            if (!$header) {
                $res['message'] = 'Kriteria gaji not found';
                return $this->jsonFalse($res);
            }

            [$nilai, $error] = $this->kriteria_nilai($header, array_key_exists('nilai', $input) ? $input['nilai'] : $model->nilai);
            if (isset($error)) {
                $res['message'] = $error;
                return $this->jsonFalse($res);
            }

            if (KriteriaGajiDetailModel::where('id_kriteria_gaji', $header->id)->where('nilai', $nilai)->where('id', '!=', $model->id)->exists()) {
                $res['message'] = 'Kriteria gaji detail of this nilai already exists!';
                return $this->jsonFalse($res);
            }

            $model->id_kriteria_gaji = $header->id;
            $model->nilai = $nilai;
        }

        if (array_key_exists('upah', $input)) {
            if (filter_var($input['upah'], FILTER_VALIDATE_INT) === false) {
                $res['message'] = 'Upah must be inputted as a whole number';
                return $this->jsonFalse($res);
            }

            $model->upah = (int)$input['upah'];
        }

        if (array_key_exists('aktif', $input)) {
            if (!$this->is_flag($input['aktif'])) {
                $res['message'] = 'Aktif must be 1/0';
                return $this->jsonFalse($res);
            }

            $model->aktif = $input['aktif'];
        }

        $token = $request->bearerToken();
        $nik = $this->getNik($token);

        $model->updated_by = $nik;
        $model->updated_at = Carbon::now()->format('Y-m-d H:i:s');

        $model->save();

        $res['message'] = 'Kriteria gaji detail updated successfully';
        return $this->jsonTrue($res);
    }

    ## Parts of tabel_referensi, input_referensi or nilai, sent as a list or as a ; separated value
    private function kriteria_parts($value): array
    {
        if (is_array($value)) {
            $value = implode(';', array_filter($value, 'is_scalar'));
        }

        return is_scalar($value) ? KriteriaGajiModel::split_kriteria((string)$value) : [];
    }

    ## Criteria of a header sent as {input_referensi: value}, returns [tables, inputs, error]
    ## null or empty value is skipped, so the frontend can send every criteria and leave the unused ones null
    ## The table is searched from the key, e.g. kode_lokasi_fisik -> mst_lokasi, unless the value is a criteria table itself, e.g. "kode_lokasi_payroll": "mst_lokasi"
    private function kriteria_map($value): array
    {
        if (!is_array($value) || (!empty($value) && array_is_list($value))) {
            return [[], [], 'Kriteria must be sent as an object, e.g. {"kode_lokasi_fisik": 1, "kode_tingkat_jabatan": null}'];
        }

        $tables = [];
        $inputs = [];

        foreach ($value as $key => $table) {
            if ($table === null || $table === '' || $table === false) continue;

            $key = trim((string)$key);

            if (!preg_match('/^[A-Za-z0-9_]+$/', $key)) {
                return [[], [], 'Kriteria ' . $key . ' is not valid!'];
            }

            $table = is_string($table) && KriteriaGajiModel::model_of_table(trim($table)) ? trim($table) : KriteriaGajiModel::table_of_input($key);

            if (!$table) {
                return [[], [], 'Tabel referensi of kriteria ' . $key . ' is not found, send the table as its value, e.g. "' . $key . '": "mst_lokasi"'];
            }

            $tables[] = $table;
            $inputs[] = $key;
        }

        return [$tables, $inputs, null];
    }

    ## Error of a header's tabel_referensi and input_referensi, null when valid
    ## Every table must have a model so its kode can be checked and its nama shown
    private function kriteria_referensi_error(array $tables, array $inputs): ?string
    {
        if (empty($tables) || empty($inputs)) {
            return 'Tabel referensi and input referensi are required!';
        }

        if (count($tables) !== count($inputs)) {
            return 'Tabel referensi and input referensi must have the same count!';
        }

        if (count(array_unique($inputs)) !== count($inputs)) {
            return 'Input referensi must not be duplicated!';
        }

        if (strlen(implode(';', $tables)) > 255 || strlen(implode(';', $inputs)) > 255) {
            return 'Tabel referensi and input referensi must not be longer than 255 characters!';
        }

        foreach ($tables as $table) {
            if (!KriteriaGajiModel::model_of_table($table)) {
                return 'Tabel referensi ' . $table . ' is not valid!';
            }
        }

        return null;
    }

    ## nilai of a detail as stored, returns [nilai, error]
    ## Each kode must exist in the header's table of the same order, and is stored as spelled in that table
    private function kriteria_nilai(KriteriaGajiModel $header, $value): array
    {
        $tables = KriteriaGajiModel::split_kriteria($header->tabel_referensi);

        ## nilai keyed by input_referensi is put in the header's order, null is skipped like in kriteria_map
        if (is_array($value) && !empty($value) && !array_is_list($value)) {
            $inputs = KriteriaGajiModel::split_kriteria($header->input_referensi);
            $value = array_filter($value, fn($kode) => $kode !== null && $kode !== '');

            $unknown = array_diff(array_keys($value), $inputs);
            if (!empty($unknown)) {
                return [null, 'Kriteria ' . implode(', ', $unknown) . ' is not in this kriteria gaji, it only has ' . implode(', ', $inputs)];
            }

            $missing = array_diff($inputs, array_keys($value));
            if (!empty($missing)) {
                return [null, 'Nilai of ' . implode(', ', $missing) . ' is required!'];
            }

            $value = array_map(fn($key) => $value[$key], $inputs);
        }

        $kode = $this->kriteria_parts($value);

        if (empty($kode)) {
            return [null, 'Nilai is required!'];
        }

        if (count($kode) !== count($tables)) {
            return [null, 'Nilai must have ' . count($tables) . ' kode, in the order of ' . implode(';', $tables)];
        }

        foreach ($tables as $idx => $table) {
            $stored = KriteriaGajiModel::kode_of_table($table, [$kode[$idx]]);

            if (!isset($stored[strtolower($kode[$idx])])) {
                return [null, 'Kode ' . $kode[$idx] . ' is not found in ' . $table];
            }

            $kode[$idx] = $stored[strtolower($kode[$idx])];
        }

        $nilai = implode(';', $kode);
        if (strlen($nilai) > 255) {
            return [null, 'Nilai must not be longer than 255 characters!'];
        }

        return [$nilai, null];
    }

    private function is_flag($value): bool
    {
        return is_scalar($value) && in_array((string)$value, ['0', '1'], true);
    }

    ## Error when another header of the same komponen gaji has a period that overlaps tanggal_awal - tanggal_akhir
    ## Dates must already be valid, see validate_tanggal_berlaku
    private function kriteria_period_error(string $kode_komponen_gaji, string $tanggal_awal, ?string $tanggal_akhir, ?int $except_id): ?string
    {
        $overlap = KriteriaGajiModel::overlapping_period($kode_komponen_gaji, $tanggal_awal, $tanggal_akhir, $except_id);
        if (!isset($overlap)) return null;

        return 'Kriteria gaji of this komponen gaji already exists from ' . $overlap->tanggal_awal . ' to ' . ($overlap->tanggal_akhir ?? 'no end date') . ', the periods can\'t overlap!';
    }

    public function insert_payroll_kriteria_template_gaji(Request $request)
    {
        $input = $request->all();

        $kode_perusahaan = $input['kode_perusahaan'] ?? '';
        $kode_lokasi_fisik = $input['kode_lokasi_fisik'] ?? '';
        $kode_template_gaji = $input['kode_template_gaji'] ?? '';

        if ($kode_perusahaan === '' || $kode_lokasi_fisik === '' || $kode_template_gaji === '') {
            $res['message'] = 'Kode perusahaan, kode lokasi fisik, and kode template gaji are required!';
            return $this->jsonFalse($res);
        }

        $token = $request->bearerToken();
        $nik = $this->getNik($token);

        $model = new KriteriaTemplateGajiModel();

        foreach ($input as $key => $value) {
            $model->{$key} = $value;
        }

        $model->created_at = Carbon::now()->format('Y-m-d H:i:s');
        $model->updated_at = Carbon::now()->format('Y-m-d H:i:s');
        $model->created_by = $nik;
        $model->updated_by = $nik;

        $model->save();

        $res['message'] = 'Kriteria template gaji created successfully';
        return $this->jsonTrue($res);
    }

    public function update_payroll_kriteria_template_gaji(Request $request)
    {
        $input = $request->all();

        $id = $input['id'] ?? '';

        if ($id === '') {
            $res['message'] = 'ID is required!';
            return $this->jsonFalse($res);
        }

        $token = $request->bearerToken();
        $nik = $this->getNik($token);

        $model = KriteriaTemplateGajiModel::where('id', $id)->first();

        if (!$model) {
            $res['message'] = 'Kriteria template gaji not found';
            return $this->jsonFalse($res);
        }

        foreach ($input as $key => $value) {
            $model->{$key} = $value;
        }

        $model->updated_by = $nik;
        $model->updated_at = Carbon::now()->format('Y-m-d H:i:s');

        $model->save();

        $res['message'] = 'Kriteria template gaji updated successfully';
        return $this->jsonTrue($res);
    }

    public function insert_payroll_kriteria_tunjangan(Request $request)
    {
        $input = $request->all();

        $id_grup_tunjangan = $input['id_grup_tunjangan'] ?? '';
        $kode_tipe_karyawan = $input['kode_tipe_karyawan'] ?? '';

        if ($id_grup_tunjangan === '' || $kode_tipe_karyawan === '') {
            $res['message'] = 'ID grup tunjangan and kode tipe karyawan are required!';
            return $this->jsonFalse($res);
        }

        $token = $request->bearerToken();
        $nik = $this->getNik($token);

        $model = new KriteriaTunjanganModel();

        foreach ($input as $key => $value) {
            $model->{$key} = $value;
        }

        $model->created_at = Carbon::now()->format('Y-m-d H:i:s');
        $model->updated_at = Carbon::now()->format('Y-m-d H:i:s');
        $model->created_by = $nik;
        $model->updated_by = $nik;

        $model->save();

        $res['message'] = 'Kriteria tunjangan created successfully';
        return $this->jsonTrue($res);
    }

    public function update_payroll_kriteria_tunjangan(Request $request)
    {
        $input = $request->all();

        $id = $input['id'] ?? '';

        if ($id === '') {
            $res['message'] = 'ID is required!';
            return $this->jsonFalse($res);
        }

        $token = $request->bearerToken();
        $nik = $this->getNik($token);

        $model = KriteriaTunjanganModel::where('id', $id)->first();

        if (!$model) {
            $res['message'] = 'Kriteria tunjangan not found';
            return $this->jsonFalse($res);
        }

        foreach ($input as $key => $value) {
            $model->{$key} = $value;
        }

        $model->updated_by = $nik;
        $model->updated_at = Carbon::now()->format('Y-m-d H:i:s');

        $model->save();

        $res['message'] = 'Kriteria tunjangan updated successfully';
        return $this->jsonTrue($res);
    }

    public function insert_payroll_npp_bpjs_kes(Request $request)
    {
        $input = $request->all();

        $kode = $input['kode'] ?? '';
        $nama = $input['nama'] ?? '';
        $kode_perusahaan = $input['kode_perusahaan'] ?? '';

        ## nama is NOT NULL without a default in mst_npp_bpjs_kes
        if ($kode === '' || $nama === '' || $kode_perusahaan === '') {
            $res['message'] = 'Kode, nama and kode perusahaan are required!';
            return $this->jsonFalse($res);
        }

        $existing = NPPBPJSKesModel::where('kode', $kode)->first();

        if ($existing) {
            $res['message'] = 'NPP BPJS Kesehatan already exists!';
            return $this->jsonFalse($res);
        }

        $token = $request->bearerToken();
        $nik = $this->getNik($token);

        $model = new NPPBPJSKesModel();

        foreach ($input as $key => $value) {
            $model->{$key} = $value;
        }

        $model->aktif = $input['aktif'] ?? 1;
        $model->created_at = Carbon::now()->format('Y-m-d H:i:s');
        $model->updated_at = Carbon::now()->format('Y-m-d H:i:s');
        $model->created_by = $nik;
        $model->updated_by = $nik;

        $model->save();

        $res['message'] = 'NPP BPJS Kesehatan created successfully';
        return $this->jsonTrue($res);
    }

    public function update_payroll_npp_bpjs_kes(Request $request)
    {
        $input = $request->all();

        $kode = $input['kode'] ?? '';

        if ($kode === '') {
            $res['message'] = 'Kode is required!';
            return $this->jsonFalse($res);
        }

        $token = $request->bearerToken();
        $nik = $this->getNik($token);

        $model = NPPBPJSKesModel::where('kode', $kode)->first();

        if (!$model) {
            $res['message'] = 'NPP BPJS Kesehatan not found';
            return $this->jsonFalse($res);
        }

        foreach ($input as $key => $value) {
            $model->{$key} = $value;
        }

        $model->aktif = $input['aktif'] ?? 1;
        $model->updated_by = $nik;
        $model->updated_at = Carbon::now()->format('Y-m-d H:i:s');

        $model->save();

        $res['message'] = 'NPP BPJS Kesehatan updated successfully';
        return $this->jsonTrue($res);
    }

    public function insert_payroll_npp_bpjs_kes_detail(Request $request)
    {
        $input = $request->all();

        $kode_npp_bpjs_kes = $input['kode_npp_bpjs_kes'] ?? '';
        $kode_tingkat_jabatan = $input['kode_tingkat_jabatan'] ?? '';

        if ($kode_npp_bpjs_kes === '' || $kode_tingkat_jabatan === '') {
            $res['message'] = 'Kode NPP BPJS Kesehatan and kode tingkat jabatan are required!';
            return $this->jsonFalse($res);
        }

        $token = $request->bearerToken();
        $nik = $this->getNik($token);

        $model = new NPPBPJSKesDetailModel();

        foreach ($input as $key => $value) {
            $model->{$key} = $value;
        }

        $model->created_at = Carbon::now()->format('Y-m-d H:i:s');
        $model->updated_at = Carbon::now()->format('Y-m-d H:i:s');
        $model->created_by = $nik;
        $model->updated_by = $nik;

        $model->save();

        $res['message'] = 'NPP BPJS Kesehatan detail created successfully';
        return $this->jsonTrue($res);
    }

    public function update_payroll_npp_bpjs_kes_detail(Request $request)
    {
        $input = $request->all();

        $id = $input['id'] ?? '';

        if ($id === '') {
            $res['message'] = 'ID is required!';
            return $this->jsonFalse($res);
        }

        $token = $request->bearerToken();
        $nik = $this->getNik($token);

        $model = NPPBPJSKesDetailModel::where('id', $id)->first();

        if (!$model) {
            $res['message'] = 'NPP BPJS Kesehatan detail not found';
            return $this->jsonFalse($res);
        }

        foreach ($input as $key => $value) {
            $model->{$key} = $value;
        }

        $model->updated_by = $nik;
        $model->updated_at = Carbon::now()->format('Y-m-d H:i:s');

        $model->save();

        $res['message'] = 'NPP BPJS Kesehatan detail updated successfully';
        return $this->jsonTrue($res);
    }

    // web-hris posts here (POST /npp_bpjs_kesehatan) with kode_provider, which mst_npp_bpjs_kes does not have
    public function insert_payroll_npp_bpjs_kesehatan(Request $request)
    {
        $request->replace(Arr::except($request->all(), ['kode_provider']));
        return $this->insert_payroll_npp_bpjs_kes($request);
    }

    // web-hris sends here (PUT /npp_bpjs_kesehatan) with kode_provider, which mst_npp_bpjs_kes does not have
    public function update_payroll_npp_bpjs_kesehatan(Request $request)
    {
        $request->replace(Arr::except($request->all(), ['kode_provider']));
        return $this->update_payroll_npp_bpjs_kes($request);
    }

    // web-hris posts here (POST /npp_bpjs_kesehatan_detail) with kode_perusahaan, which mst_npp_bpjs_kes_detail does not have
    public function insert_payroll_npp_bpjs_kesehatan_detail(Request $request)
    {
        $request->replace(Arr::except($request->all(), ['kode_perusahaan']));
        return $this->insert_payroll_npp_bpjs_kes_detail($request);
    }

    // web-hris sends here (PUT /npp_bpjs_kesehatan_detail) with kode_perusahaan, which mst_npp_bpjs_kes_detail does not have
    public function update_payroll_npp_bpjs_kesehatan_detail(Request $request)
    {
        $request->replace(Arr::except($request->all(), ['kode_perusahaan']));
        return $this->update_payroll_npp_bpjs_kes_detail($request);
    }

    public function insert_payroll_npp_bpjs_tk(Request $request)
    {
        $input = $request->all();

        $kode = $input['kode'] ?? '';
        $nama = $input['nama'] ?? '';
        $kode_perusahaan = $input['kode_perusahaan'] ?? '';

        ## nama is NOT NULL without a default in mst_npp_bpjs_tk
        if ($kode === '' || $nama === '' || $kode_perusahaan === '') {
            $res['message'] = 'Kode, nama and kode perusahaan are required!';
            return $this->jsonFalse($res);
        }

        $existing = NPPBPJSTKModel::where('kode', $kode)->first();

        if ($existing) {
            $res['message'] = 'NPP BPJS Ketenagakerjaan already exists!';
            return $this->jsonFalse($res);
        }

        $token = $request->bearerToken();
        $nik = $this->getNik($token);

        $model = new NPPBPJSTKModel();

        foreach ($input as $key => $value) {
            $model->{$key} = $value;
        }

        $model->aktif = $input['aktif'] ?? 1;
        $model->created_at = Carbon::now()->format('Y-m-d H:i:s');
        $model->updated_at = Carbon::now()->format('Y-m-d H:i:s');
        $model->created_by = $nik;
        $model->updated_by = $nik;

        $model->save();

        $res['message'] = 'NPP BPJS Ketenagakerjaan created successfully';
        return $this->jsonTrue($res);
    }

    public function update_payroll_npp_bpjs_tk(Request $request)
    {
        $input = $request->all();

        $kode = $input['kode'] ?? '';

        if ($kode === '') {
            $res['message'] = 'Kode is required!';
            return $this->jsonFalse($res);
        }

        $token = $request->bearerToken();
        $nik = $this->getNik($token);

        $model = NPPBPJSTKModel::where('kode', $kode)->first();

        if (!$model) {
            $res['message'] = 'NPP BPJS Ketenagakerjaan not found';
            return $this->jsonFalse($res);
        }

        foreach ($input as $key => $value) {
            $model->{$key} = $value;
        }

        $model->aktif = $input['aktif'] ?? 1;
        $model->updated_by = $nik;
        $model->updated_at = Carbon::now()->format('Y-m-d H:i:s');

        $model->save();

        $res['message'] = 'NPP BPJS Ketenagakerjaan updated successfully';
        return $this->jsonTrue($res);
    }

    public function insert_payroll_npp_bpjs_tk_detail(Request $request)
    {
        $input = $request->all();

        $kode_npp_bpjs_tk = $input['kode_npp_bpjs_tk'] ?? '';
        $kode_lokasi = $input['kode_lokasi'] ?? '';
        $kode_tingkat_jabatan = $input['kode_tingkat_jabatan'] ?? '';

        if ($kode_npp_bpjs_tk === '' || $kode_lokasi === '' || $kode_tingkat_jabatan === '') {
            $res['message'] = 'Kode NPP BPJS Ketenagakerjaan, kode lokasi, and kode tingkat jabatan are required!';
            return $this->jsonFalse($res);
        }

        $token = $request->bearerToken();
        $nik = $this->getNik($token);

        $model = new NPPBPJSTKDetailModel();

        foreach ($input as $key => $value) {
            $model->{$key} = $value;
        }

        $model->created_at = Carbon::now()->format('Y-m-d H:i:s');
        $model->updated_at = Carbon::now()->format('Y-m-d H:i:s');
        $model->created_by = $nik;
        $model->updated_by = $nik;

        $model->save();

        $res['message'] = 'NPP BPJS Ketenagakerjaan detail created successfully';
        return $this->jsonTrue($res);
    }

    public function update_payroll_npp_bpjs_tk_detail(Request $request)
    {
        $input = $request->all();

        $id = $input['id'] ?? '';

        if ($id === '') {
            $res['message'] = 'ID is required!';
            return $this->jsonFalse($res);
        }

        $token = $request->bearerToken();
        $nik = $this->getNik($token);

        $model = NPPBPJSTKDetailModel::where('id', $id)->first();

        if (!$model) {
            $res['message'] = 'NPP BPJS Ketenagakerjaan detail not found';
            return $this->jsonFalse($res);
        }

        foreach ($input as $key => $value) {
            $model->{$key} = $value;
        }

        $model->updated_by = $nik;
        $model->updated_at = Carbon::now()->format('Y-m-d H:i:s');

        $model->save();

        $res['message'] = 'NPP BPJS Ketenagakerjaan detail updated successfully';
        return $this->jsonTrue($res);
    }

    public function insert_payroll_npwp_perusahaan(Request $request)
    {
        $input = $request->all();

        $kode_kpp = $input['kode_kpp'] ?? '';
        $npwp = $input['npwp'] ?? '';
        $npwp_coretax = $input['npwp_coretax'] ?? '';

        if ($kode_kpp === '' || $npwp === '' || $npwp_coretax === '') {
            $res['message'] = 'Kode KPP, NPWP, and NPWP Coretax are required!';
            return $this->jsonFalse($res);
        }

        $token = $request->bearerToken();
        $nik = $this->getNik($token);

        $model = new NPWPPerusahaanModel();

        $this->fill_npwp_perusahaan($model, $input);

        $message = $this->validate_npwp_perusahaan($model);
        if ($message !== null) {
            $res['message'] = $message;
            return $this->jsonFalse($res);
        }

        $model->aktif = $input['aktif'] ?? 1;
        $model->created_at = Carbon::now()->format('Y-m-d H:i:s');
        $model->updated_at = Carbon::now()->format('Y-m-d H:i:s');
        $model->created_by = $nik;
        $model->updated_by = $nik;

        $model->save();

        $res['message'] = 'NPWP perusahaan created successfully';
        return $this->jsonTrue($res);
    }

    public function update_payroll_npwp_perusahaan(Request $request)
    {
        $input = $request->all();

        $id = $input['id'] ?? '';

        if ($id === '') {
            $res['message'] = 'ID is required!';
            return $this->jsonFalse($res);
        }

        $token = $request->bearerToken();
        $nik = $this->getNik($token);

        $model = NPWPPerusahaanModel::where('id', $id)->first();

        if (!$model) {
            $res['message'] = 'NPWP perusahaan not found';
            return $this->jsonFalse($res);
        }

        $this->fill_npwp_perusahaan($model, $input);

        $message = $this->validate_npwp_perusahaan($model);
        if ($message !== null) {
            $res['message'] = $message;
            return $this->jsonFalse($res);
        }

        $model->aktif = $input['aktif'] ?? $model->aktif;
        $model->updated_by = $nik;
        $model->updated_at = Carbon::now()->format('Y-m-d H:i:s');

        $model->save();

        $res['message'] = 'NPWP perusahaan updated successfully';
        return $this->jsonTrue($res);
    }

    ## Copies only mst_npwp_perusahaan columns that are sent, an empty optional field is saved as NULL
    private function fill_npwp_perusahaan(NPWPPerusahaanModel $model, array $input): void
    {
        $nullable = ['tanggal_registrasi', 'tanggal_akhir', 'nik_penanggung_jawab', 'nama_penanggung_jawab', 'npwp_penanggung_jawab'];

        foreach (array_merge(['kode_kpp', 'npwp', 'npwp_coretax'], $nullable) as $key) {
            if (array_key_exists($key, $input)) {
                $model->{$key} = in_array($key, $nullable) && $input[$key] === '' ? null : $input[$key];
            }
        }
    }

    ## Checks what the foreign keys and dates would refuse, so the user gets a message instead of an error
    private function validate_npwp_perusahaan(NPWPPerusahaanModel $model): ?string
    {
        if (!KPPModel::where('kode', $model->kode_kpp)->exists()) {
            return 'KPP not found';
        }

        if (isset($model->nik_penanggung_jawab) && !BiodataModel::where('nik', $model->nik_penanggung_jawab)->exists()) {
            return 'Penanggung jawab (NIK) not found';
        }

        if (isset($model->tanggal_registrasi, $model->tanggal_akhir) && $model->tanggal_akhir < $model->tanggal_registrasi) {
            return 'Tanggal akhir must be on or after tanggal registrasi!';
        }

        return null;
    }

    ## Violation deduction setting (UAT 07 ReUAT01), see PayrollController::get_pelanggaran_komponen_gaji.
    ## One row per company and component, "detail" has one row per warning level: durasi_bulan and persen_potongan (the percent that is cut)
    ## Error text of the "detail" list, null when every row is valid
    private function pelanggaran_komponen_gaji_detail_error(mixed $detail): ?string
    {
        if (!is_array($detail) || count($detail) == 0) {
            return 'Detail must have at least one warning level';
        }

        $dipakai = [];

        foreach (array_values($detail) as $index => $row) {
            $label = 'Detail row ' . ($index + 1) . ': ';

            if (!is_array($row)) {
                return $label . 'is not valid';
            }

            $kode = is_scalar($row["kode_tingkat_peringatan"] ?? null) ? trim((string) $row["kode_tingkat_peringatan"]) : '';

            if ($kode === '') {
                return $label . 'Warning level must be inputted';
            }

            if (!TingkatPeringatanModel::where('kode', $kode)->exists()) {
                return $label . 'Warning level is not valid';
            }

            if (in_array($kode, $dipakai)) {
                return $label . 'Warning level ' . $kode . ' is inputted twice';
            }

            $dipakai[] = $kode;

            $durasi = $row["durasi_bulan"] ?? null;
            if (!is_numeric($durasi) || (int) $durasi != $durasi || (int) $durasi < 1) {
                return $label . 'Duration must be a whole number of months, 1 or more';
            }

            $persen = $row["persen_potongan"] ?? null;
            if (!is_numeric($persen) || (float) $persen < 0 || (float) $persen > 100) {
                return $label . 'Deduction percent must be between 0 and 100';
            }
        }

        return null;
    }

    ## Replaces every detail row of the setting with the (already checked) rows of $detail
    private function simpan_pelanggaran_komponen_gaji_detail(PelanggaranKomponenGajiModel $setting, array $detail, ?string $nik): void
    {
        PelanggaranKomponenGajiDetailModel::where('id_pelanggaran_komponen_gaji', $setting->id)->delete();

        foreach (array_values($detail) as $row) {
            $model = new PelanggaranKomponenGajiDetailModel();
            $model->id_pelanggaran_komponen_gaji = $setting->id;
            $model->kode_tingkat_peringatan = trim((string) $row["kode_tingkat_peringatan"]);
            $model->durasi_bulan = (int) $row["durasi_bulan"];
            $model->pengali = PelanggaranKomponenGajiDetailModel::pengaliDariPersen((float) $row["persen_potongan"]);
            $model->created_by = $nik;
            $model->updated_by = $nik;
            $model->created_at = Carbon::now()->format('Y-m-d H:i:s');
            $model->updated_at = Carbon::now()->format('Y-m-d H:i:s');
            $model->save();
        }
    }

    public function insert_payroll_pelanggaran_komponen_gaji(Request $request): void
    {
        $input = $request->all();
        $nik = $this->getNik($request->bearerToken());

        $kode_perusahaan = is_scalar($input["kode_perusahaan"] ?? null) ? trim((string) $input["kode_perusahaan"]) : '';
        $kode_komponen_gaji = is_scalar($input["kode_komponen_gaji"] ?? null) ? trim((string) $input["kode_komponen_gaji"]) : '';

        if ($kode_perusahaan === '' || $kode_komponen_gaji === '') {
            $res['message'] = 'Company and salary component are required!';
            $this->jsonFalse($res);
        }

        if (!PerusahaanModel::where('kode', $kode_perusahaan)->exists()) {
            $res['message'] = 'Company is not found';
            $this->jsonFalse($res);
        }

        if (!KomponenGajiModel::where('kode', $kode_komponen_gaji)->exists()) {
            $res['message'] = 'Salary component is not found';
            $this->jsonFalse($res);
        }

        if (PelanggaranKomponenGajiModel::where('kode_perusahaan', $kode_perusahaan)->where('kode_komponen_gaji', $kode_komponen_gaji)->exists()) {
            $res['message'] = 'Deduction setting of this company and component already exists, edit it instead';
            $this->jsonFalse($res);
        }

        $message = $this->pelanggaran_komponen_gaji_detail_error($input["detail"] ?? null);
        if (isset($message)) {
            $res['message'] = $message;
            $this->jsonFalse($res);
        }

        try {
            DB::beginTransaction();

            $setting = new PelanggaranKomponenGajiModel();
            $setting->kode_perusahaan = $kode_perusahaan;
            $setting->kode_komponen_gaji = $kode_komponen_gaji;
            $setting->aktif = isset($input["aktif"]) && (string) $input["aktif"] === '0' ? 0 : 1;
            $setting->created_by = $nik;
            $setting->updated_by = $nik;
            $setting->created_at = Carbon::now()->format('Y-m-d H:i:s');
            $setting->updated_at = Carbon::now()->format('Y-m-d H:i:s');
            $setting->save();

            $this->simpan_pelanggaran_komponen_gaji_detail($setting, $input["detail"], $nik);

            DB::commit();
        } catch (Throwable $e) {
            DB::rollBack();
            Log::error($e);
            $res['message'] = 'Failed insert deduction setting';
            $this->jsonFalse($res);
        }

        $res['message'] = 'Deduction setting created successfully';
        $res['id'] = $setting->id;
        $this->jsonTrue($res);
    }

    ## Company and component cannot change. "aktif" and "detail" are optional, "detail" replaces every level row when it is sent
    public function update_payroll_pelanggaran_komponen_gaji(Request $request): void
    {
        $input = $request->all();
        $nik = $this->getNik($request->bearerToken());

        $id = $input['id'] ?? '';

        if (!is_scalar($id) || $id === '') {
            $res['message'] = 'ID is required!';
            $this->jsonFalse($res);
        }

        /** @var ?PelanggaranKomponenGajiModel $setting */
        $setting = PelanggaranKomponenGajiModel::where('id', $id)->first();

        if (!isset($setting)) {
            $res['message'] = 'Deduction setting not found';
            $this->jsonFalse($res);
        }

        if (array_key_exists("detail", $input)) {
            $message = $this->pelanggaran_komponen_gaji_detail_error($input["detail"]);
            if (isset($message)) {
                $res['message'] = $message;
                $this->jsonFalse($res);
            }
        }

        try {
            DB::beginTransaction();

            if (isset($input["aktif"]) && in_array((string) $input["aktif"], ['0', '1'], true)) {
                $setting->aktif = (int) $input["aktif"];
            }

            $setting->updated_by = $nik;
            $setting->updated_at = Carbon::now()->format('Y-m-d H:i:s');
            $setting->save();

            if (array_key_exists("detail", $input)) {
                $this->simpan_pelanggaran_komponen_gaji_detail($setting, $input["detail"], $nik);
            }

            DB::commit();
        } catch (Throwable $e) {
            DB::rollBack();
            Log::error($e);
            $res['message'] = 'Failed update deduction setting';
            $this->jsonFalse($res);
        }

        $res['message'] = 'Deduction setting updated successfully';
        $this->jsonTrue($res);
    }

    ## Only an inactive setting (aktif = 0) can be deleted, payroll only reads active ones. The detail rows go with it (no ON DELETE CASCADE)
    public function delete_payroll_pelanggaran_komponen_gaji(Request $request): void
    {
        $input = $request->all();

        $id = $input['id'] ?? '';

        if (!is_scalar($id) || $id === '') {
            $res['message'] = 'ID is required!';
            $this->jsonFalse($res);
        }

        /** @var ?PelanggaranKomponenGajiModel $setting */
        $setting = PelanggaranKomponenGajiModel::where('id', $id)->first();

        if (!isset($setting)) {
            $res['message'] = 'Deduction setting not found';
            $this->jsonFalse($res);
        }

        if ((int) $setting->aktif === 1) {
            $res['message'] = 'Deduction setting is still active, inactivate it first before deleting';
            $this->jsonFalse($res);
        }

        try {
            DB::beginTransaction();

            PelanggaranKomponenGajiDetailModel::where('id_pelanggaran_komponen_gaji', $setting->id)->delete();
            $setting->delete();

            DB::commit();
        } catch (Throwable $e) {
            DB::rollBack();
            Log::error($e);
            $res['message'] = 'Failed to delete deduction setting';
            $this->jsonFalse($res);
        }

        $res['message'] = 'Deduction setting deleted successfully';
        $this->jsonTrue($res);
    }

    public function insert_payroll_pinjaman_komponen_gaji(Request $request)
    {
        $input = $request->all();

        $kode_pinjaman = $input['kode_pinjaman'] ?? '';
        $kode_komponen_gaji = $input['kode_komponen_gaji'] ?? '';

        if ($kode_pinjaman === '' || $kode_komponen_gaji === '') {
            $res['message'] = 'Kode pinjaman and kode komponen gaji are required!';
            return $this->jsonFalse($res);
        }

        $token = $request->bearerToken();
        $nik = $this->getNik($token);

        $model = new PinjamanKomponenGajiModel();

        foreach ($input as $key => $value) {
            $model->{$key} = $value;
        }

        $model->created_at = Carbon::now()->format('Y-m-d H:i:s');
        $model->updated_at = Carbon::now()->format('Y-m-d H:i:s');
        $model->created_by = $nik;
        $model->updated_by = $nik;

        $model->save();

        $res['message'] = 'Pinjaman komponen gaji created successfully';
        return $this->jsonTrue($res);
    }

    public function update_payroll_pinjaman_komponen_gaji(Request $request)
    {
        $input = $request->all();

        $id = $input['id'] ?? '';

        if ($id === '') {
            $res['message'] = 'ID is required!';
            return $this->jsonFalse($res);
        }

        $token = $request->bearerToken();
        $nik = $this->getNik($token);

        $model = PinjamanKomponenGajiModel::where('id', $id)->first();

        if (!$model) {
            $res['message'] = 'Pinjaman komponen gaji not found';
            return $this->jsonFalse($res);
        }

        foreach ($input as $key => $value) {
            $model->{$key} = $value;
        }

        $model->updated_by = $nik;
        $model->updated_at = Carbon::now()->format('Y-m-d H:i:s');

        $model->save();

        $res['message'] = 'Pinjaman komponen gaji updated successfully';
        return $this->jsonTrue($res);
    }

    ## Validasi periode berlaku tanggal_awal - tanggal_akhir (tanggal_akhir boleh kosong)
    private function validate_tanggal_berlaku($tanggal_awal, $tanggal_akhir)
    {
        foreach (['Tanggal awal' => $tanggal_awal, 'Tanggal akhir' => $tanggal_akhir] as $label => $tanggal) {
            if (!isset($tanggal) || $tanggal === '') {
                continue;
            }

            $d = \DateTime::createFromFormat('Y-m-d', $tanggal);
            if (!$d || $d->format('Y-m-d') !== $tanggal) {
                return $label . ' must be in YYYY-MM-DD format!';
            }
        }

        if (isset($tanggal_akhir) && $tanggal_akhir !== '' && $tanggal_akhir < $tanggal_awal) {
            return 'Tanggal akhir must be on or after tanggal awal!';
        }

        return null;
    }

    public function insert_payroll_pph_pajak(Request $request)
    {
        $input = $request->all();
        unset($input['tahun_mulai']);

        $tanggal_awal = $input['tanggal_awal'] ?? '';
        $pendapatan_mulai = $input['pendapatan_mulai'] ?? '';
        $pendapatan_akhir = $input['pendapatan_akhir'] ?? '';
        $persentase = $input['persentase'] ?? '';

        if ($tanggal_awal === '' || $pendapatan_mulai === '' || $pendapatan_akhir === '' || $persentase === '') {
            $res['message'] = 'Tanggal awal, pendapatan mulai, pendapatan akhir, and persentase are required!';
            return $this->jsonFalse($res);
        }

        if ($message = $this->validate_tanggal_berlaku($tanggal_awal, $input['tanggal_akhir'] ?? null)) {
            $res['message'] = $message;
            return $this->jsonFalse($res);
        }

        $token = $request->bearerToken();
        $nik = $this->getNik($token);

        $model = new PPHPajakModel();

        foreach ($input as $key => $value) {
            $model->{$key} = $value;
        }

        $model->created_at = Carbon::now()->format('Y-m-d H:i:s');
        $model->updated_at = Carbon::now()->format('Y-m-d H:i:s');
        $model->created_by = $nik;
        $model->updated_by = $nik;

        $model->save();

        $res['message'] = 'PPh pajak created successfully';
        return $this->jsonTrue($res);
    }

    public function update_payroll_pph_pajak(Request $request)
    {
        $input = $request->all();

        $id = $input['id'] ?? '';

        if ($id === '') {
            $res['message'] = 'ID is required!';
            return $this->jsonFalse($res);
        }

        $token = $request->bearerToken();
        $nik = $this->getNik($token);

        $model = PPHPajakModel::where('id', $id)->first();

        if (!$model) {
            $res['message'] = 'PPh pajak not found';
            return $this->jsonFalse($res);
        }

        unset($input['tahun_mulai']);
        if ($message = $this->validate_tanggal_berlaku($input['tanggal_awal'] ?? $model->tanggal_awal, array_key_exists('tanggal_akhir', $input) ? $input['tanggal_akhir'] : $model->tanggal_akhir)) {
            $res['message'] = $message;
            return $this->jsonFalse($res);
        }

        foreach ($input as $key => $value) {
            $model->{$key} = $value;
        }

        $model->updated_by = $nik;
        $model->updated_at = Carbon::now()->format('Y-m-d H:i:s');

        $model->save();

        $res['message'] = 'PPh pajak updated successfully';
        return $this->jsonTrue($res);
    }

    public function insert_payroll_pph_pesangon(Request $request)
    {
        $input = $request->all();
        unset($input['tahun_mulai']);

        $tanggal_awal = $input['tanggal_awal'] ?? '';
        $pendapatan_mulai = $input['pendapatan_mulai'] ?? '';
        $pendapatan_akhir = $input['pendapatan_akhir'] ?? '';
        $persentase = $input['persentase'] ?? '';

        if ($tanggal_awal === '' || $pendapatan_mulai === '' || $pendapatan_akhir === '' || $persentase === '') {
            $res['message'] = 'Tanggal awal, pendapatan mulai, pendapatan akhir, and persentase are required!';
            return $this->jsonFalse($res);
        }

        if ($message = $this->validate_tanggal_berlaku($tanggal_awal, $input['tanggal_akhir'] ?? null)) {
            $res['message'] = $message;
            return $this->jsonFalse($res);
        }

        $token = $request->bearerToken();
        $nik = $this->getNik($token);

        $model = new PPHPesangonModel();

        foreach ($input as $key => $value) {
            $model->{$key} = $value;
        }

        $model->created_at = Carbon::now()->format('Y-m-d H:i:s');
        $model->updated_at = Carbon::now()->format('Y-m-d H:i:s');
        $model->created_by = $nik;
        $model->updated_by = $nik;

        $model->save();

        $res['message'] = 'PPh pesangon created successfully';
        return $this->jsonTrue($res);
    }

    public function update_payroll_pph_pesangon(Request $request)
    {
        $input = $request->all();

        $id = $input['id'] ?? '';

        if ($id === '') {
            $res['message'] = 'ID is required!';
            return $this->jsonFalse($res);
        }

        $token = $request->bearerToken();
        $nik = $this->getNik($token);

        $model = PPHPesangonModel::where('id', $id)->first();

        if (!$model) {
            $res['message'] = 'PPh pesangon not found';
            return $this->jsonFalse($res);
        }

        unset($input['tahun_mulai']);
        if ($message = $this->validate_tanggal_berlaku($input['tanggal_awal'] ?? $model->tanggal_awal, array_key_exists('tanggal_akhir', $input) ? $input['tanggal_akhir'] : $model->tanggal_akhir)) {
            $res['message'] = $message;
            return $this->jsonFalse($res);
        }

        foreach ($input as $key => $value) {
            $model->{$key} = $value;
        }

        $model->updated_by = $nik;
        $model->updated_at = Carbon::now()->format('Y-m-d H:i:s');

        $model->save();

        $res['message'] = 'PPh pesangon updated successfully';
        return $this->jsonTrue($res);
    }

    public function insert_payroll_pph_ter(Request $request)
    {
        $input = $request->all();
        unset($input['tahun_mulai']);

        $tanggal_awal = $input['tanggal_awal'] ?? '';
        $kode_ter = $input['kode_ter'] ?? '';
        $pendapatan_mulai = $input['pendapatan_mulai'] ?? '';
        $pendapatan_akhir = $input['pendapatan_akhir'] ?? '';
        $persentase = $input['persentase'] ?? '';

        if ($tanggal_awal === '' || $kode_ter === '' || $pendapatan_mulai === '' || $pendapatan_akhir === '' || $persentase === '') {
            $res['message'] = 'Tanggal awal, kode TER, pendapatan mulai, pendapatan akhir, and persentase are required!';
            return $this->jsonFalse($res);
        }

        if ($message = $this->validate_tanggal_berlaku($tanggal_awal, $input['tanggal_akhir'] ?? null)) {
            $res['message'] = $message;
            return $this->jsonFalse($res);
        }

        $token = $request->bearerToken();
        $nik = $this->getNik($token);

        $model = new PPHTERModel();

        foreach ($input as $key => $value) {
            $model->{$key} = $value;
        }

        $model->created_at = Carbon::now()->format('Y-m-d H:i:s');
        $model->updated_at = Carbon::now()->format('Y-m-d H:i:s');
        $model->created_by = $nik;
        $model->updated_by = $nik;

        $model->save();

        $res['message'] = 'PPh TER created successfully';
        return $this->jsonTrue($res);
    }

    public function update_payroll_pph_ter(Request $request)
    {
        $input = $request->all();

        $id = $input['id'] ?? '';

        if ($id === '') {
            $res['message'] = 'ID is required!';
            return $this->jsonFalse($res);
        }

        $token = $request->bearerToken();
        $nik = $this->getNik($token);

        $model = PPHTERModel::where('id', $id)->first();

        if (!$model) {
            $res['message'] = 'PPh TER not found';
            return $this->jsonFalse($res);
        }

        unset($input['tahun_mulai']);
        if ($message = $this->validate_tanggal_berlaku($input['tanggal_awal'] ?? $model->tanggal_awal, array_key_exists('tanggal_akhir', $input) ? $input['tanggal_akhir'] : $model->tanggal_akhir)) {
            $res['message'] = $message;
            return $this->jsonFalse($res);
        }

        foreach ($input as $key => $value) {
            $model->{$key} = $value;
        }

        $model->updated_by = $nik;
        $model->updated_at = Carbon::now()->format('Y-m-d H:i:s');

        $model->save();

        $res['message'] = 'PPh TER updated successfully';
        return $this->jsonTrue($res);
    }

    public function insert_payroll_ptkp(Request $request)
    {
        $input = $request->all();

        $tanggal_awal = $input['tanggal_awal'] ?? '';
        $jenis_ptkp = $input['jenis_ptkp'] ?? '';
        $ptkp = $input['ptkp'] ?? '';

        if ($tanggal_awal === '' || $jenis_ptkp === '' || $ptkp === '') {
            $res['message'] = 'Tanggal awal, jenis PTKP, and PTKP are required!';
            return $this->jsonFalse($res);
        }

        if ($message = $this->validate_tanggal_berlaku($tanggal_awal, $input['tanggal_akhir'] ?? null)) {
            $res['message'] = $message;
            return $this->jsonFalse($res);
        }

        $token = $request->bearerToken();
        $nik = $this->getNik($token);

        $model = new PTKPModel();

        foreach ($input as $key => $value) {
            $model->{$key} = $value;
        }

        $model->aktif = $input['aktif'] ?? 1;
        $model->created_at = Carbon::now()->format('Y-m-d H:i:s');
        $model->updated_at = Carbon::now()->format('Y-m-d H:i:s');
        $model->created_by = $nik;
        $model->updated_by = $nik;

        $model->save();

        $res['message'] = 'PTKP created successfully';
        return $this->jsonTrue($res);
    }

    public function update_payroll_ptkp(Request $request)
    {
        $input = $request->all();

        $id = $input['id'] ?? '';

        if ($id === '') {
            $res['message'] = 'ID is required!';
            return $this->jsonFalse($res);
        }

        $token = $request->bearerToken();
        $nik = $this->getNik($token);

        $model = PTKPModel::where('id', $id)->first();

        if (!$model) {
            $res['message'] = 'PTKP not found';
            return $this->jsonFalse($res);
        }

        if ($message = $this->validate_tanggal_berlaku($input['tanggal_awal'] ?? $model->tanggal_awal, array_key_exists('tanggal_akhir', $input) ? $input['tanggal_akhir'] : $model->tanggal_akhir)) {
            $res['message'] = $message;
            return $this->jsonFalse($res);
        }

        foreach ($input as $key => $value) {
            $model->{$key} = $value;
        }

        $model->aktif = $input['aktif'] ?? 1;
        $model->updated_by = $nik;
        $model->updated_at = Carbon::now()->format('Y-m-d H:i:s');

        $model->save();

        $res['message'] = 'PTKP updated successfully';
        return $this->jsonTrue($res);
    }

    public function insert_payroll_template_gaji(Request $request)
    {
        $input = $request->all();

        $kode = $input['kode'] ?? '';
        $nama = $input['nama'] ?? '';

        if ($kode === '' || $nama === '') {
            $res['message'] = 'Kode and nama are required!';
            return $this->jsonFalse($res);
        }

        $existing = TemplateGajiModel::where('kode', $kode)->first();

        if ($existing) {
            $res['message'] = 'Template gaji already exists!';
            return $this->jsonFalse($res);
        }

        $token = $request->bearerToken();
        $nik = $this->getNik($token);

        $model = new TemplateGajiModel();

        foreach ($input as $key => $value) {
            $model->{$key} = $value;
        }

        $model->created_at = Carbon::now()->format('Y-m-d H:i:s');
        $model->updated_at = Carbon::now()->format('Y-m-d H:i:s');
        $model->created_by = $nik;
        $model->updated_by = $nik;

        $model->save();

        $res['message'] = 'Template gaji created successfully';
        return $this->jsonTrue($res);
    }

    public function update_payroll_template_gaji(Request $request)
    {
        $input = $request->all();

        $kode = $input['kode'] ?? '';

        if ($kode === '') {
            $res['message'] = 'Kode is required!';
            return $this->jsonFalse($res);
        }

        $token = $request->bearerToken();
        $nik = $this->getNik($token);

        $model = TemplateGajiModel::where('kode', $kode)->first();

        if (!$model) {
            $res['message'] = 'Template gaji not found';
            return $this->jsonFalse($res);
        }

        foreach ($input as $key => $value) {
            $model->{$key} = $value;
        }

        $model->updated_by = $nik;
        $model->updated_at = Carbon::now()->format('Y-m-d H:i:s');

        $model->save();

        $res['message'] = 'Template gaji updated successfully';
        return $this->jsonTrue($res);
    }

    public function insert_payroll_template_gaji_detail(Request $request)
    {
        $input = $request->all();

        $kode_template_gaji = $input['kode_template_gaji'] ?? '';
        $kode_komponen_gaji = $input['kode_komponen_gaji'] ?? '';

        if ($kode_template_gaji === '' || $kode_komponen_gaji === '') {
            $res['message'] = 'Kode template gaji and kode komponen gaji are required!';
            return $this->jsonFalse($res);
        }

        $token = $request->bearerToken();
        $nik = $this->getNik($token);

        $model = new TemplateGajiDetailModel();

        foreach ($input as $key => $value) {
            $model->{$key} = $value;
        }

        $model->created_at = Carbon::now()->format('Y-m-d H:i:s');
        $model->updated_at = Carbon::now()->format('Y-m-d H:i:s');
        $model->created_by = $nik;
        $model->updated_by = $nik;

        $model->save();

        $res['message'] = 'Template gaji detail created successfully';
        return $this->jsonTrue($res);
    }

    public function update_payroll_template_gaji_detail(Request $request)
    {
        $input = $request->all();

        $id = $input['id'] ?? '';

        if ($id === '') {
            $res['message'] = 'ID is required!';
            return $this->jsonFalse($res);
        }

        $token = $request->bearerToken();
        $nik = $this->getNik($token);

        $model = TemplateGajiDetailModel::where('id', $id)->first();

        if (!$model) {
            $res['message'] = 'Template gaji detail not found';
            return $this->jsonFalse($res);
        }

        foreach ($input as $key => $value) {
            $model->{$key} = $value;
        }

        $model->updated_by = $nik;
        $model->updated_at = Carbon::now()->format('Y-m-d H:i:s');

        $model->save();

        $res['message'] = 'Template gaji detail updated successfully';
        return $this->jsonTrue($res);
    }

    public function insert_payroll_template_pph(Request $request)
    {
        $input = $request->all();

        $nama = $input['nama'] ?? '';

        if ($nama === '') {
            $res['message'] = 'Nama is required!';
            return $this->jsonFalse($res);
        }

        $token = $request->bearerToken();
        $nik = $this->getNik($token);

        if (($input['tanggal_awal'] ?? '') === '') {
            $res['message'] = 'Tanggal awal is required!';
            return $this->jsonFalse($res);
        }

        $model = new PPHTemplateModel();

        $message = $this->fill_template_pph($model, $input);
        if ($message !== null) {
            $res['message'] = $message;
            return $this->jsonFalse($res);
        }

        $model->aktif = $model->aktif ?? 1;
        $model->created_at = Carbon::now()->format('Y-m-d H:i:s');
        $model->updated_at = Carbon::now()->format('Y-m-d H:i:s');
        $model->created_by = $nik;
        $model->updated_by = $nik;

        $model->save();

        $res['message'] = 'PPh template created successfully';
        return $this->jsonTrue($res);
    }

    public function update_payroll_template_pph(Request $request)
    {
        $input = $request->all();

        $id = $input['id'] ?? '';

        if ($id === '') {
            $res['message'] = 'ID is required!';
            return $this->jsonFalse($res);
        }

        $token = $request->bearerToken();
        $nik = $this->getNik($token);

        $model = PPHTemplateModel::where('id', $id)->first();

        if (!$model) {
            $res['message'] = 'PPh template not found';
            return $this->jsonFalse($res);
        }

        $message = $this->fill_template_pph($model, $input);
        if ($message !== null) {
            $res['message'] = $message;
            return $this->jsonFalse($res);
        }

        $model->updated_by = $nik;
        $model->updated_at = Carbon::now()->format('Y-m-d H:i:s');

        $model->save();

        $res['message'] = 'PPh template updated successfully';
        return $this->jsonTrue($res);
    }

    ## Copies only mst_template_pph columns that are sent (empty tanggal_akhir = no end, aktif not sent = unchanged). Returns the error message or null
    private function fill_template_pph(PPHTemplateModel $model, array $input): ?string
    {
        if (array_key_exists('nama', $input) && (!is_string($input['nama']) || trim($input['nama']) === '')) {
            return 'Nama is required!';
        }
        if (array_key_exists('tanggal_awal', $input) && (!is_string($input['tanggal_awal']) || $input['tanggal_awal'] === '')) {
            return 'Tanggal awal is required!';
        }
        if (array_key_exists('tanggal_akhir', $input) && isset($input['tanggal_akhir']) && !is_string($input['tanggal_akhir'])) {
            return 'Tanggal akhir must be in YYYY-MM-DD format!';
        }
        $message = $this->validate_aktif($input);
        if ($message !== null) {
            return $message;
        }

        foreach (['nama', 'tanggal_awal', 'tanggal_akhir', 'aktif'] as $key) {
            if (array_key_exists($key, $input)) {
                $model->{$key} = $key === 'tanggal_akhir' && $input[$key] === '' ? null : $input[$key];
            }
        }

        return $this->validate_tanggal_berlaku($model->tanggal_awal, $model->tanggal_akhir);
    }

    ## aktif is optional, but when sent it must be 0 or 1. Returns the error message or null
    private function validate_aktif(array $input): ?string
    {
        if (array_key_exists('aktif', $input) && (!is_scalar($input['aktif']) || !in_array((string) $input['aktif'], ['0', '1'], true))) {
            return 'Aktif must be 0 or 1!';
        }

        return null;
    }

    public function insert_payroll_template_pph_detail_gaji(Request $request)
    {
        $input = $request->all();

        $id_pph_template = $input['id_pph_template'] ?? '';
        $kode_komponen_pph = $input['kode_komponen_pph'] ?? '';
        $kode_komponen_gaji = $input['kode_komponen_gaji'] ?? '';
        $tipe = $input['tipe'] ?? '';

        if ($id_pph_template === '' || $kode_komponen_pph === '' || $kode_komponen_gaji === '' || $tipe === '') {
            $res['message'] = 'ID PPh template, kode komponen PPh, kode komponen gaji, and tipe are required!';
            return $this->jsonFalse($res);
        }

        $token = $request->bearerToken();
        $nik = $this->getNik($token);

        $model = new PPHTemplateDetailModel();

        foreach ($input as $key => $value) {
            $model->{$key} = $value;
        }

        $model->aktif = $input['aktif'] ?? 1;
        $model->created_at = Carbon::now()->format('Y-m-d H:i:s');
        $model->updated_at = Carbon::now()->format('Y-m-d H:i:s');
        $model->created_by = $nik;
        $model->updated_by = $nik;

        $model->save();

        $res['message'] = 'PPh template detail gaji created successfully';
        return $this->jsonTrue($res);
    }

    public function update_payroll_template_pph_detail_gaji(Request $request)
    {
        $input = $request->all();

        $id = $input['id'] ?? '';

        if ($id === '') {
            $res['message'] = 'ID is required!';
            return $this->jsonFalse($res);
        }

        $token = $request->bearerToken();
        $nik = $this->getNik($token);

        $model = PPHTemplateDetailModel::where('id', $id)->first();

        if (!$model) {
            $res['message'] = 'PPh template detail gaji not found';
            return $this->jsonFalse($res);
        }

        $message = $this->validate_aktif($input);
        if ($message !== null) {
            $res['message'] = $message;
            return $this->jsonFalse($res);
        }

        ## aktif not sent = unchanged
        foreach ($input as $key => $value) {
            $model->{$key} = $value;
        }

        $model->updated_by = $nik;
        $model->updated_at = Carbon::now()->format('Y-m-d H:i:s');

        $model->save();

        $res['message'] = 'PPh template detail gaji updated successfully';
        return $this->jsonTrue($res);
    }

    public function insert_payroll_template_pph_detail_kriteria(Request $request)
    {
        $input = $request->all();

        $id_template_pph = $input['id_template_pph'] ?? '';
        $kode_perusahaan = $input['kode_perusahaan'] ?? '';
        $kode_lokasi = $input['kode_lokasi'] ?? '';
        $kode_tipe_karyawan = $input['kode_tipe_karyawan'] ?? '';

        if ($id_template_pph === '' || $kode_perusahaan === '' || $kode_lokasi === '' || $kode_tipe_karyawan === '') {
            $res['message'] = 'ID template PPh, kode perusahaan, kode lokasi, and kode tipe karyawan are required!';
            return $this->jsonFalse($res);
        }

        $token = $request->bearerToken();
        $nik = $this->getNik($token);

        $model = new PPHTemplateDetailKriteriaModel();

        foreach ($input as $key => $value) {
            $model->{$key} = $value;
        }

        $model->created_at = Carbon::now()->format('Y-m-d H:i:s');
        $model->updated_at = Carbon::now()->format('Y-m-d H:i:s');
        $model->created_by = $nik;
        $model->updated_by = $nik;

        $model->save();

        $res['message'] = 'PPh template detail kriteria created successfully';
        return $this->jsonTrue($res);
    }

    public function update_payroll_template_pph_detail_kriteria(Request $request)
    {
        $input = $request->all();

        $id = $input['id'] ?? '';

        if ($id === '') {
            $res['message'] = 'ID is required!';
            return $this->jsonFalse($res);
        }

        $token = $request->bearerToken();
        $nik = $this->getNik($token);

        $model = PPHTemplateDetailKriteriaModel::where('id', $id)->first();

        if (!$model) {
            $res['message'] = 'PPh template detail kriteria not found';
            return $this->jsonFalse($res);
        }

        foreach ($input as $key => $value) {
            $model->{$key} = $value;
        }

        $model->updated_by = $nik;
        $model->updated_at = Carbon::now()->format('Y-m-d H:i:s');

        $model->save();

        $res['message'] = 'PPh template detail kriteria updated successfully';
        return $this->jsonTrue($res);
    }

    public function insert_payroll_tipe_pinjaman(Request $request)
    {
        $input = $request->all();

        $kode = $input['kode'] ?? '';
        $nama = $input['nama'] ?? '';
        $kode_grup_tipe_pinjaman = $input['kode_grup_tipe_pinjaman'] ?? '';
        $subsidi_perusahaan = $input['subsidi_perusahaan'] ?? '';
        $porsi_karyawan = $input['porsi_karyawan'] ?? '';

        if ($kode === '' || $nama === '' || $kode_grup_tipe_pinjaman === '' || $subsidi_perusahaan === '' || $porsi_karyawan === '') {
            $res['message'] = 'Kode, nama, kode grup tipe pinjaman, subsidi perusahaan, and porsi karyawan are required!';
            return $this->jsonFalse($res);
        }

        $existing = TipePinjamanModel::where('kode', $kode)->first();

        if ($existing) {
            $res['message'] = 'Tipe pinjaman already exists!';
            return $this->jsonFalse($res);
        }

        $token = $request->bearerToken();
        $nik = $this->getNik($token);

        $model = new TipePinjamanModel();

        foreach ($input as $key => $value) {
            $model->{$key} = $value;
        }

        $model->aktif = $input['aktif'] ?? 1;
        $model->created_at = Carbon::now()->format('Y-m-d H:i:s');
        $model->updated_at = Carbon::now()->format('Y-m-d H:i:s');
        $model->created_by = $nik;
        $model->updated_by = $nik;

        $model->save();

        $res['message'] = 'Tipe pinjaman created successfully';
        return $this->jsonTrue($res);
    }

    public function update_payroll_tipe_pinjaman(Request $request)
    {
        $input = $request->all();

        $kode = $input['kode'] ?? '';

        if ($kode === '') {
            $res['message'] = 'Kode is required!';
            return $this->jsonFalse($res);
        }

        $token = $request->bearerToken();
        $nik = $this->getNik($token);

        $model = TipePinjamanModel::where('kode', $kode)->first();

        if (!$model) {
            $res['message'] = 'Tipe pinjaman not found';
            return $this->jsonFalse($res);
        }

        foreach ($input as $key => $value) {
            $model->{$key} = $value;
        }

        $model->aktif = $input['aktif'] ?? 1;
        $model->updated_by = $nik;
        $model->updated_at = Carbon::now()->format('Y-m-d H:i:s');

        $model->save();

        $res['message'] = 'Tipe pinjaman updated successfully';
        return $this->jsonTrue($res);
    }

    public function delete_payroll_tipe_pinjaman(Request $request): mixed
    {
        $input = $request->all();

        $kode = $input['kode'] ?? '';

        if ($kode === '') {
            $res['message'] = 'Kode is required!';
            return $this->jsonFalse($res);
        }

        $model = TipePinjamanModel::where('kode', $kode)->first();

        if (!$model) {
            $res['message'] = 'Tipe pinjaman not found';
            return $this->jsonFalse($res);
        }

        ## Deleting tipe pinjaman is only allowed when no table that has foreign key to it is using it
        if ($used_in = $this->used_by_foreign_key($model)) {
            $res['message'] = 'Tipe pinjaman is still used in ' . $used_in . ', it cannot be deleted';
            return $this->jsonFalse($res);
        }

        try {
            TipePinjamanModel::where('kode', $kode)->delete();
        } catch (Throwable $e) {
            Log::error($e);
            $res['message'] = 'Failed to delete tipe pinjaman';
            return $this->jsonFalse($res);
        }

        $res['message'] = 'Tipe pinjaman deleted successfully';
        return $this->jsonTrue($res);
    }

    public function insert_payroll_tunjangan(Request $request)
    {
        $input = $request->all();

        $id_grup_tunjangan = $input['id_grup_tunjangan'] ?? '';
        $hari_ketersediaan = $input['hari_ketersediaan'] ?? '';
        $maksimum_hari_terminasi = $input['maksimum_hari_terminasi'] ?? '';
        $acuan_tanggal_tunjangan = $input['acuan_tanggal_tunjangan'] ?? '';

        if ($id_grup_tunjangan === '' || $hari_ketersediaan === '' || $maksimum_hari_terminasi === '' || $acuan_tanggal_tunjangan === '') {
            $res['message'] = 'ID grup tunjangan, hari ketersediaan, maksimum hari terminasi, and acuan tanggal tunjangan are required!';
            return $this->jsonFalse($res);
        }

        $token = $request->bearerToken();
        $nik = $this->getNik($token);

        $model = new TunjanganModel();

        foreach ($input as $key => $value) {
            $model->{$key} = $value;
        }

        $model->created_at = Carbon::now()->format('Y-m-d H:i:s');
        $model->updated_at = Carbon::now()->format('Y-m-d H:i:s');
        $model->created_by = $nik;
        $model->updated_by = $nik;

        $model->save();

        $res['message'] = 'Tunjangan created successfully';
        return $this->jsonTrue($res);
    }

    public function update_payroll_tunjangan(Request $request)
    {
        $input = $request->all();

        $id = $input['id'] ?? '';

        if ($id === '') {
            $res['message'] = 'ID is required!';
            return $this->jsonFalse($res);
        }

        $token = $request->bearerToken();
        $nik = $this->getNik($token);

        $model = TunjanganModel::where('id', $id)->first();

        if (!$model) {
            $res['message'] = 'Tunjangan not found';
            return $this->jsonFalse($res);
        }

        foreach ($input as $key => $value) {
            $model->{$key} = $value;
        }

        $model->updated_by = $nik;
        $model->updated_at = Carbon::now()->format('Y-m-d H:i:s');

        $model->save();

        $res['message'] = 'Tunjangan updated successfully';
        return $this->jsonTrue($res);
    }

    public function insert_payroll_tunjangan_prestasi(Request $request)
    {
        $input = $request->all();

        $tahun = $input['tahun'] ?? '';

        if ($tahun === '') {
            $res['message'] = 'Tahun is required!';
            return $this->jsonFalse($res);
        }

        $token = $request->bearerToken();
        $nik = $this->getNik($token);

        $model = new TunjanganPrestasiModel();

        foreach ($input as $key => $value) {
            $model->{$key} = $value;
        }

        $model->january = $input['january'] ?? 0;
        $model->february = $input['february'] ?? 0;
        $model->march = $input['march'] ?? 0;
        $model->april = $input['april'] ?? 0;
        $model->may = $input['may'] ?? 0;
        $model->june = $input['june'] ?? 0;
        $model->july = $input['july'] ?? 0;
        $model->august = $input['august'] ?? 0;
        $model->september = $input['september'] ?? 0;
        $model->october = $input['october'] ?? 0;
        $model->november = $input['november'] ?? 0;
        $model->december = $input['december'] ?? 0;

        $model->created_at = Carbon::now()->format('Y-m-d H:i:s');
        $model->updated_at = Carbon::now()->format('Y-m-d H:i:s');
        $model->created_by = $nik;
        $model->updated_by = $nik;

        $model->save();

        $res['message'] = 'Tunjangan prestasi created successfully';
        return $this->jsonTrue($res);
    }

    public function update_payroll_tunjangan_prestasi(Request $request)
    {
        $input = $request->all();

        $id = $input['id'] ?? '';

        if ($id === '') {
            $res['message'] = 'ID is required!';
            return $this->jsonFalse($res);
        }

        $token = $request->bearerToken();
        $nik = $this->getNik($token);

        $model = TunjanganPrestasiModel::where('id', $id)->first();

        if (!$model) {
            $res['message'] = 'Tunjangan prestasi not found';
            return $this->jsonFalse($res);
        }

        foreach ($input as $key => $value) {
            $model->{$key} = $value;
        }

        $model->updated_by = $nik;
        $model->updated_at = Carbon::now()->format('Y-m-d H:i:s');

        $model->save();

        $res['message'] = 'Tunjangan prestasi updated successfully';
        return $this->jsonTrue($res);
    }

    public function insert_payroll_umr(Request $request)
    {
        $input = $request->all();

        $upah = $input['upah'] ?? '';
        $kode_kota = $input['kode_kota'] ?? '';
        $tanggal_efektif = $input['tanggal_efektif'] ?? '';

        if ($upah === '' || $kode_kota === '' || $tanggal_efektif === '') {
            $res['message'] = 'Upah, kode kota, and tanggal efektif are required!';
            return $this->jsonFalse($res);
        }

        $token = $request->bearerToken();
        $nik = $this->getNik($token);

        $tanggal_akhir = ($input['tanggal_akhir'] ?? '') === '' ? null : $input['tanggal_akhir'];

        if ($tanggal_akhir !== null && $tanggal_akhir < $tanggal_efektif) {
            $res['message'] = 'Tanggal akhir must be on or after tanggal efektif!';
            return $this->jsonFalse($res);
        }

        $model = new UMRModel();

        $model->upah = $upah;
        $model->kode_kota = $kode_kota;
        $model->tanggal_efektif = $tanggal_efektif;
        $model->tanggal_akhir = $tanggal_akhir;
        $model->aktif = $input['aktif'] ?? 1;
        $model->created_at = Carbon::now()->format('Y-m-d H:i:s');
        $model->updated_at = Carbon::now()->format('Y-m-d H:i:s');
        $model->created_by = $nik;
        $model->updated_by = $nik;

        $model->save();

        $res['message'] = 'UMR created successfully';
        return $this->jsonTrue($res);
    }

    public function update_payroll_umr(Request $request)
    {
        $input = $request->all();

        $id = $input['id'] ?? '';

        if ($id === '') {
            $res['message'] = 'ID is required!';
            return $this->jsonFalse($res);
        }

        $token = $request->bearerToken();
        $nik = $this->getNik($token);

        $model = UMRModel::where('id', $id)->first();

        if (!$model) {
            $res['message'] = 'UMR not found';
            return $this->jsonFalse($res);
        }

        ## Only UMR fields that are sent are changed, an empty tanggal_akhir means no end
        foreach (['upah', 'kode_kota', 'tanggal_efektif', 'tanggal_akhir'] as $key) {
            if (array_key_exists($key, $input)) {
                $model->{$key} = $key === 'tanggal_akhir' && $input[$key] === '' ? null : $input[$key];
            }
        }

        if ($model->tanggal_akhir !== null && $model->tanggal_akhir < $model->tanggal_efektif) {
            $res['message'] = 'Tanggal akhir must be on or after tanggal efektif!';
            return $this->jsonFalse($res);
        }

        $model->aktif = $input['aktif'] ?? 1;
        $model->updated_by = $nik;
        $model->updated_at = Carbon::now()->format('Y-m-d H:i:s');

        $model->save();

        $res['message'] = 'UMR updated successfully';
        return $this->jsonTrue($res);
    }
}
