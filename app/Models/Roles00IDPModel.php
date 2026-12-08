<?php

namespace App\Models;

class Roles00IDPModel extends ParentModel
{
	public function __construct()
	{
		parent::__construct();
		$this->table = $this->informance . 'roles_00_idp_all';
	}
}
