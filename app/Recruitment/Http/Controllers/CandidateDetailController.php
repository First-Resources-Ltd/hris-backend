<?php

namespace App\Recruitment\Http\Controllers;

use App\Recruitment\Http\Requests\CandidateDetailRequest;
use App\Recruitment\Models\TrnCandidateModel;
use App\Recruitment\Models\TrnTalentPoolModel;

/** Psychotest-step details of a candidate (trn_candidate_detail), one row per candidate. */
class CandidateDetailController extends BaseController
{
	/** GET /candidates/{kode}/detail */
	public function show(TrnCandidateModel $candidate)
	{
		$detail = $candidate->detail;
		if (!$detail) return $this->jsonFalse('Candidate detail has not been filled in yet.', 404);

		return $this->jsonTrue(['data' => $detail]);
	}

	/**
	 * PUT /candidates/{kode}/detail (HR) and PUT /portal/detail (the candidate) — creates the row the first time, updates
	 * it afterwards. When the request sends the KTP number or the birth date and the pair (with what is stored for the
	 * other half) belongs to a blacklisted person, it is refused with 409: HR is told why, the candidate gets a neutral
	 * message (as POST /apply does). The candidate's own pool row does not count. Saving other fields is never checked.
	 */
	public function update(CandidateDetailRequest $request, TrnCandidateModel $candidate)
	{
		$nik = $this->nik($request);
		$detail = $candidate->detail()->firstOrNew();
		$data = $request->validated();

		if (array_key_exists('no_identitas', $data) || array_key_exists('tanggal_lahir', $data)) {
			$noIdentitas = array_key_exists('no_identitas', $data) ? $data['no_identitas'] : $detail->no_identitas;
			$tanggalLahir = array_key_exists('tanggal_lahir', $data) ? $data['tanggal_lahir'] : $detail->tanggal_lahir?->format('Y-m-d');

			if (TrnTalentPoolModel::pairIsBlacklisted($noIdentitas, $tanggalLahir, $candidate->email)) {
				return $this->jsonFalse($request->is('api/portal/*') ? 'These details cannot be saved. Please contact HR.' : 'This KTP number and birth date belong to a blacklisted person.', 409);
			}
		}

		$detail->fill([...$data, 'updated_by' => $nik]);
		if (!$detail->exists) $detail->created_by = $nik;
		$detail->save();

		return $this->jsonTrue(['data' => $detail->refresh(), 'message' => 'Candidate detail saved successfully.']);
	}

	/** DELETE /candidates/{kode}/detail */
	public function destroy(TrnCandidateModel $candidate)
	{
		$detail = $candidate->detail;
		if (!$detail) return $this->jsonFalse('Candidate detail has not been filled in yet.', 404);

		return $this->deleteOrConflict($detail, 'Candidate detail');
	}
}
