<?php

namespace App\Models;

class TrnJobExperienceModel extends ParentModel
{
	protected $casts = [
		'id' => 'string',
	];

	public function __construct()
	{
		parent::__construct();
		$this->table = $this->hr_trn . 'trn_pengalaman_kerja';
	}
}
