<?php

namespace App\Models;

class TrnPenilaianModel extends ParentModel
{
	public function __construct(array $attributes = [])
	{
		parent::__construct($attributes);
		// No replacement table in the talent_development schema yet, so this still reads the old table
		$this->table = $this->talent_acquisition . 'talent_development_nilai';
	}
}
