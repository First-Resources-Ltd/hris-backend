<?php

namespace App\Recruitment\Models;

/** Table mst_recruitment_sla in the talent_recruitment database: the PTK lead time (working days) per hr_master location. */
class MstRecruitmentSlaModel extends ParentModel
{
	/** For a location without a row: the OF... locations 29 days, the others 13 (the seed's rule). */
	public static function defaultFor(string $lokasi): int
	{
		return str_starts_with($lokasi, 'OF') ? 29 : 13;
	}

	protected $fillable = ['lokasi', 'lead_time_ptk', 'created_by', 'updated_by'];

	protected $casts = ['lead_time_ptk' => 'integer'];

	public function __construct(array $attributes = [])
	{
		parent::__construct($attributes);
		$this->table = $this->talent_recruitment . 'mst_recruitment_sla';
	}
}
