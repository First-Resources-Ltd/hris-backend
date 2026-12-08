<?php

namespace App\Recruitment\Models;

/**
 * Table trn_candidate_cnb_payslip in the talent_recruitment database: one of the candidate's pay slips. Since UAT 2026-11-30 the
 * form has two slots, `urutan` 1 = the latest month and 2 = the month before, both required unless a fresh graduate; a row
 * without a slot is an older upload (listed, not counted).
 */
class TrnCandidateCnbPayslipModel extends ParentModel
{
	/** The slots: 1 = the latest month, 2 = the month before. */
	public const SLOTS = [1, 2];

	protected $fillable = ['id_candidate_cnb', 'urutan', 'file_url', 'file_nama_file', 'file_uploaded_at', 'created_by', 'updated_by'];

	protected $hidden = ['file_url'];

	protected $casts = [
		'file_uploaded_at' => 'datetime:Y-m-d H:i:s',
	];

	public function __construct(array $attributes = [])
	{
		parent::__construct($attributes);
		$this->table = $this->talent_recruitment . 'trn_candidate_cnb_payslip';
	}
}
