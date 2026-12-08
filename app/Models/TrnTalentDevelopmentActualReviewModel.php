<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TrnTalentDevelopmentActualReviewModel extends ParentModel
{
	public function __construct(array $attributes = [])
	{
		parent::__construct($attributes);
		$this->table = $this->talent_development . 'trn_talent_development_actual_review';
	}

	public function tdActual(): BelongsTo
	{
		return $this->belongsTo(TrnTalentDevelopmentActualModel::class, 'talent_development_actual_id', 'id');
	}

	public function created_nik(): BelongsTo
	{
		return $this->belongsTo(BiodataModel::class, 'created_by', 'nik');
	}

	public function updated_nik(): BelongsTo
	{
		return $this->belongsTo(BiodataModel::class, 'updated_by', 'nik');
	}
}
