<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class TrnTalentDevelopmentActualModel extends ParentModel
{
	protected $keyType = 'string';
	public $incrementing = false;

	public function __construct(array $attributes = [])
	{
		parent::__construct($attributes);
		$this->table = $this->talent_development . 'trn_talent_development_actual';
	}

	public function created_nik(): BelongsTo
	{
		return $this->belongsTo(BiodataModel::class, 'created_by', 'nik');
	}

	public function tdActualReviews(): HasMany
	{
		return $this->hasMany(TrnTalentDevelopmentActualReviewModel::class, 'talent_development_actual_id', 'id');
	}

	public function tdActualFiles(): HasMany
	{
		return $this->hasMany(TrnTalentDevelopmentActualFileModel::class, 'talent_development_actual_id', 'id');
	}

	public function tdTargets(): BelongsTo
	{
		return $this->belongsTo(TrnTalentDevelopmentTargetModel::class, 'talent_development_target_id', 'id');
	}
}
