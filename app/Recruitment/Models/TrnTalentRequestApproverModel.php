<?php

namespace App\Recruitment\Models;

/** Table trn_talent_request_approver: who may approve a PTK, a snapshot taken when the PTK is created. */
class TrnTalentRequestApproverModel extends ParentModel
{
	protected $fillable = ['kode_talent_request', 'nik', 'id_struktur_organisasi_detail', 'approved_at', 'created_by', 'updated_by'];

	public function __construct(array $attributes = [])
	{
		parent::__construct($attributes);
		$this->table = $this->talent_recruitment . 'trn_talent_request_approver';
	}
}
