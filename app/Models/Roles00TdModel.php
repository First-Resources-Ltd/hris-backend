<?php

namespace App\Models;

class Roles00TdModel extends ParentModel
{
	public function __construct()
	{
		parent::__construct();
		$this->table = $this->informance . 'roles_00_td_all';
	}
}
