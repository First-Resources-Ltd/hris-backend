<?php

namespace App\Recruitment\Models;

/** Table mst_mcu_template_item in the talent_recruitment database: one examination of an MCU template, in order. */
class MstMcuTemplateItemModel extends ParentModel
{
	public $timestamps = false;

	protected $fillable = ['id_template', 'urutan', 'nama', 'usia_di_atas'];

	protected $casts = [
		'urutan' => 'integer',
		'usia_di_atas' => 'integer',
	];

	public function __construct(array $attributes = [])
	{
		parent::__construct($attributes);
		$this->table = $this->talent_recruitment . 'mst_mcu_template_item';
	}

	/** Whether a candidate of this age gets the examination (null age = only the items for everyone). */
	public function appliesTo(?int $age): bool
	{
		return $this->usia_di_atas === null || ($age !== null && $age > $this->usia_di_atas);
	}
}
