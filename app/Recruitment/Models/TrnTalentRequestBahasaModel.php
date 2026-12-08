<?php

namespace App\Recruitment\Models;

/** Table trn_talent_request_bahasa: the languages a PTK asks for, with the written and spoken level. */
class TrnTalentRequestBahasaModel extends ParentModel
{
	protected $fillable = ['kode_talent_request', 'bahasa', 'level_tertulis', 'level_lisan', 'created_by', 'updated_by'];

	public function __construct(array $attributes = [])
	{
		parent::__construct($attributes);
		$this->table = $this->talent_recruitment . 'trn_talent_request_bahasa';
	}
}
