<?php

namespace App\Recruitment\Models;

use App\Recruitment\Enums\CandidateForm;
use App\Recruitment\Enums\RecruitmentStep;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Table trn_candidate_form in the talent_recruitment database: a form of a candidate's process and HR's last decision on it.
 * The form's status is worked out by TrnCandidateModel::formStatus(), never stored. kode_form = the form definition
 * (mst_recruitment_form); jenis_form is copied from it, NULL for a custom form.
 */
class TrnCandidateFormModel extends ParentModel
{
	public const CONFIRMED = 'confirmed';
	public const REJECTED = 'rejected';

	protected $fillable = [
		'kode_candidate', 'jenis_form', 'kode_form', 'tahapan', 'submitted_at', 'keputusan', 'keputusan_submitted_at', 'catatan',
		'reviewed_by', 'reviewed_at', 'created_by', 'updated_by',
	];

	protected $casts = [
		'jenis_form' => CandidateForm::class,
		'tahapan' => RecruitmentStep::class,
		'submitted_at' => 'datetime:Y-m-d H:i:s',
		'keputusan_submitted_at' => 'datetime:Y-m-d H:i:s',
		'reviewed_at' => 'datetime:Y-m-d H:i:s',
	];

	public function __construct(array $attributes = [])
	{
		parent::__construct($attributes);
		$this->table = $this->talent_recruitment . 'trn_candidate_form';
	}

	public function form(): BelongsTo
	{
		return $this->belongsTo(MstRecruitmentFormModel::class, 'kode_form', 'kode');
	}

	public function candidate(): BelongsTo
	{
		return $this->belongsTo(TrnCandidateModel::class, 'kode_candidate', 'kode');
	}
}
