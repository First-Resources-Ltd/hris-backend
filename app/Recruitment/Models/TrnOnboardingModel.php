<?php

namespace App\Recruitment\Models;

use App\Recruitment\Enums\OnboardingStatus;
use App\Recruitment\Support\CnbFormDefinition;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Table trn_onboarding in the talent_recruitment database: one onboarding attempt of a candidate whose offer was signed.
 * C&B checks the join date and presses Posting (the NIK is fixed); HR issues the PKWT/PKWTT letter.
 */
class TrnOnboardingModel extends ParentModel
{
	protected $fillable = [
		'kode_candidate', 'id_offering', 'status', 'tanggal_bergabung', 'nik', 'posted_at', 'kode_alasan', 'catatan', 'closed_at',
		'nomor_surat', 'tanggal_surat', 'revisi_surat', 'hris_draft_id', 'transferred_at', 'created_by', 'updated_by',
		'kode_tipe_karyawan', 'durasi_kontrak_bulan', 'kode_posisi', 'kode_tingkat_jabatan', 'kode_perusahaan', 'kode_lokasi', 'nik_atasan',
		'masa_percobaan_bulan', 'tanggal_mulai', 'spt_process', 'spt13', 'spt18', 'cost_submitted_at', 'cost_submitted_by',
	];

	/** The terms of employment typed on an onboarding that has no offering (also what PATCH and POST accept). */
	public const TERMS = ['kode_tipe_karyawan', 'durasi_kontrak_bulan', 'kode_posisi', 'kode_tingkat_jabatan', 'kode_perusahaan', 'kode_lokasi', 'nik_atasan', 'masa_percobaan_bulan'];

	/**
	 * What payroll types for the HRIS draft (stage 3), with or without an offering, until the onboarding is sent to HRIS: the start
	 * date (null = the join date, never before it) and the last SPT income (all three or none).
	 */
	public const PAYROLL = ['tanggal_mulai', 'spt_process', 'spt13', 'spt18'];

	/** The last SPT income fields: all three filled, or none. */
	public const SPT = ['spt_process', 'spt13', 'spt18'];

	protected $casts = [
		'status' => OnboardingStatus::class,
		'tanggal_bergabung' => 'date:Y-m-d',
		'tanggal_mulai' => 'date:Y-m-d',
		'spt_process' => 'date:Y-m-d',
		'spt13' => 'decimal:2',
		'spt18' => 'decimal:2',
		'masa_percobaan_bulan' => 'integer',
		'tanggal_surat' => 'date:Y-m-d',
		'revisi_surat' => 'integer',
		'posted_at' => 'datetime:Y-m-d H:i:s',
		'closed_at' => 'datetime:Y-m-d H:i:s',
		'transferred_at' => 'datetime:Y-m-d H:i:s',
		'cost_submitted_at' => 'datetime:Y-m-d H:i:s',
	];

	public function __construct(array $attributes = [])
	{
		parent::__construct($attributes);
		$this->table = $this->talent_recruitment . 'trn_onboarding';
	}

	/**
	 * The terms the letter, Posting and the HRIS transfer read: the offer's latest proposal when the onboarding follows an
	 * offering, else the columns typed on the onboarding itself. Both have the same property names.
	 */
	public function terms(): object
	{
		if ($this->id_offering !== null) {
			return $this->offering->latestProposal() ?? (object) array_fill_keys(self::TERMS, null);
		}

		return (object) $this->only(self::TERMS);
	}

	/**
	 * The two money lines of the PKWT/PKWTT letter: basic salary and Tunjangan Prestasi, monthly. An offer made from a C&B
	 * proposal keeps its salary as the proposal's lines (I01 / I31, side `proposal`), not on the offer version, so they are read
	 * from there; an older offer or typed terms fall back to the version's columns (typed terms carry none).
	 *
	 * @return array{gaji_pokok: ?float, tunjangan_prestasi: ?float}
	 */
	public function letterPay(): array
	{
		$terms = $this->terms();
		$pay = ['gaji_pokok' => $terms->gaji_pokok ?? null, 'tunjangan_prestasi' => $terms->tunjangan_prestasi ?? null];
		$cnb = $terms instanceof TrnOfferingProposalModel ? $terms->cnbProposal : null;
		if ($cnb === null) return $pay;

		$lines = $cnb->items()->where('sisi', 'proposal')->where('periode', 'bulanan')->whereNull('peran')
			->whereIn('kode_komponen_gaji', [CnbFormDefinition::BASIC_SALARY_CODE, CnbFormDefinition::PERFORMANCE_ALLOWANCE_CODE])
			->pluck('jumlah', 'kode_komponen_gaji');

		return [
			'gaji_pokok' => isset($lines[CnbFormDefinition::BASIC_SALARY_CODE]) ? (float) $lines[CnbFormDefinition::BASIC_SALARY_CODE] : $pay['gaji_pokok'],
			'tunjangan_prestasi' => isset($lines[CnbFormDefinition::PERFORMANCE_ALLOWANCE_CODE]) ? (float) $lines[CnbFormDefinition::PERFORMANCE_ALLOWANCE_CODE] : $pay['tunjangan_prestasi'],
		];
	}

	/** The employee's start date (HRIS tanggal_awal): the one payroll typed, else the join date. */
	public function startDate(): ?Carbon
	{
		return $this->tanggal_mulai ?? $this->tanggal_bergabung;
	}

	public function isDraft(): bool
	{
		return $this->status === OnboardingStatus::Draft;
	}

	/** Permanent (PMN) and probation (PRB) employees get a PKWTT; every other employee type is a PKWT (the user's call, 2026-11-26). */
	public static function isFixedTerm(string $kodeTipeKaryawan): bool
	{
		return !in_array($kodeTipeKaryawan, ['PMN', 'PRB'], true);
	}

	/** Last day of a PKWT: the start date plus the contract months, minus a day. Null for a PKWTT or when something is missing. */
	public static function contractEnd(?Carbon $start, ?string $kodeTipeKaryawan, ?int $months): ?Carbon
	{
		if (!$start || !$kodeTipeKaryawan || !$months || !self::isFixedTerm($kodeTipeKaryawan)) return null;

		return $start->copy()->addMonthsNoOverflow($months)->subDay();
	}

	public function candidate(): BelongsTo
	{
		return $this->belongsTo(TrnCandidateModel::class, 'kode_candidate', 'kode');
	}

	public function offering(): BelongsTo
	{
		return $this->belongsTo(TrnOfferingModel::class, 'id_offering', 'id');
	}

	public function alasan(): BelongsTo
	{
		return $this->belongsTo(MstAlasanModel::class, 'kode_alasan', 'kode')->select(['kode', 'nama']);
	}
}
