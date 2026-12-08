<?php

namespace App\Recruitment\Http\Controllers;

use App\Recruitment\Enums\AppliedCandidateStatus;
use Illuminate\Support\Facades\DB;
use App\Recruitment\Support\CandidateFiles;
use App\Recruitment\Http\Requests\ApplyRequest;
use App\Recruitment\Models\TrnAppliedCandidateModel;
use App\Recruitment\Models\TrnTalentPoolModel;
use Illuminate\Support\Facades\Storage;

/** Public application form: creates a trn_applied_candidate row with the uploaded CV. No login, no token. */
class ApplyController extends BaseController
{
	/**
	 * POST /apply — multipart, with the profile fields and a `cv` PDF.
	 * A second application with the same email for the same talent request, or a blacklisted email, answers 409
	 * with one shared message, so the response never shows that someone is blacklisted.
	 */
	public function store(ApplyRequest $request)
	{
		$data = $request->safe()->except('cv');
		$email = TrnTalentPoolModel::normaliseEmail($data['email']);

		$applied = TrnAppliedCandidateModel::whereRaw('LOWER(email) = ?', [$email])
			->where('kode_talent_request', $data['kode_talent_request'])
			->exists();
		if ($applied || TrnTalentPoolModel::blacklistOf($email)) {
			return $this->jsonFalse('You have already applied for this position or cannot apply.', 409);
		}

		// the CV is named after the new applicant's kode (CandidateFiles), so the row is written first, inside one transaction
		$cvPath = null;
		try {
			$appliedCandidate = DB::transaction(function () use ($data, $request, &$cvPath) {
				$applied = TrnAppliedCandidateModel::createWithKode([
					...$data,
					'status' => AppliedCandidateStatus::Applied,
					'aktif' => true,
				]);
				$cvPath = CandidateFiles::store($request->file('cv'), CandidateFiles::CV, $applied->kode);
				if (!$cvPath) throw new \RuntimeException('The CV could not be saved.');
				$applied->update(['cv_url' => $cvPath]);

				return $applied;
			});
		} catch (\Throwable $e) {
			if ($cvPath) CandidateFiles::delete($cvPath, 'cv');
			throw $e;
		}

		return $this->jsonTrue([
			'data' => $appliedCandidate->refresh()->makeHidden(['cv_url', 'catatan_screening']),
			'message' => 'Your application has been submitted.',
		]);
	}
}
