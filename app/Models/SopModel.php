<?php

namespace App\Models;

/** Daftar dokumen SOP (ess_master.mst_sop, see docs/api/sop.md). aktif = 0 means deleted. */
class SopModel extends ParentModel
{
	protected $primaryKey = 'kode';
	protected $keyType = 'string';
	public $incrementing = false;
	protected $fillable = ['kode', 'nama', 'file_url', 'aktif', 'created_at', 'updated_at', 'created_by', 'updated_by'];

	protected $casts = [
		'aktif' => 'integer',
	];

	public function __construct(array $attributes = [])
	{
		parent::__construct($attributes);
		$this->table = $this->ess_mst . 'mst_sop';
	}
}
