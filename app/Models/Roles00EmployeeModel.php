<?php

namespace App\Models;

class Roles00EmployeeModel extends ParentModel
{
	public function __construct()
	{
		parent::__construct();
		$this->table = $this->informance . 'roles_00_employees_all';
	}
}
