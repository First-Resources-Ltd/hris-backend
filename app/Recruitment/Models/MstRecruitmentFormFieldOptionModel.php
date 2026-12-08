<?php

namespace App\Recruitment\Models;

use App\Recruitment\Models\Concerns\GeneratesSequentialKode;

/** Table mst_recruitment_form_field_option in the talent_recruitment database: a manual option of a choice field. kode: RFO + counter. */
class MstRecruitmentFormFieldOptionModel extends ParentModel
{
	use GeneratesSequentialKode;

	public const KODE_PREFIX = 'RFO';

	protected $primaryKey = 'kode';
	protected $keyType = 'string';
	public $incrementing = false;

	protected $fillable = ['kode', 'kode_field', 'nilai', 'label', 'urutan', 'created_by', 'updated_by'];

	protected $casts = ['urutan' => 'integer'];

	public function __construct(array $attributes = [])
	{
		parent::__construct($attributes);
		$this->table = $this->talent_recruitment . 'mst_recruitment_form_field_option';
	}
}
