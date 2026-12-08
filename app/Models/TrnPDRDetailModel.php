<?php

namespace App\Models;

class TrnPDRDetailModel extends ParentModel
{
	protected $casts = [
		'id' => 'string',
	];

	protected $hidden = [
		'created_at',
		'updated_at'
	];

	public function __construct()
	{
		parent::__construct();
		$this->table = $this->talent_development . 'trn_pdr_detail';
	}
}
