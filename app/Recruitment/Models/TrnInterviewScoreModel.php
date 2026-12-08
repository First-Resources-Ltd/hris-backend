<?php

namespace App\Recruitment\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Table trn_interview_score in the talent_recruitment database: one row per interviewer per chosen criterion. */
class TrnInterviewScoreModel extends ParentModel
{
	protected $fillable = ['kode_interview', 'nik', 'kode_kriteria', 'skor', 'bobot', 'catatan', 'created_by', 'updated_by'];

	/** The weight is set on the template only: interviewers never see it. */
	protected $hidden = ['bobot'];

	protected $casts = [
		'skor' => 'integer',
		'bobot' => 'float',
	];

	public function __construct(array $attributes = [])
	{
		parent::__construct($attributes);
		$this->table = $this->talent_recruitment . 'trn_interview_score';
	}

	public function interviewer(): ?TrnInterviewInterviewerModel
	{
		return TrnInterviewInterviewerModel::where('kode_interview', $this->kode_interview)->where('nik', $this->nik)->first();
	}

	public function kriteria(): BelongsTo
	{
		return $this->belongsTo(MstInterviewKriteriaModel::class, 'kode_kriteria', 'id');
	}
}
