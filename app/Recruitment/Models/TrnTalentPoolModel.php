<?php

namespace App\Recruitment\Models;

use App\Recruitment\Models\Concerns\GeneratesMonthlyKode;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * Table trn_talent_pool in the talent_recruitment database: one row per released or blacklisted candidate.
 * id: TP + YYYYMM + 4-digit monthly counter.
 * Blacklisted means blacklisted_at is not null. The blacklist follows the person: the same email, or the same
 * KTP number + birth date (both must be known). Blacklisting and un-blacklisting apply to every row that matches the row
 * they start from, one hop and not transitively (see ofPerson()).
 */
class TrnTalentPoolModel extends ParentModel
{
	use GeneratesMonthlyKode;

	public const KODE_PREFIX = 'TP';

	protected $keyType = 'string';
	public $incrementing = false;

	protected $fillable = [
		'id', 'nama_jabatan_ptk', 'nama_organisasi_ptk', 'talent_request_id', 'nama', 'email', 'no_hp',
		'no_identitas', 'tanggal_lahir', 'catatan',
		// the profile a manual entry is typed with, as on the career site (UAT 2026-11-30)
		'nama_depan', 'nama_belakang', 'kode_domisili', 'kode_sumber_kandidat', 'pendidikan_terakhir', 'is_fresh_graduate',
		'tahun_pengalaman', 'kode_posisi', 'posisi_pengalaman', 'perusahaan_terakhir', 'cv_url',
		'is_manual_input', 'active', 'kode_alasan', 'blacklisted_at', 'blacklisted_by', 'created_by', 'updated_by',
	];

	protected $casts = [
		'is_manual_input' => 'boolean',
		'is_fresh_graduate' => 'boolean',
		'tahun_pengalaman' => \App\Recruitment\Casts\YearsOfExperience::class,
		'active' => 'boolean',
		'tanggal_lahir' => 'date:Y-m-d',
		'blacklisted_at' => 'datetime:Y-m-d H:i:s',
	];

	public function __construct(array $attributes = [])
	{
		parent::__construct($attributes);
		$this->table = $this->talent_recruitment . 'trn_talent_pool';
	}

	/** A picked last position (kode_posisi) also writes its name into posisi_pengalaman, as on the applicant row. */
	protected static function booted(): void
	{
		static::saving(function (self $row) {
			if ($row->isDirty('kode_posisi') && filled($row->kode_posisi)) {
				$nama = PosisiModel::whereKey($row->kode_posisi)->value('nama');
				if ($nama !== null) $row->posisi_pengalaman = mb_substr(trim($nama), 0, 100);
			}
		});
	}

	public static function normaliseEmail(string $email): string
	{
		return strtolower(trim($email));
	}

	/** A KTP number cleaned for comparing: letters and digits only, upper case; null when nothing is left. */
	public static function normaliseIdentity(?string $noIdentitas): ?string
	{
		$clean = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', (string) $noIdentitas));

		return $clean === '' ? null : $clean;
	}

	/**
	 * True when an active row with this email (any case) already exists for this PTK. A row without a PTK is never a
	 * duplicate: a person can be in the pool without one, and blacklisted rows count like any other. An inactive row
	 * (the applicant was moved back to Shortlisted) does not count.
	 */
	public static function existsForPtk(string $email, ?string $talentRequestId): bool
	{
		if ($talentRequestId === null || $talentRequestId === '') return false;

		return static::query()
			->where('email', static::normaliseEmail($email))
			->where('talent_request_id', $talentRequestId)
			->where('active', true)
			->exists();
	}

	/**
	 * The rows of the same person as an email and/or a (KTP number, birth date) pair. The pair only counts when both
	 * parts are given; a KTP number alone never matches. Without an email or a full pair nothing matches.
	 */
	public static function ofPerson(?string $email, ?string $noIdentitas = null, ?string $tanggalLahir = null): Builder
	{
		$email = $email === null || trim($email) === '' ? null : static::normaliseEmail($email);
		$noIdentitas = static::normaliseIdentity($noIdentitas);
		$hasPair = $noIdentitas !== null && $tanggalLahir !== null;

		return static::query()->where(function ($q) use ($email, $noIdentitas, $tanggalLahir, $hasPair) {
			$q->whereRaw('1 = 0');
			if ($email !== null) $q->orWhere('email', $email);
			if ($hasPair) $q->orWhere(fn($q) => $q->where('no_identitas', $noIdentitas)->where('tanggal_lahir', $tanggalLahir));
		});
	}

