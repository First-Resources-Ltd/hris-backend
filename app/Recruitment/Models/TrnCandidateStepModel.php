<?php

namespace App\Recruitment\Models;

use App\Recruitment\Enums\RecruitmentStep;
use App\Recruitment\Enums\StepProgress;

/**
 * Table trn_candidate_step in the talent_recruitment database: one step of a candidate's process, copied from the PTK's recruitment
 * template when HR picked the candidate. urutan is the stage. hasil is HR's decision on a step without a table of its own.
 */
class TrnCandidateStepModel extends ParentModel
{
	/** Steps HR passes or fails by hand: they have no table of their own. */
	public const DECIDED_BY_HR = [RecruitmentStep::Screening, RecruitmentStep::Psychotest];

	/**
	 * Steps HR may also accept or reject on the step row: the HR steps, the interview (accept = confirmed by user), the
	 * technical test (its result files are uploaded first), the offering (the user's call, 2026-11-02: Pass / Fail like the
	 * steps before it, Pass once its forms are confirmed) and the MCU (the user's call, 2026-11-03: Pass once the latest MCU
	 * is fit, Fail any time; an unfit result no longer fails the candidate by itself).
	 */
	public const RESULT_BY_HR = [...self::DECIDED_BY_HR, RecruitmentStep::Interview, RecruitmentStep::TechnicalTest, RecruitmentStep::Offering, RecruitmentStep::Mcu];

	protected $fillable = ['kode_candidate', 'tahapan', 'urutan', 'hasil', 'kode_alasan', 'catatan', 'diputuskan_by', 'diputuskan_at', 'created_by', 'updated_by'];

	protected $casts = [
		'tahapan' => RecruitmentStep::class,
		'urutan' => 'integer',
		'hasil' => StepProgress::class,
		'diputuskan_at' => 'datetime:Y-m-d H:i:s',
	];

	public function __construct(array $attributes = [])
	{
		parent::__construct($attributes);
		$this->table = $this->talent_recruitment . 'trn_candidate_step';
	}
}
