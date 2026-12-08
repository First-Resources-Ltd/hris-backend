<?php

namespace App\Recruitment\Models;

/**
 * Table trn_internal_equity in the talent_recruitment database: the Internal Equity of one candidate (UAT 2026-12-03, before a global
 * set), shown on every C&B proposal version of the candidate and on its C&B approval. An upload replaces the candidate's rows. A row is
 * one group and one figure (Min, Max, Median, 75%) with GP and TP, as uploaded; GP + TP is not stored.
 */
class TrnInternalEquityModel extends ParentModel
{
	public const UPDATED_AT = null;

	protected $fillable = ['kode_candidate', 'kelompok', 'keterangan', 'urutan', 'gp', 'tp', 'created_at', 'created_by'];

	protected $casts = ['urutan' => 'integer', 'gp' => 'float', 'tp' => 'float', 'created_at' => 'datetime:Y-m-d H:i:s'];

	public function __construct(array $attributes = [])
	{
		parent::__construct($attributes);
		$this->table = $this->talent_recruitment . 'trn_internal_equity';
	}
}
