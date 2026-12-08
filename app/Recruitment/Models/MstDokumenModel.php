<?php

namespace App\Recruitment\Models;

use App\Recruitment\Enums\DocumentSyarat;

/** Table mst_dokumen in the talent_recruitment database: document types HR can ask a candidate for (KTP, KK, ...). */
class MstDokumenModel extends ParentModel
{
	protected $primaryKey = 'kode';
	protected $keyType = 'string';
	public $incrementing = false;

	protected $fillable = ['kode', 'nama', 'deskripsi', 'syarat', 'aktif', 'created_by', 'updated_by'];

	protected $casts = [
		'syarat' => DocumentSyarat::class,
		'aktif' => 'boolean',
	];

	public function __construct(array $attributes = [])
	{
		parent::__construct($attributes);
		$this->table = $this->talent_recruitment . 'mst_dokumen';
	}
}
