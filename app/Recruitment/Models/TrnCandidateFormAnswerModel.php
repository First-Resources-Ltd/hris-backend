<?php

namespace App\Recruitment\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Table trn_candidate_form_answer in the talent_recruitment database: a candidate's answer to one form field. baris = the row of a
 * repeatable section (0 otherwise), kolom = the column of a table section (current / expected), NULL otherwise. Bound answers are
 * also written to their system column; every answer is kept here.
 */
class TrnCandidateFormAnswerModel extends ParentModel
{
	protected $fillable = ['kode_candidate', 'kode_form', 'kode_field', 'baris', 'kolom', 'nilai', 'file_path', 'created_by', 'updated_by'];

	protected $casts = ['baris' => 'integer'];

	public function __construct(array $attributes = [])
	{
		parent::__construct($attributes);
		$this->table = $this->talent_recruitment . 'trn_candidate_form_answer';
	}

	public function field(): BelongsTo
	{
		return $this->belongsTo(MstRecruitmentFormFieldModel::class, 'kode_field', 'kode');
	}
}
