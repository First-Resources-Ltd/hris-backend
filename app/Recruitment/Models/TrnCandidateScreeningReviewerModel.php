<?php

namespace App\Recruitment\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Table trn_candidate_screening_reviewer in the talent_recruitment database: who may decide a screening review, picked by the
 * recruitment manager in the Shortlist (UAT 2026-12-01). peran requester = the PTK creator (also when they are one of its
 * approvers), approver = a PTK approver, user = any other employee. The first of them to decide decides; `level` is kept for
 * older reviews only.
 */
class TrnCandidateScreeningReviewerModel extends ParentModel
{
	public const REQUESTER = 'requester';
	public const APPROVER = 'approver';
	public const USER = 'user';

	public $timestamps = false;

	protected $fillable = ['id_review', 'nik', 'peran', 'level', 'keputusan', 'diputuskan_at', 'created_at'];

	protected $casts = ['level' => 'integer', 'diputuskan_at' => 'datetime:Y-m-d H:i:s', 'created_at' => 'datetime:Y-m-d H:i:s'];

	/** How HRIS and MSS name the person: PTK creator, PTK approver or user (no approval levels since UAT 2026-12-01). */
	public function levelLabel(): string
	{
		return match ($this->peran) {
			self::REQUESTER => 'PTK creator',
			self::APPROVER => 'PTK approver',
			default => 'User',
		};
	}

	public function __construct(array $attributes = [])
	{
		parent::__construct($attributes);
		$this->table = $this->talent_recruitment . 'trn_candidate_screening_reviewer';
	}

	public function review(): BelongsTo
	{
		return $this->belongsTo(TrnCandidateScreeningReviewModel::class, 'id_review', 'id');
	}
}
