<?php

namespace App\Recruitment\Models;

use App\Recruitment\Enums\AlasanKategori;

/**
 * Table mst_alasan in the talent_recruitment database: the reasons picked across the recruitment process (fail a step, withdraw,
 * release, candidate pool, cancel a PTK or onboarding, the offering's bad paths). wajib_catatan: the notes are required with it
 * ("Lainnya", see ApiRequest::reasonNoteRule()).
 */
class MstAlasanModel extends ParentModel
{
	protected $primaryKey = 'kode';
	protected $keyType = 'string';
	public $incrementing = false;

	protected $fillable = ['kode', 'nama', 'kategori', 'wajib_catatan', 'aktif', 'created_by', 'updated_by'];

	protected $casts = [
		'kategori' => AlasanKategori::class,
		'wajib_catatan' => 'boolean',
		'aktif' => 'boolean',
	];

	public function __construct(array $attributes = [])
	{
		parent::__construct($attributes);
		$this->table = $this->talent_recruitment . 'mst_alasan';
	}
}
