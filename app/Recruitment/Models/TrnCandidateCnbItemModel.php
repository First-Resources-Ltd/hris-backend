<?php

namespace App\Recruitment\Models;

/**
 * Table trn_candidate_cnb_item in the talent_recruitment database: one line and side of a C&B form. kode_field is the template line
 * (App\Recruitment\Support\CnbFormDefinition), kode_komponen_gaji its payroll component, nama_komponen the line's name (the template label, or
 * the candidate's name for a repeatable "other" line).
 */
class TrnCandidateCnbItemModel extends ParentModel
{
	protected $fillable = [
		'id_candidate_cnb', 'kode_field', 'kode_komponen_gaji', 'nama_komponen', 'sisi', 'urutan', 'basis', 'jumlah', 'ya_tidak', 'hari', 'tenor_tahun', 'keterangan',
		'created_by', 'updated_by',
	];

	protected $casts = [
		'urutan' => 'integer',
		'jumlah' => 'decimal:2',
		'ya_tidak' => 'boolean',
		'hari' => 'integer',
		'tenor_tahun' => 'integer',
	];

	public function __construct(array $attributes = [])
	{
		parent::__construct($attributes);
		$this->table = $this->talent_recruitment . 'trn_candidate_cnb_item';
	}
}
