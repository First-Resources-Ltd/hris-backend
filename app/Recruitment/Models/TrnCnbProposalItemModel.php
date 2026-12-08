<?php

namespace App\Recruitment\Models;

/** Table trn_cnb_proposal_item in the talent_recruitment database: one payroll component on one side (current / proposal) of a C&B proposal version. */
class TrnCnbProposalItemModel extends ParentModel
{
	protected $fillable = ['id_cnb_proposal', 'kode_komponen_gaji', 'sisi', 'periode', 'peran', 'basis', 'jumlah', 'created_by', 'updated_by'];

	protected $casts = ['jumlah' => 'float'];

	public function __construct(array $attributes = [])
	{
		parent::__construct($attributes);
		$this->table = $this->talent_recruitment . 'trn_cnb_proposal_item';
	}
}
