<?php

namespace App\Recruitment\Models;

use App\Recruitment\Enums\RecruitmentStep;
use App\Recruitment\Models\Concerns\GeneratesSequentialKode;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Table mst_recruitment_template_step in the talent_recruitment database: a step of a template, in stage urutan. kode: RTS + counter. */
class MstRecruitmentTemplateStepModel extends ParentModel
{
	use GeneratesSequentialKode;

	public const KODE_PREFIX = 'RTS';

	protected $primaryKey = 'kode';
	protected $keyType = 'string';
	public $incrementing = false;

	protected $fillable = ['kode', 'kode_template', 'urutan', 'tahapan', 'created_by', 'updated_by'];

	protected $casts = [
		'urutan' => 'integer',
		'tahapan' => RecruitmentStep::class,
	];

	public function __construct(array $attributes = [])
	{
		parent::__construct($attributes);
		$this->table = $this->talent_recruitment . 'mst_recruitment_template_step';
	}

	public function template(): BelongsTo
	{
		return $this->belongsTo(MstRecruitmentTemplateModel::class, 'kode_template', 'kode');
	}

	public function forms(): HasMany
	{
		return $this->hasMany(MstRecruitmentTemplateStepFormModel::class, 'kode_template_step', 'kode');
	}
}
