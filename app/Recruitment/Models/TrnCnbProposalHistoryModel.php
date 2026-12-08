<?php

namespace App\Recruitment\Models;

/** Table trn_cnb_proposal_history in the talent_recruitment database: one step of a C&B proposal's approval (kirim, setujui, minta_revisi). */
class TrnCnbProposalHistoryModel extends ParentModel
{
	public const UPDATED_AT = null;

	protected $fillable = ['id_cnb_proposal', 'aksi', 'catatan', 'nik', 'created_at'];

	protected $casts = ['created_at' => 'datetime:Y-m-d H:i:s'];

	public function __construct(array $attributes = [])
	{
		parent::__construct($attributes);
		$this->table = $this->talent_recruitment . 'trn_cnb_proposal_history';
	}
}
