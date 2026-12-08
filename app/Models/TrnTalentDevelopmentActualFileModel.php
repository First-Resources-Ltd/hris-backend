<?php

namespace App\Models;

class TrnTalentDevelopmentActualFileModel extends ParentModel
{
	protected $fillable = [
		'talent_development_actual_id',
		'file_path'
	];

	public function __construct(array $attributes = [])
	{
		parent::__construct($attributes);
		$this->table = $this->talent_development . 'trn_talent_development_actual_file';
	}
}
