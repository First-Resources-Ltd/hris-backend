<?php

namespace App\Recruitment\Support;

use App\Recruitment\Enums\CandidateAction;
use App\Recruitment\Enums\CandidateSource;
use App\Recruitment\Enums\CandidateStatus;
use App\Recruitment\Enums\RecruitmentStatus;
use App\Recruitment\Models\MstRecruitmentTemplateModel;
use App\Recruitment\Models\TrnAppliedCandidateModel;
use App\Recruitment\Models\TrnCandidateModel;
use App\Recruitment\Models\TrnJobVacancyModel;
use App\Recruitment\Models\TrnTalentRequestModel;
use Illuminate\Support\Facades\DB;

/**
 * Picks an applicant into a candidate in process: POST /candidates (Shortlisted) and the Process of a candidate pool row
 * (POST /talent-pools/{id}/process) for a PTK where the person starts from screening.
 */
class CandidatePick
{
	/**
	 * The candidate (kode CAND...), their process from $template and the timeline entry, in one transaction. The applicant row
	 * is locked so two HR users cannot pick it at once. $sumber: the candidate's source when it is not the applicant's own
	 * (a pool row keeps the source of the earlier candidate).
	 */
	public static function create(string $kodeApplied, MstRecruitmentTemplateModel $template, ?string $nik, ?CandidateSource $sumber = null, ?string $note = null): TrnCandidateModel
	{
		return DB::transaction(function () use ($kodeApplied, $template, $nik, $sumber, $note) {
			$applicant = TrnAppliedCandidateModel::whereKey($kodeApplied)->lockForUpdate()->firstOrFail();

			$candidate = TrnCandidateModel::createWithKode([
				...$applicant->only(TrnCandidateModel::COPIED_FROM_APPLICANT),
				'kode_applied_candidate' => $applicant->kode,
				// the PTK's company (a replacement: the company of the person replaced); none for a new hire, picked at the MCU
				'kode_perusahaan' => TrnTalentRequestModel::whereKey($applicant->kode_talent_request)->value('kode_perusahaan')
					?: TrnJobVacancyModel::where('kode_talent_request', $applicant->kode_talent_request)->value('kode_perusahaan'),
				// applied on the portal (no created_by) or entered by HR (found outside the portal: Talent Search)
				'sumber' => ($sumber ?? ($applicant->created_by ? CandidateSource::ManualInput : CandidateSource::CareerPortal))->value,
				'status' => CandidateStatus::ReviewedByHr,
				'status_rekrutmen' => RecruitmentStatus::InProcess,
				'active' => true,
				'created_by' => $nik,
				'updated_by' => $nik,
			]);

			$candidate->copyProcess($template, $nik, $applicant->created_at?->format('Y-m-d H:i:s'));
			TrnAppliedCandidateModel::markReviewed([$applicant->kode], $nik);

			CandidateHistory::log($candidate, CandidateAction::Picked, null, [
				'to' => RecruitmentStatus::InProcess, 'note' => trim("Process: {$template->nama} ({$template->kode})" . ($note ? ". $note" : '')),
			]);
			$candidate->refreshStage();

			return $candidate;
		});
	}
}
