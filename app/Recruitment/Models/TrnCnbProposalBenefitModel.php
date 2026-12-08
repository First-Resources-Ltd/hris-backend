<?php

namespace App\Recruitment\Models;

/**
 * Table trn_cnb_proposal_benefit in the talent_recruitment database: a benefit row of a C&B proposal version, a benefit line of the
 * candidate's C&B form template (kode_field, urutan) or a free row payroll added (nama), filled as cnb_isian with an answer per side
 * {jumlah, ya_tidak, hari, tenor_tahun, keterangan}.
 */
class TrnCnbProposalBenefitModel extends ParentModel
{
	protected $fillable = [
		'id_cnb_proposal', 'kode_field', 'urutan', 'nama', 'cnb_isian', 'nilai_current', 'nilai_expected', 'nilai_proposal',
		'keterangan', 'created_by', 'updated_by',
	];

	protected $casts = ['urutan' => 'integer', 'nilai_current' => 'array', 'nilai_expected' => 'array', 'nilai_proposal' => 'array'];

	public function __construct(array $attributes = [])
	{
		parent::__construct($attributes);
		$this->table = $this->talent_recruitment . 'trn_cnb_proposal_benefit';
	}
}
