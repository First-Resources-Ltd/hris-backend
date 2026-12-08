<?php

namespace App\Recruitment\Models;

use App\Recruitment\Enums\CandidateForm;
use App\Recruitment\Models\Concerns\GeneratesSequentialKode;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Table mst_recruitment_template_step_form in the talent_recruitment database: a form the candidate fills in at a template step.
 * kode_form = the form of the template's form set; jenis_form is copied from it (NULL = custom form). kode: RTF + counter.
 */
class MstRecruitmentTemplateStepFormModel extends ParentModel
{
	use GeneratesSequentialKode;

	public const KODE_PREFIX = 'RTF';

	protected $primaryKey = 'kode';
	protected $keyType = 'string';
	public $incrementing = false;

	protected $fillable = ['kode', 'kode_template', 'kode_template_step', 'jenis_form', 'kode_form', 'created_by', 'updated_by'];

	protected $casts = [
		'jenis_form' => CandidateForm::class,
	];

	public function __construct(array $attributes = [])
	{
		parent::__construct($attributes);
		$this->table = $this->talent_recruitment . 'mst_recruitment_template_step_form';
	}

	public function form(): BelongsTo
	{
		return $this->belongsTo(MstRecruitmentFormModel::class, 'kode_form', 'kode');
	}

	public function step(): BelongsTo
	{
		return $this->belongsTo(MstRecruitmentTemplateStepModel::class, 'kode_template_step', 'kode');
	}
}
