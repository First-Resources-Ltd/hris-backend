<?php

namespace App\Recruitment\Http\Controllers;

use App\Recruitment\Enums\OnboardingStatus;
use App\Recruitment\Http\Requests\BpjsKesTambahanRequest;
use App\Recruitment\Models\TrnCandidateModel;
use App\Recruitment\Support\HrisTransfer;
use Illuminate\Support\Facades\DB;

/**
 * The additional BPJS Kesehatan members of a candidate (HRIS bpjs_kes additional_employee / additional_family), picked by
 * payroll at the offering from the candidate's family, at most 5, optional (UAT 2026-11-26). Only a family row HRIS takes can be
 * picked, since HRIS points at the position in the family list it receives.
 */
class BpjsKesTambahanController extends BaseController
{
	/** Why the list cannot change any more, null when it can. */
	private function lock(TrnCandidateModel $candidate): ?string
	{
		if (!$candidate->isInProcess()) return "A candidate who is {$candidate->status_rekrutmen->value} cannot change the BPJS Kesehatan.";
		$sent = $candidate->onboardings()->whereIn('status', [OnboardingStatus::Draft->value, OnboardingStatus::Posted->value])->whereNotNull('hris_draft_id')->exists();

		return $sent ? 'The onboarding was sent to HRIS: change the BPJS Kesehatan in HRIS.' : null;
	}

	private function present(TrnCandidateModel $candidate): array
	{
		$rows = $candidate->families()->orderBy('id')->get()->map(function ($row) {
			$gap = HrisTransfer::familyGap($row);

			return [
				'id' => $row->id, 'nama' => $row->nama, 'kode_hubungan' => $row->kode_hubungan, 'tanggal_lahir' => $row->tanggal_lahir?->format('Y-m-d'),
				'tambahan_bpjs_kes' => (bool) $row->tambahan_bpjs_kes, 'bisa_dipilih' => $gap === null, 'alasan' => $gap,
			];
		})->values();

		return ['data' => $rows, 'maks' => 5, 'locked' => $this->lock($candidate)];
	}

	/** GET /candidates/{kode}/bpjs-kes-tambahan — the family with the picked ones, which can be picked and why not. */
	public function show(TrnCandidateModel $candidate)
	{
		return $this->jsonTrue($this->present($candidate));
	}

	/** PATCH /candidates/{kode}/bpjs-kes-tambahan {family_ids} — replaces the picked members (empty = none). */
	public function update(BpjsKesTambahanRequest $request, TrnCandidateModel $candidate)
	{
		if ($reason = $this->lock($candidate)) return $this->jsonFalse($reason, 409);

		$ids = array_map('intval', $request->validated('family_ids'));
		$rows = $candidate->families()->whereIn('id', $ids)->get();
		if ($rows->count() !== count($ids)) return $this->jsonFalse('A picked family member is not in this candidate\'s family.', 422);
		foreach ($rows as $row) {
			if ($gap = HrisTransfer::familyGap($row)) return $this->jsonFalse("$row->nama cannot be sent to HRIS: $gap", 422);
		}

		DB::transaction(function () use ($candidate, $ids, $request) {
			$user = $this->nik($request);
			$candidate->families()->whereNotIn('id', $ids ?: [0])->where('tambahan_bpjs_kes', true)->update(['tambahan_bpjs_kes' => false, 'updated_by' => $user]);
			if ($ids) $candidate->families()->whereIn('id', $ids)->update(['tambahan_bpjs_kes' => true, 'updated_by' => $user]);
		});

		return $this->jsonTrue([...$this->present($candidate), 'message' => 'Additional BPJS Kesehatan saved.']);
	}
}
