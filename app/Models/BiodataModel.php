<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class BiodataModel extends ParentModel
{

    protected $primaryKey = "nik";
    public $incrementing = false;
    protected $keyType = 'string';

    public function __construct()
    {
        parent::__construct();
        $this->table = $this->hr_mst . 'mst_biodata';
    }

    public function kota_tempat_lahir(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo('App\Models\KotaModel', 'tempat_lahir', 'kode');
    }

    public function status_pernikahan(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo('App\Models\StatusPernikahanModel', 'kode_status_pernikahan', 'kode');
    }

    public function agama(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo('App\Models\AgamaModel', 'kode_agama', 'kode');
    }

    public function etnis(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo('App\Models\EtnisModel', 'kode_etnis', 'kode');
    }

    public function negara(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo('App\Models\NegaraModel', 'kewarganegaraan', 'kode');
    }

    public function riwayat_detail_perusahaan_first(): \Illuminate\Database\Eloquent\Relations\HasOne
    {
        return $this->hasOne('App\Models\TrnRiwayatDetailPerusahaanModel', 'nik', 'nik')->oldestOfMany();
    }

    public function riwayat_detail_perusahaan_one(): \Illuminate\Database\Eloquent\Relations\HasOne
    {
        return $this->hasOne('App\Models\TrnRiwayatDetailPerusahaanModel', 'nik', 'nik');
    }

    public function riwayat_detail_perusahaan_all(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany('App\Models\TrnRiwayatDetailPerusahaanModel', 'nik', 'nik');
    }

    public function riwayat_posisi_first(): \Illuminate\Database\Eloquent\Relations\HasOne
    {
        return $this->hasOne('App\Models\TrnRiwayatPosisiModel', 'nik', 'nik')->oldestOfMany();
    }

    public function riwayat_posisi_one(): \Illuminate\Database\Eloquent\Relations\HasOne
    {
        return $this->hasOne('App\Models\TrnRiwayatPosisiModel', 'nik', 'nik');
    }

    public function riwayat_tingkat_jabatan_first(): \Illuminate\Database\Eloquent\Relations\HasOne
    {
        return $this->hasOne('App\Models\TrnRiwayatTingkatJabatanModel', 'nik', 'nik')->oldestOfMany();
    }

    public function riwayat_tingkat_jabatan_one(): \Illuminate\Database\Eloquent\Relations\HasOne
    {
        return $this->hasOne('App\Models\TrnRiwayatTingkatJabatanModel', 'nik', 'nik');
    }

    public function riwayat_tipe_karyawan_first(): \Illuminate\Database\Eloquent\Relations\HasOne
    {
        return $this->hasOne('App\Models\TrnRiwayatTipeKaryawanModel', 'nik', 'nik')->oldestOfMany();
    }

    public function riwayat_tipe_karyawan_one(): \Illuminate\Database\Eloquent\Relations\HasOne
    {
        return $this->hasOne('App\Models\TrnRiwayatTipeKaryawanModel', 'nik', 'nik');
    }

    public function riwayat_detail_perusahaan(): \Illuminate\Database\Eloquent\Relations\HasOne
    {
        return $this->hasOne('App\Models\TrnRiwayatDetailPerusahaanModel', 'nik', 'nik')->latestOfMany();
    }

    public function riwayat_posisi(): \Illuminate\Database\Eloquent\Relations\HasOne
    {
        return $this->hasOne('App\Models\TrnRiwayatPosisiModel', 'nik', 'nik')->latestOfMany();
    }

    public function riwayat_tingkat_jabatan(): \Illuminate\Database\Eloquent\Relations\HasOne
    {
        return $this->hasOne('App\Models\TrnRiwayatTingkatJabatanModel', 'nik', 'nik')->latestOfMany();
    }

    public function riwayat_tipe_karyawan(): \Illuminate\Database\Eloquent\Relations\HasOne
    {
        return $this->hasOne('App\Models\TrnRiwayatTipeKaryawanModel', 'nik', 'nik')->latestOfMany();
    }

    public function keluarga(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany('App\Models\TrnKeluargaModel', 'nik', 'nik');
    }

    public function trn_pelanggaran(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany('App\Models\TrnPelanggaranModel', 'nik', 'nik');
    }

    public function trn_pelanggaran_one(): \Illuminate\Database\Eloquent\Relations\HasOne
    {
        return $this->hasOne('App\Models\TrnPelanggaranModel', 'nik', 'nik');
    }

    public function pinjaman(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany('App\Models\TrnPinjamanModel', 'nik', 'nik');
    }

    public function pph_status(): \Illuminate\Database\Eloquent\Relations\HasOne
    {
        return $this->hasOne('\App\Models\TrnPPHStatusModel', 'nik', 'nik');
    }

    public function pph_status_last(): \Illuminate\Database\Eloquent\Relations\HasOne
    {
        return $this->hasOne('\App\Models\TrnPPHStatusModel', 'nik', 'nik')->latestOfMany();
    }

    public function trn_ptkp(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany('App\Models\TrnPTKPModel', 'nik', 'nik');
    }

    public function trn_ptkp_one(): \Illuminate\Database\Eloquent\Relations\HasOne
    {
        return $this->hasOne('App\Models\TrnPTKPModel', 'nik', 'nik');
    }

    public function trn_template_gaji(): \Illuminate\Database\Eloquent\Relations\HasOne
    {
        return $this->hasOne('\App\Models\TrnTemplateGajiModel', 'nik', 'nik');
    }

    public function trn_template_gaji_last_month(): \Illuminate\Database\Eloquent\Relations\HasOne
    {
        return $this->hasOne('\App\Models\TrnTemplateGajiModel', 'nik', 'nik');
    }

    public function trn_template_gaji_last(): \Illuminate\Database\Eloquent\Relations\HasOne
    {
        return $this->hasOne('\App\Models\TrnTemplateGajiModel', 'nik', 'nik');
    }

    public function trn_penyesuaian_gaji(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany('\App\Models\TrnPenyesuaianGajiModel', 'nik', 'nik');
    }

    public function trn_pinjaman(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany('\App\Models\TrnPinjamanModel', 'nik', 'nik');
    }

    public function trn_bpjs_kes(): \Illuminate\Database\Eloquent\Relations\HasOne
    {
        return $this->hasOne('App\Models\TrnBPJSKesModel', 'nik', 'nik')->latestOfMany();
    }

    ## Without latestOfMany, so the caller filters by date and orders it (the first row after ordering is the one loaded)
    public function trn_bpjs_kes_one(): \Illuminate\Database\Eloquent\Relations\HasOne
    {
        return $this->hasOne(TrnBPJSKesModel::class, 'nik', 'nik');
    }

    public function trn_npp_bpjs_kes(): \Illuminate\Database\Eloquent\Relations\HasOne
    {
        return $this->hasOne('App\Models\TrnNPPBPJSKesModel', 'nik', 'nik')->latestOfMany();
    }

    public function trn_npp_bpjs_kes_one(): \Illuminate\Database\Eloquent\Relations\HasOne
    {
        return $this->hasOne('App\Models\TrnNPPBPJSKesModel', 'nik', 'nik');
    }

    public function trn_npp_bpjs_kes_all(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany('App\Models\TrnNPPBPJSKesModel', 'nik', 'nik')->latestOfMany();
    }

    public function trn_bpjs_tk(): \Illuminate\Database\Eloquent\Relations\HasOne
    {
        return $this->hasOne('App\Models\TrnBPJSTKModel', 'nik', 'nik')->latestOfMany();
    }

    ## Without latestOfMany, so the caller filters by date and orders it (the first row after ordering is the one loaded)
    public function trn_bpjs_tk_one(): \Illuminate\Database\Eloquent\Relations\HasOne
    {
        return $this->hasOne(TrnBPJSTKModel::class, 'nik', 'nik');
    }

    public function trn_npp_bpjs_tk(): \Illuminate\Database\Eloquent\Relations\HasOne
    {
        return $this->hasOne('App\Models\TrnNPPBPJSTKModel', 'nik', 'nik')->latestOfMany();
    }

    public function trn_npp_bpjs_tk_one(): \Illuminate\Database\Eloquent\Relations\HasOne
    {
        return $this->hasOne('App\Models\TrnNPPBPJSTKModel', 'nik', 'nik');
    }

    public function trn_npp_bpjs_tk_all(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany('App\Models\TrnNPPBPJSTKModel', 'nik', 'nik')->latestOfMany();
    }

    public function trn_tunjangan(): \Illuminate\Database\Eloquent\Relations\HasOne
    {
        return $this->hasOne('App\Models\TrnTunjanganModel', 'nik', 'nik');
    }

    public function trn_gaji_final(): \Illuminate\Database\Eloquent\Relations\HasOne
    {
        return $this->hasOne('App\Models\TrnGajiFinalModel', 'nik', 'nik');
    }

    public function trn_gaji_final_rapel(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany('App\Models\TrnGajiFinalModel', 'nik', 'nik');
    }

    public function trn_gaji_final_pph(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany('App\Models\TrnGajiFinalModel', 'nik', 'nik');
    }

    public function trn_last_spt(): \Illuminate\Database\Eloquent\Relations\HasOne
    {
        return $this->hasOne('App\Models\TrnLastSPTModel', 'nik', 'nik')->latestOfMany();
    }

    public function trn_template_pph(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany('App\Models\TrnPPHTemplateModel', 'nik', 'nik');
    }

    public function trn_template_pph_last(): \Illuminate\Database\Eloquent\Relations\HasOne
    {
        return $this->hasOne('App\Models\TrnPPHTemplateModel', 'nik', 'nik')->latestOfMany();
    }

    public function trn_jadwal_gaji(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany('App\Models\TrnJadwalGajiModel', 'nik', 'nik');
    }

    public function trn_terminasi(): \Illuminate\Database\Eloquent\Relations\HasOne
    {
        return $this->hasOne('App\Models\TrnTerminasiModel', 'nik', 'nik')->latestOfMany();
    }

    public function trn_pcn(): \Illuminate\Database\Eloquent\Relations\HasOne
    {
        return $this->hasOne("App\Models\TrnPCNModel", "nik", "nik");
    }

    public function trn_kpp(): \Illuminate\Database\Eloquent\Relations\HasOne
    {
        return $this->hasOne("App\Models\TrnKPPModel", "nik", "nik");
    }

    public function trn_kpp_all(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany("App\Models\TrnKPPModel", "nik", "nik");
    }

    public function trn_kpp_last(): \Illuminate\Database\Eloquent\Relations\HasOne
    {
        return $this->hasOne("App\Models\TrnKPPModel", "nik", "nik")->latestOfMany();
    }

    public function trn_ktp(): \Illuminate\Database\Eloquent\Relations\HasOne
    {
        return $this->hasOne("App\Models\TrnKartuTandaPengenalModel", "nik", "nik");
    }

    ## Same table as trn_ktp; the caller filters tipe_kartu = 'Paspor' when eager loading
    public function trn_paspor(): \Illuminate\Database\Eloquent\Relations\HasOne
    {
        return $this->hasOne("App\Models\TrnKartuTandaPengenalModel", "nik", "nik");
    }

    public function trn_bank_karyawan(): \Illuminate\Database\Eloquent\Relations\HasOne
    {
        return $this->hasOne("App\Models\TrnBankKaryawanModel", "nik", "nik");
    }

    public function trn_cnb_diary(): HasMany
    {
        return $this->hasMany(TrnCNBDiaryModel::class, 'nik', 'nik');
    }
}
