<?php

namespace App\Recruitment\Models;

use Illuminate\Database\Eloquent\Casts\Attribute;

/** Table trn_candidate_job_experience in the talent_recruitment database. */
class TrnCandidateJobExperienceModel extends ParentModel
{
	protected $fillable = [
		'kode_candidate', 'nama_perusahaan', 'periode', 'tanggal_mulai', 'tanggal_selesai', 'lokasi_kerja', 'posisi_terakhir', 'posisi_dalam_struktur',
		'tanggung_jawab', 'alasan_keluar', 'created_by', 'updated_by',
	];

	public function __construct(array $attributes = [])
	{
		parent::__construct($attributes);
		$this->table = $this->talent_recruitment . 'trn_candidate_job_experience';
	}

	/** Sent and returned as YYYY-MM, stored as the first day of that month. */
	protected function tanggalMulai(): Attribute
	{
		return self::month();
	}

	/** As tanggal_mulai; null = still working there. */
	protected function tanggalSelesai(): Attribute
	{
		return self::month();
	}

	private static function month(): Attribute
	{
		return Attribute::make(
			get: fn(?string $value) => $value === null ? null : substr($value, 0, 7),
			set: fn(?string $value) => $value === null || $value === '' ? null : substr($value, 0, 7) . '-01',
		);
	}
}
