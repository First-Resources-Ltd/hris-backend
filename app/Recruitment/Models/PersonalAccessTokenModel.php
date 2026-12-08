<?php

namespace App\Recruitment\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class PersonalAccessTokenModel extends ParentModel
{
	public function __construct()
	{
		parent::__construct();
		$this->table = $this->hr_mst . 'personal_access_token';
	}
}
