<?php

namespace App\Recruitment\Models;

/** Table trn_talent_request_history in the talent_recruitment database: one changed field of a PTK. Append-only. */
class TrnTalentRequestHistoryModel extends ParentModel
{
	public $timestamps = false;

	protected $fillable = ['kode_talent_request', 'kolom', 'dari', 'ke', 'nik', 'created_at'];

	public function __construct(array $attributes = [])
	{
		parent::__construct($attributes);
		$this->table = $this->talent_recruitment . 'trn_talent_request_history';
	}
}
