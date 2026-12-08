<?php

namespace App\Recruitment\Models;

/** Table mst_provinsi in the hr_master database (reference data, managed elsewhere). */
class ProvinsiModel extends ParentModel
{
	protected $primaryKey = 'kode';
	protected $keyType = 'string';
	public $incrementing = false;
	public $timestamps = false;

	public function __construct(array $attributes = [])
	{
		parent::__construct($attributes);
		$this->table = $this->hr_mst . 'mst_provinsi';
	}
}
