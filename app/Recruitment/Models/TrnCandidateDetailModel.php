<?php

namespace App\Recruitment\Models;

use App\Recruitment\Enums\EducationLevel;
use App\Recruitment\Enums\Gender;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Table trn_candidate_detail in the talent_recruitment database: psychotest-step details, one row per candidate.
 * tempat_lahir / kode_institusi_pendidikan / kode_jurusan_pendidikan are HRIS master codes; *_lainnya is the text typed under
 * "Others" when the value is not in the master (one of the pair is filled, see CandidateDetailRequest::OTHERS). HRIS needs the
 * code, so HR picks one for the text before the onboarding transfer.
 */
class TrnCandidateDetailModel extends ParentModel
{
	protected $primaryKey = 'kode_candidate';
	protected $keyType = 'string';
	public $incrementing = false;

	protected $fillable = [
		'kode_candidate',
		'jenis_kelamin', 'kewarganegaraan', 'tempat_lahir', 'tempat_lahir_lainnya', 'tanggal_lahir', 'kode_status_pernikahan', 'kode_agama',
		'alamat_saat_ini', 'alamat_ktp_sama', 'alamat_ktp', 'no_identitas',
		// the address parts (CandidateAddress): kecamatan, kota, provinsi, kode pos, negara of each address
		'kode_kecamatan_saat_ini', 'kecamatan_saat_ini_lainnya', 'kode_kota_saat_ini', 'kota_saat_ini_lainnya', 'kode_provinsi_saat_ini', 'provinsi_saat_ini_lainnya', 'kode_pos_saat_ini', 'kode_negara_saat_ini',
		'kode_kecamatan_ktp', 'kecamatan_ktp_lainnya', 'kode_kota_ktp', 'kota_ktp_lainnya', 'kode_provinsi_ktp', 'provinsi_ktp_lainnya', 'kode_pos_ktp', 'kode_negara_ktp', 'media_sosial', 'tinggi_badan', 'berat_badan',
		'jenjang', 'kode_institusi_pendidikan', 'institusi_pendidikan_lainnya', 'kode_jurusan_pendidikan', 'jurusan_pendidikan_lainnya', 'fakultas', 'pendidikan_tertinggi', 'tahun_mulai', 'tahun_selesai', 'ipk',
		'gaji_saat_ini', 'gaji_diharapkan',
		'pernah_melamar', 'keterangan_pernah_melamar', 'punya_usaha_sampingan', 'keterangan_usaha_sampingan',
		// F.2 when yes: the business in parts (keterangan_usaha_sampingan is the old one-line answer, no longer asked)
		'jenis_usaha', 'lokasi_usaha', 'skala_usaha', 'peran_usaha', 'peran_usaha_lainnya',
		'punya_kerabat_di_perusahaan', 'nama_kerabat', 'kode_hubungan_kerabat',
		'darurat_nama', 'darurat_kode_hubungan', 'darurat_no_hp', 'darurat_alamat',
		'created_by', 'updated_by',
	];

	/** Each address in one line (CandidateAddress::full), for the screens. */
	protected $appends = ['alamat_saat_ini_lengkap', 'alamat_ktp_lengkap'];

	protected $casts = [
		'jenis_kelamin' => Gender::class,
		'jenjang' => EducationLevel::class,
		'tanggal_lahir' => 'date:Y-m-d',
		'tinggi_badan' => 'decimal:1',
		'berat_badan' => 'decimal:1',
		'ipk' => 'decimal:2',
		'gaji_saat_ini' => 'decimal:2',
		'gaji_diharapkan' => 'decimal:2',
		'alamat_ktp_sama' => 'boolean',
		'pendidikan_tertinggi' => 'boolean',
		'pernah_melamar' => 'boolean',
		'punya_usaha_sampingan' => 'boolean',
		'punya_kerabat_di_perusahaan' => 'boolean',
	];

	public function __construct(array $attributes = [])
	{
		parent::__construct($attributes);
		$this->table = $this->talent_recruitment . 'trn_candidate_detail';
	}

	protected static function booted(): void
	{
		// the KTP address is the current one: nothing of its own is kept (HRIS copies the current address)
		static::saving(function (self $detail) {
			// F.2: no business = no details; the typed role only with "lainnya"
			if ($detail->punya_usaha_sampingan === false) {
				foreach (['keterangan_usaha_sampingan', 'jenis_usaha', 'lokasi_usaha', 'skala_usaha', 'peran_usaha', 'peran_usaha_lainnya'] as $field) $detail->{$field} = null;
			} elseif ($detail->peran_usaha !== 'lainnya') {
				$detail->peran_usaha_lainnya = null;
			}
			if ($detail->alamat_ktp_sama === true) {
				foreach (\App\Recruitment\Support\CandidateAddress::fields('ktp') as $field) $detail->{$field} = null;
			}
		});
	}

	public function getAlamatSaatIniLengkapAttribute(): ?string
	{
		return \App\Recruitment\Support\CandidateAddress::full($this, 'saat_ini');
	}

	public function getAlamatKtpLengkapAttribute(): ?string
	{
		return \App\Recruitment\Support\CandidateAddress::full($this, 'ktp');
	}

	public function candidate(): BelongsTo
	{
		return $this->belongsTo(TrnCandidateModel::class, 'kode_candidate', 'kode');
	}
}
