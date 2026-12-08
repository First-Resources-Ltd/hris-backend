<?php

namespace App\Recruitment\Models;

use App\Recruitment\Enums\AppliedCandidateStatus;
use App\Recruitment\Models\Concerns\GeneratesMonthlyKode;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

/** Table trn_applied_candidate in the talent_recruitment database. kode: ACAND + YYYYMM + 4-digit monthly counter. */
class TrnAppliedCandidateModel extends ParentModel
{
	use GeneratesMonthlyKode;

	public const KODE_PREFIX = 'ACAND';

	protected $primaryKey = 'kode';
	protected $keyType = 'string';
	public $incrementing = false;

	protected $fillable = [
		'kode', 'kode_talent_request', 'kode_sumber_kandidat', 'nama_depan', 'nama_belakang', 'no_hp', 'email', 'tanggal_lahir', 'kode_domisili',
		'is_fresh_graduate', 'pendidikan_terakhir', 'tahun_pengalaman', 'posisi_pengalaman', 'perusahaan_terakhir', 'kode_posisi', 'status', 'catatan_screening', 'kode_talent_pool', 'aktif', 'cv_url',
		'reviewed_at', 'reviewed_by',
		'rejected_at', 'rejected_by', 'kode_alasan_reject', 'catatan_reject',
		'created_by', 'updated_by',
	];

	protected $casts = [
		'tanggal_lahir' => 'date:Y-m-d',
		'is_fresh_graduate' => 'boolean',
		'tahun_pengalaman' => \App\Recruitment\Casts\YearsOfExperience::class,
		'aktif' => 'boolean',
		'status' => AppliedCandidateStatus::class,
		'reviewed_at' => 'datetime:Y-m-d H:i:s',
		'rejected_at' => 'datetime:Y-m-d H:i:s',
	];

	public function __construct(array $attributes = [])
	{
		parent::__construct($attributes);
		$this->table = $this->talent_recruitment . 'trn_applied_candidate';
	}

	/**
	 * Last position (UAT 2026-11-30): picked from hr_master.mst_posisi (kode_posisi) or typed under "Others" (posisi_pengalaman,
	 * kode_posisi null), like the major. A picked code also writes its name into posisi_pengalaman, so every screen that shows the
	 * typed position keeps working. "Others" = a text without a code.
	 */
	protected static function booted(): void
	{
		static::saving(function (self $applicant) {
			if ($applicant->isDirty('kode_posisi') && filled($applicant->kode_posisi)) {
				$nama = PosisiModel::whereKey($applicant->kode_posisi)->value('nama');
				if ($nama !== null) $applicant->posisi_pengalaman = mb_substr(trim($nama), 0, 100);
			}
		});
	}

	/** The candidate row HR created by picking this applicant, if any. */
	public function candidate(): HasOne
	{
		return $this->hasOne(TrnCandidateModel::class, 'kode_applied_candidate', 'kode');
	}

	public function provinsi(): BelongsTo
	{
		return $this->belongsTo(ProvinsiModel::class, 'kode_domisili', 'kode');
	}

	public function posisi(): BelongsTo
	{
		return $this->belongsTo(PosisiModel::class, 'kode_posisi', 'kode');
	}

	public function rejectedByBiodata(): BelongsTo
	{
		return $this->belongsTo(BiodataModel::class, 'rejected_by', 'nik');
	}

	public function alasanReject(): BelongsTo
	{
		return $this->belongsTo(MstAlasanModel::class, 'kode_alasan_reject', 'kode');
	}

		public function createdByBiodata(): BelongsTo
	{
		return $this->belongsTo(BiodataModel::class, 'created_by', 'nik');
	}

	public function updatedByBiodata(): BelongsTo
	{
		return $this->belongsTo(BiodataModel::class, 'updated_by', 'nik');
	}

	/**
	 * Marks applicants as read (reviewed_at, reviewed_by), or clears it ($reviewed false). Shared by every recruiter, so one
	 * recruiter's read spares the others. Marking keeps the first reader; returns the rows changed.
	 *
	 * @param list<string> $kodes
	 */
	public static function markReviewed(array $kodes, ?string $nik, bool $reviewed = true): int
	{
		if (!$kodes) return 0;

		return $reviewed
			? static::whereIn('kode', $kodes)->whereNull('reviewed_at')->update(['reviewed_at' => now(resolve('app_timezone')), 'reviewed_by' => $nik])
			: static::whereIn('kode', $kodes)->whereNotNull('reviewed_at')->update(['reviewed_at' => null, 'reviewed_by' => null]);
	}

	public function reviewedByBiodata(): BelongsTo
	{
		return $this->belongsTo(BiodataModel::class, 'reviewed_by', 'nik');
	}
}