	/**
	 * True when a blacklisted row carries this KTP number + birth date (both are needed). The rows of $exceptEmail are
	 * ignored: a candidate's own pool row does not count against their own details.
	 */
	public static function pairIsBlacklisted(?string $noIdentitas, ?string $tanggalLahir, ?string $exceptEmail = null): bool
	{
		if (static::normaliseIdentity($noIdentitas) === null || $tanggalLahir === null || $tanggalLahir === '') return false;

		return static::ofPerson(null, $noIdentitas, $tanggalLahir)
			->whereNotNull('blacklisted_at')
			->when($exceptEmail !== null, fn($q) => $q->where('email', '!=', static::normaliseEmail($exceptEmail)))
			->exists();
	}

	/** The row that put this person on the blacklist, if any; a new row for the person inherits from it. */
	public static function blacklistOf(?string $email, ?string $noIdentitas = null, ?string $tanggalLahir = null): ?self
	{
		return static::ofPerson($email, $noIdentitas, $tanggalLahir)
			->whereNotNull('blacklisted_at')
			->orderBy('blacklisted_at')
			->first();
	}

	/**
	 * Create a pool row with a generated id. If the person (email, or KTP number + birth date) is already blacklisted,
	 * the new row is inserted blacklisted too, with blacklisted_by copied from the original blacklist.
	 */
	public static function createForEmail(array $attributes): self
	{
		$attributes['email'] = static::normaliseEmail($attributes['email']);
		$attributes['no_identitas'] = static::normaliseIdentity($attributes['no_identitas'] ?? null);

		$existing = static::blacklistOf($attributes['email'], $attributes['no_identitas'], $attributes['tanggal_lahir'] ?? null);
		if ($existing) {
			$attributes['blacklisted_at'] = now(resolve('app_timezone'));
			$attributes['blacklisted_by'] = $existing->blacklisted_by;
		}

		return static::createWithKode($attributes);
	}

	/**
	 * Blacklist every row of this person (same email, or same KTP number + birth date) that is not blacklisted yet.
	 * One hop: only rows matching the given email/pair, not rows that match those rows. Returns the rows changed.
	 */
	public static function blacklistPerson(?string $email, ?string $nik, ?string $noIdentitas = null, ?string $tanggalLahir = null): int
	{
		return static::ofPerson($email, $noIdentitas, $tanggalLahir)
			->whereNull('blacklisted_at')
			->update(['blacklisted_at' => now(resolve('app_timezone')), 'blacklisted_by' => $nik, 'updated_by' => $nik]);
	}

	/** Clear the blacklist on every row of this person; the history is not kept. Returns the rows changed. */
	public static function unblacklistPerson(?string $email, ?string $nik, ?string $noIdentitas = null, ?string $tanggalLahir = null): int
	{
		return static::ofPerson($email, $noIdentitas, $tanggalLahir)
			->whereNotNull('blacklisted_at')
			->update(['blacklisted_at' => null, 'blacklisted_by' => null, 'updated_by' => $nik]);
	}

	/** The applicant saved to this row from Shortlisted (POST /applied-candidates/{kode}/to-pool); none for manual or released rows. */
	public function applicant(): HasOne
	{
		return $this->hasOne(TrnAppliedCandidateModel::class, 'kode_talent_pool', 'id');
	}

	public function alasan(): BelongsTo
	{
		return $this->belongsTo(MstAlasanModel::class, 'kode_alasan', 'kode');
	}

	public function blacklistedByBiodata(): BelongsTo
	{
		return $this->belongsTo(BiodataModel::class, 'blacklisted_by', 'nik');
	}

	public function createdByBiodata(): BelongsTo
	{
		return $this->belongsTo(BiodataModel::class, 'created_by', 'nik');
	}

	public function updatedByBiodata(): BelongsTo
	{
		return $this->belongsTo(BiodataModel::class, 'updated_by', 'nik');
	}
}
