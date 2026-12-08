<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class TrnTalentDevelopmentTargetModel extends ParentModel
{
	protected $keyType = 'string';
	public $incrementing = false;

	public function __construct(array $attributes = [])
	{
		parent::__construct($attributes);
		$this->table = $this->talent_development . 'trn_talent_development_target';
	}

	public function talentDevelopment(): BelongsTo
	{
		return $this->belongsTo(TrnTalentDevelopmentModel::class, 'talent_development_id', 'id');
	}

	public function tdActuals(): HasMany
	{
		return $this->hasMany(TrnTalentDevelopmentActualModel::class, 'talent_development_target_id', 'id');
	}
}
