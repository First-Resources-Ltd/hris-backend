<?php

namespace App\Recruitment\Models;

/** Table mst_sumber_kandidat in the talent_recruitment database: where HR found a candidate outside the job portal (LinkedIn, JobStreet, ...). */
class MstSumberKandidatModel extends ParentModel
{
	protected $primaryKey = 'kode';
	protected $keyType = 'string';
	public $incrementing = false;

	protected $fillable = ['kode', 'nama', 'tampil_di_portal', 'urutan', 'aktif', 'created_by', 'updated_by'];

	protected $casts = [
		'aktif' => 'boolean',
		'tampil_di_portal' => 'boolean',
		'urutan' => 'integer',
	];

	public function __construct(array $attributes = [])
	{
		parent::__construct($attributes);
		$this->table = $this->talent_recruitment . 'mst_sumber_kandidat';
	}
}
