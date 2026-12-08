<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\HasMany;

/** Monthly KPI result of one person (bsc). point = sum of indicator weight * rating, rating 0-4. */
class KpiResultModel extends ParentModel
{
	public const MAX_RATING = 4;

	public function __construct(array $attributes = [])
	{
		parent::__construct($attributes);
		$this->table = $this->bsc . 'kpi_result';
	}

	public function groups(): HasMany
	{
		return $this->hasMany(KpiResultGroupModel::class, 'result_id', 'id')->orderBy('no_urut');
	}
}
