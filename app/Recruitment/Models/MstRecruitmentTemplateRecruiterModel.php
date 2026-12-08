<?php

namespace App\Recruitment\Models;

use App\Recruitment\Models\Concerns\GeneratesSequentialKode;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Table mst_recruitment_template_recruiter in the talent_recruitment database: a recruiter (nik) uses this template for the PTKs
 * assigned to them. One template per recruiter. kode: RTR + counter.
 */
class MstRecruitmentTemplateRecruiterModel extends ParentModel
{
	use GeneratesSequentialKode;

	public const KODE_PREFIX = 'RTR';

	protected $primaryKey = 'kode';
	protected $keyType = 'string';
	public $incrementing = false;

	protected $fillable = ['kode', 'kode_template', 'nik', 'created_by', 'updated_by'];

	public function __construct(array $attributes = [])
	{
		parent::__construct($attributes);
		$this->table = $this->talent_recruitment . 'mst_recruitment_template_recruiter';
	}

	public function template(): BelongsTo
	{
		return $this->belongsTo(MstRecruitmentTemplateModel::class, 'kode_template', 'kode');
	}
}
