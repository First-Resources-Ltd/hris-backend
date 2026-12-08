<?php

namespace App\Recruitment\Models;

/**
 * Table trn_psikotes_retest_request in the talent_recruitment database (UAT 2026-11-30): the recruiter's request for a psikotes
 * retest, with notes, waiting for the Recruitment Asst. Manager / Manager. Approving it creates the attempt and invites the candidate.
 */
class TrnPsikotesRetestRequestModel extends ParentModel
{
	public const PENDING = 'pending';
	public const APPROVED = 'approved';
	public const REJECTED = 'rejected';
	public const CANCELLED = 'cancelled';

	protected $fillable = ['kode_candidate', 'kode_talent_request', 'tests', 'tanggal_awal', 'tanggal_akhir', 'catatan', 'status',
		'requested_by', 'decided_by', 'decided_at', 'decided_catatan', 'id_sesi'];

	protected $casts = [
		'tests' => 'array',
		'tanggal_awal' => 'datetime:Y-m-d H:i:s',
		'tanggal_akhir' => 'datetime:Y-m-d H:i:s',
		'decided_at' => 'datetime:Y-m-d H:i:s',
		'created_at' => 'datetime:Y-m-d H:i:s',
		'updated_at' => 'datetime:Y-m-d H:i:s',
	];

	public function __construct(array $attributes = [])
	{
		parent::__construct($attributes);
		$this->table = $this->talent_recruitment . 'trn_psikotes_retest_request';
	}

	/** The candidate's pending request, or null. */
	public static function pendingFor(string $kodeCandidate): ?self
	{
		return self::where('kode_candidate', $kodeCandidate)->where('status', self::PENDING)->orderByDesc('id')->first();
	}

	/** As HRIS shows it, with the names of the requester and the manager. */
	public function present(): array
	{
		$names = \App\Recruitment\Support\ScreeningReview::names([$this->requested_by, $this->decided_by]);

		return [
			'id' => $this->id,
			'status' => $this->status,
			'tests' => $this->tests,
			'tanggal_awal' => $this->tanggal_awal?->format('Y-m-d H:i:s'),
			'tanggal_akhir' => $this->tanggal_akhir?->format('Y-m-d H:i:s'),
			'catatan' => $this->catatan,
			'requested_by' => $this->requested_by,
			'requested_by_nama' => $names[$this->requested_by] ?? null,
			'requested_at' => $this->created_at?->format('Y-m-d H:i:s'),
			'decided_by' => $this->decided_by,
			'decided_by_nama' => $this->decided_by ? ($names[$this->decided_by] ?? null) : null,
			'decided_at' => $this->decided_at?->format('Y-m-d H:i:s'),
			'decided_catatan' => $this->decided_catatan,
		];
	}
}
