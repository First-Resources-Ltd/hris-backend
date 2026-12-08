<?php

namespace App\Recruitment\Models;

use App\Recruitment\Enums\RecruitmentCostType;
use App\Recruitment\Enums\RecruitmentStep;
use App\Recruitment\Models\Concerns\GeneratesSequentialKode;

/**
 * Table mst_recruitment_cost in the talent_recruitment database: the recruitment cost items. The user sets the type the report
 * groups by, whether the item is required (blocks Pass of its step) and the step where it is typed.
 */
class MstRecruitmentCostModel extends ParentModel
{
	use GeneratesSequentialKode;

	public const KODE_PREFIX = 'RCO';

	protected $primaryKey = 'kode';
	protected $keyType = 'string';
	public $incrementing = false;

	protected $fillable = ['kode', 'nama', 'tipe', 'is_wajib', 'input_proses', 'aktif', 'created_by', 'updated_by'];

	protected $casts = [
		'tipe' => RecruitmentCostType::class,
		'is_wajib' => 'boolean',
		'input_proses' => RecruitmentStep::class,
		'aktif' => 'boolean',
	];

	public function __construct(array $attributes = [])
	{
		parent::__construct($attributes);
		$this->table = $this->talent_recruitment . 'mst_recruitment_cost';
	}
}
