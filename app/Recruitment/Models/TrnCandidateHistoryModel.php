<?php

namespace App\Recruitment\Models;

use App\Recruitment\Enums\CandidateAction;

/** Table trn_candidate_history in the talent_recruitment database: one entry of a candidate's timeline. Append-only. */
class TrnCandidateHistoryModel extends ParentModel
{
	public $timestamps = false;

	protected $fillable = ['kode_candidate', 'aksi', 'tahapan', 'dari', 'ke', 'pelaku_tipe', 'nik', 'kode_alasan', 'catatan', 'id_referensi', 'created_at'];

	protected $casts = [
		'aksi' => CandidateAction::class,
		'created_at' => 'datetime:Y-m-d H:i:s',
	];

	public function __construct(array $attributes = [])
	{
		parent::__construct($attributes);
		$this->table = $this->talent_recruitment . 'trn_candidate_history';
	}
}
