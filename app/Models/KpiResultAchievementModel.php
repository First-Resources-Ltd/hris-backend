<?php

namespace App\Models;

class KpiResultAchievementModel extends ParentModel
{
	public const MONTHS = [1 => 'january', 'february', 'march', 'april', 'may', 'june', 'july', 'august', 'september', 'october', 'november', 'december'];

	public function __construct(array $attributes = [])
	{
		parent::__construct($attributes);
		$this->table = $this->bsc . 'kpi_result_achievement';
	}
}
