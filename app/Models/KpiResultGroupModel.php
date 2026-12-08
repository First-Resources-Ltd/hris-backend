<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\HasMany;

class KpiResultGroupModel extends ParentModel
{
	public function __construct(array $attributes = [])
	{
		parent::__construct($attributes);
		$this->table = $this->bsc . 'kpi_result_group';
	}

	public function sub_groups(): HasMany
	{
		return $this->hasMany(KpiResultSubGroupModel::class, 'result_group_id', 'id')->orderBy('no_urut');
	}
}
