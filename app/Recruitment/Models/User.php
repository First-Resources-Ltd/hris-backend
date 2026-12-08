<?php

namespace App\Recruitment\Models;

class User extends ParentModel
{
	public function __construct()
	{
		parent::__construct();
		$this->table = $this->hr_mst . 'users';
	}
}
