<?php

namespace App\Recruitment\Models;

/** Table mst_hubungan in the talent_recruitment database: relationship types (Ayah, Ibu, Suami, ...). */
class MstHubunganModel extends ParentModel
{
	protected $primaryKey = 'kode';
	protected $keyType = 'string';
	public $incrementing = false;

	protected $fillable = ['kode', 'nama', 'aktif', 'created_by', 'updated_by'];

	protected $casts = [
		'aktif' => 'boolean',
	];

	public function __construct(array $attributes = [])
	{
		parent::__construct($attributes);
		$this->table = $this->talent_recruitment . 'mst_hubungan';
	}
}
