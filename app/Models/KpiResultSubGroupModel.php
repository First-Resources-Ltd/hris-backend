<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One KPI indicator inside a kpi_result_group, with its year-to-date totals. */
class KpiResultSubGroupModel extends ParentModel
{
	public function __construct(array $attributes = [])
	{
		parent::__construct($attributes);
		$this->table = $this->bsc . 'kpi_result_sub_group';
	}

	/** Achievement per month (january..december columns). */
	public function achievement(): BelongsTo
	{
		return $this->belongsTo(KpiResultAchievementModel::class, 'id_achievement', 'id');
	}
}
