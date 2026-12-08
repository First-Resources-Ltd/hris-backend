<?php

namespace App\Recruitment\Models;

/**
 * Table trn_offering_proposal_allowance in the talent_recruitment database: an "Other Allowance" of a version.
 * jenis negosiasi = the letter's item 12 (negotiated), mapping = A.5 (by grade, location or status).
 */
class TrnOfferingProposalAllowanceModel extends ParentModel
{
	protected $fillable = ['id_offering_proposal', 'jenis', 'nama', 'jumlah', 'created_by', 'updated_by'];

	protected $casts = [
		'jumlah' => 'decimal:2',
	];

	public function __construct(array $attributes = [])
	{
		parent::__construct($attributes);
		$this->table = $this->talent_recruitment . 'trn_offering_proposal_allowance';
	}
}
