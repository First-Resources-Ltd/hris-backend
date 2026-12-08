<?php

namespace App\Models;

class PaPointModel extends ParentModel
{
	protected $keyType = 'string';

	public $incrementing = false;

	public function __construct()
	{
		parent::__construct();
		$this->table = $this->bsc . 'pa_point';
	}
}
