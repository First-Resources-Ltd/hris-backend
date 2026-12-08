<?php

namespace App\Recruitment\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Table trn_candidate_psikotes in the talent_recruitment database: the psikotes attempt a candidate's Psychotest step uses: one made
 * for this candidate, or (digunakan_ulang) the email's latest attempt from another PTK / batch the recruiter chose to use.
 * id_sesi_sebelumnya: the attempt used before, for cancelling a retest that has no answers yet.
 */
class TrnCandidatePsikotesModel extends ParentModel
{
	protected $primaryKey = 'kode_candidate';
	public $incrementing = false;
	protected $keyType = 'string';

	protected $fillable = ['kode_candidate', 'id_sesi', 'id_sesi_sebelumnya', 'digunakan_ulang', 'created_by', 'updated_by'];

	protected $casts = ['digunakan_ulang' => 'boolean'];

	public function __construct(array $attributes = [])
	{
		parent::__construct($attributes);
		$this->table = $this->talent_recruitment . 'trn_candidate_psikotes';
	}

	public function sesi(): BelongsTo
	{
		return $this->belongsTo(PsikotesSesiModel::class, 'id_sesi', 'id');
	}
}
