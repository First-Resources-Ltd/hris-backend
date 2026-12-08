<?php

namespace App\Recruitment\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Table trn_candidate_reference in the talent_recruitment database. */
class TrnCandidateReferenceModel extends ParentModel
{
	protected $fillable = ['kode_candidate', 'nama', 'kode_hubungan', 'no_hp', 'perusahaan', 'created_by', 'updated_by'];

	public function __construct(array $attributes = [])
	{
		parent::__construct($attributes);
		$this->table = $this->talent_recruitment . 'trn_candidate_reference';
	}

	public function hubungan(): BelongsTo
	{
		return $this->belongsTo(MstHubunganModel::class, 'kode_hubungan', 'kode');
	}
}
