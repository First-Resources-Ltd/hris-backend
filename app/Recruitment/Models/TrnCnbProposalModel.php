<?php

namespace App\Recruitment\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Table trn_cnb_proposal in the talent_recruitment database: one version of the C&B proposal (payroll's proposal for a candidate).
 * A candidate has many rows (spec 2026-11-12-cnb-proposal-versions-design.md); a row is never overwritten once an offer letter version
 * that was submitted to VP HR points at it (locked), payroll duplicates it instead. hasil is everything the calculation produced,
 * written at save time: the finished sheet, the CURRENT and PROPOSAL values, the formulas and names. dihitung_at null = not calculated.
 */
class TrnCnbProposalModel extends ParentModel
{
	/** The choices payroll must make before a calculation is possible. */
	public const CHOICES = ['kode_template_gaji', 'kode_bpjs_tk', 'kode_bpjs_kes', 'kode_tipe_ptkp'];

	protected $fillable = [
		'kode_candidate', 'versi', 'kode_template_gaji', 'kode_bpjs_tk', 'kode_bpjs_kes', 'kode_tipe_ptkp', 'kode_tingkat_jabatan', 'tanggal_berlaku', 'current_rumus', 'hasil',
		'dihitung_at', 'id_sumber', 'status', 'submitted_at', 'submitted_by', 'catatan_kirim', 'decided_at', 'decided_by', 'catatan_keputusan',
		'jawaban_kandidat', 'jawaban_at', 'jawaban_by', 'catatan_jawaban',
		'created_by', 'updated_by',
	];

	/** Approval statuses: a submitted (waiting for VP HR) or approved version cannot be edited. */
	public const STATUS_DRAFT = 'draft';
	public const STATUS_SUBMITTED = 'submitted';
	public const STATUS_APPROVED = 'approved';
	public const STATUS_REVISION = 'revision_requested';

	/** The candidate's answer to the approved version, taken by payroll by phone. */
	public const JAWABAN_SETUJU = 'setuju';
	public const JAWABAN_NEGO = 'nego';
	public const JAWABAN_TOLAK = 'tolak';

	protected $casts = [
		'versi' => 'integer',
		'tanggal_berlaku' => 'date:Y-m-d',
		'hasil' => 'array',
		'dihitung_at' => 'datetime:Y-m-d H:i:s',
		'submitted_at' => 'datetime:Y-m-d H:i:s',
		'decided_at' => 'datetime:Y-m-d H:i:s',
		'jawaban_at' => 'datetime:Y-m-d H:i:s',
	];

	public function __construct(array $attributes = [])
	{
		parent::__construct($attributes);
		$this->table = $this->talent_recruitment . 'trn_cnb_proposal';
	}

	public function candidate(): BelongsTo
	{
		return $this->belongsTo(TrnCandidateModel::class, 'kode_candidate', 'kode');
	}

	public function items(): HasMany
	{
		return $this->hasMany(TrnCnbProposalItemModel::class, 'id_cnb_proposal', 'id');
	}

	public function benefits(): HasMany
	{
		return $this->hasMany(TrnCnbProposalBenefitModel::class, 'id_cnb_proposal', 'id');
	}

	/** The offer letter versions submitted with this version (set by their submit). */
	public function offeringProposals(): HasMany
	{
		return $this->hasMany(TrnOfferingProposalModel::class, 'id_cnb_proposal', 'id');
	}

	/** The approval steps, oldest first. */
	public function history(): HasMany
	{
		return $this->hasMany(TrnCnbProposalHistoryModel::class, 'id_cnb_proposal', 'id')->orderBy('id');
	}

	/**
	 * Locked = sent to VP HR (waiting or approved) or any offer letter version points at it: it can no longer be edited, only
	 * duplicated (a version waiting for VP HR not even that).
	 */
	public function isLocked(): bool
	{
		return in_array($this->status, [self::STATUS_SUBMITTED, self::STATUS_APPROVED], true) || $this->offeringProposals()->exists();
	}

	/** The candidate's version waiting for VP HR, or null. */
	public static function waitingOf(string $kodeCandidate): ?self
	{
		return static::query()->where('kode_candidate', $kodeCandidate)->where('status', self::STATUS_SUBMITTED)->first();
	}

	/** The candidate's newest version, or null. */
	public static function latestOf(string $kodeCandidate): ?self
	{
		return static::query()->where('kode_candidate', $kodeCandidate)->orderByDesc('versi')->first();
	}

	/**
	 * The next version number of a candidate. Call it inside the same DB transaction that inserts the row: the candidate's row is locked
	 * until the commit, so two payroll users saving at once are served one after the other and never get the same number (the unique key
	 * on kode_candidate + versi is the backstop).
	 */
	public static function nextVersion(string $kodeCandidate): int
	{
		TrnCandidateModel::query()->where('kode', $kodeCandidate)->lockForUpdate()->first();

		return (int) static::query()->where('kode_candidate', $kodeCandidate)->max('versi') + 1;
	}

	/** What is still missing before a calculation exists: the effective date, the choices, and a snapshot. The names are what submit lists. */
	public function missing(): array
	{
		$missing = [];
		foreach (['tanggal_berlaku', ...self::CHOICES] as $field) {
			if (!$this->$field) $missing[] = $field;
		}
		if (!$this->dihitung_at) $missing[] = 'dihitung_at';

		return $missing;
	}
}
