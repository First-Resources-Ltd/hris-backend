<?php

namespace App\Recruitment\Models;

/** Table trn_candidate_training in the talent_recruitment database. */
class TrnCandidateTrainingModel extends ParentModel
{
	protected $fillable = ['kode_candidate', 'subjek', 'penyelenggara', 'durasi', 'periode', 'created_by', 'updated_by'];

	public function __construct(array $attributes = [])
	{
		parent::__construct($attributes);
		$this->table = $this->talent_recruitment . 'trn_candidate_training';
	}
}
