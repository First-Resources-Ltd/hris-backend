<?php

namespace App\Recruitment\Models;

use App\Recruitment\Enums\ScreeningReviewStatus;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Table trn_candidate_screening_review in the talent_recruitment database: HR's Pass on screening, waiting for one of the PTK's
 * users (creator, approvers) to approve or reject it in MSS. The first decision wins (spec 2026-11-04-screening-user-approval).
 */
class TrnCandidateScreeningReviewModel extends ParentModel
{
	protected $fillable = ['kode_candidate', 'kode_talent_request', 'status', 'catatan_screening', 'released_at', 'manager_by', 'manager_at', 'manager_alasan',
		'diputuskan_by', 'diputuskan_at', 'alasan', 'created_by', 'updated_by'];

	protected $casts = [
		'status' => ScreeningReviewStatus::class,
		'diputuskan_at' => 'datetime:Y-m-d H:i:s',
		'released_at' => 'datetime:Y-m-d H:i:s',
		'manager_at' => 'datetime:Y-m-d H:i:s',
		'created_at' => 'datetime:Y-m-d H:i:s',
		'updated_at' => 'datetime:Y-m-d H:i:s',
	];

	public function __construct(array $attributes = [])
	{
		parent::__construct($attributes);
		$this->table = $this->talent_recruitment . 'trn_candidate_screening_review';
	}

	public function candidate(): BelongsTo
	{
		return $this->belongsTo(TrnCandidateModel::class, 'kode_candidate', 'kode');
	}

	public function reviewers(): HasMany
	{
		return $this->hasMany(TrnCandidateScreeningReviewerModel::class, 'id_review', 'id')->orderBy('id');
	}

	public function isPending(): bool
	{
		return $this->status === ScreeningReviewStatus::Pending;
	}

	/** Still open: waiting for the manager or for the users. */
	public function isOpen(): bool
	{
		return in_array($this->status, [ScreeningReviewStatus::WaitingManager, ScreeningReviewStatus::Pending], true);
	}

	public function hasReviewer(string $nik): bool
	{
		return $this->reviewers()->where('nik', $nik)->exists();
	}
}
