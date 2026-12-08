<?php

namespace App\Recruitment\Models;

use App\Recruitment\Enums\RecruitmentCostType;
use App\Recruitment\Enums\RecruitmentStep;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Table trn_candidate_cost in the talent_recruitment database: one recruitment cost item of a candidate, with its amount. */
class TrnCandidateCostModel extends ParentModel
{
	protected $fillable = ['kode_candidate', 'kode_recruitment_cost', 'tahapan', 'tipe', 'jumlah', 'created_by', 'updated_by'];

	protected $casts = [
		'tahapan' => RecruitmentStep::class,
		'tipe' => RecruitmentCostType::class,
		'jumlah' => 'float',
	];

	public function __construct(array $attributes = [])
	{
		parent::__construct($attributes);
		$this->table = $this->talent_recruitment . 'trn_candidate_cost';
	}

	public function item(): BelongsTo
	{
		return $this->belongsTo(MstRecruitmentCostModel::class, 'kode_recruitment_cost', 'kode');
	}
}
