<?php

namespace App\Recruitment\Http\Controllers;

use App\Recruitment\Enums\OfferingAction;
use App\Recruitment\Support\CandidateFiles;
use App\Recruitment\Enums\OfferingProposalStatus;
use App\Recruitment\Enums\OfferingStatus;
use App\Recruitment\Enums\SignedStatus;
use App\Recruitment\Http\Requests\OfferingUploadRequest;
use App\Recruitment\Models\TrnCandidateModel;
use App\Recruitment\Models\TrnOfferingModel;
use App\Recruitment\Models\TrnOfferingProposalModel;
use App\Recruitment\Support\OfferingLetter;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Portal 2 (/portal/offering): the candidate downloads the current offer letter and uploads the signed copy (the C&B form is
 * in PortalCnbController). These routes ignore the profile form's submit lock.
 * Versions, VP HR's decisions and their reasons are never shown; only the latest version's letter is.
 */
class PortalOfferingController extends BaseController
{
	/** GET /portal/offering — the latest offering that is not cancelled. */
	public function show(TrnCandidateModel $candidate)
	{
		$offering = $this->offering($candidate);
		if (!$offering) return $this->jsonFalse('There is no offering yet.', 404);

		return $this->jsonTrue(['data' => $this->present($offering)]);
	}

	/** GET /portal/offering/letter — the current offer letter. */
	public function letter(TrnCandidateModel $candidate)
	{
		$proposal = $this->currentLetter($candidate);
		if (!$proposal) return $this->jsonFalse('There is no offer letter yet.', 404);
		if ($proposal->isi_surat) {
			return OfferingLetter::stream($proposal->isi_surat, OfferingLetter::signatureFromDisk($proposal->ttd_url));
		}

		return $this->downloadFrom(CandidateFiles::diskOf($proposal->letter_url, TrnOfferingModel::DISK), $proposal->letter_url, 'Offer letter not found.', [], $proposal->letter_nama_file);
	}

	/** GET /portal/offering/signed — the signed copy the candidate uploaded for the current letter. */
	public function signed(TrnCandidateModel $candidate)
	{
		$proposal = $this->currentLetter($candidate);
		if (!$proposal?->signed_url) return $this->jsonFalse('There is no signed offer letter yet.', 404);

		return $this->downloadFrom(CandidateFiles::diskOf($proposal->signed_url, TrnOfferingModel::DISK), $proposal->signed_url, 'Signed offer letter not found.', [], $proposal->signed_nama_file);
	}

	/** POST /portal/offering/signed (multipart, file) — the signed letter; replaceable until HR accepts it. */
	public function uploadSigned(OfferingUploadRequest $request, TrnCandidateModel $candidate)
	{
		$offering = $this->offering($candidate);
		$proposal = $this->currentLetter($candidate);
		if (!$offering || !$proposal) return $this->jsonFalse('There is no offer letter to sign yet.', 404);
		if (!$offering->isOpen() || !$candidate->isInProcess() || $proposal->status !== OfferingProposalStatus::Offered) {
			return $this->jsonFalse('This offer letter can no longer be signed.', 409);
		}

		$upload = $request->file('file');
		$oldFile = $proposal->signed_url;
		$path = CandidateFiles::store($upload, CandidateFiles::OFFERING_TTD, $candidate->kode);
		try {
			DB::transaction(function () use ($proposal, $upload, $path) {
				$proposal->update([
					'signed_url' => $path,
					'signed_nama_file' => $upload->getClientOriginalName(),
					'signed_uploaded_at' => now(resolve('app_timezone')),
					'signed_status' => SignedStatus::Uploaded,
				]);
				$proposal->log(OfferingAction::SignedUploaded, null);
			});
		} catch (\Throwable $e) {
			CandidateFiles::delete($path, TrnOfferingModel::DISK);
			throw $e;
		}
		if ($oldFile) CandidateFiles::delete($oldFile, TrnOfferingModel::DISK);

		return $this->jsonTrue(['data' => $this->present($offering), 'message' => $this->forActor('Your signed offer letter has been uploaded.')]);
	}

	private function offering(TrnCandidateModel $candidate): ?TrnOfferingModel
	{
		return $candidate->offerings()->where('status', '!=', OfferingStatus::Cancelled->value)->orderByDesc('id')->first();
	}

	/** The latest version, when it carries a letter (offered or accepted); a negotiated letter disappears. */
	private function currentLetter(TrnCandidateModel $candidate): ?TrnOfferingProposalModel
	{
		$latest = $this->offering($candidate)?->latestProposal();
		$hasLetter = $latest && ($latest->letter_url || $latest->isi_surat)
			&& in_array($latest->status, [OfferingProposalStatus::Offered, OfferingProposalStatus::Accepted], true);

		return $hasLetter ? $latest : null;
	}

	/** The candidate's view of the offering: its status and the current letter only. */
	private function present(TrnOfferingModel $offering): array
	{
		$offering->refresh()->load('candidate.detail');
		$candidate = $offering->candidate;

		$letter = $this->currentLetter($candidate);
		$rejection = $letter?->signed_status === SignedStatus::Rejected
			? $letter->history()->where('aksi', OfferingAction::SignedRejected->value)->with('alasan')->orderByDesc('id')->first()
			: null;

		return [
			'id' => $offering->id,
			'status' => $offering->status,
			'nama' => $candidate->fullName(),
			'tanggal_lahir' => $candidate->detail?->tanggal_lahir?->format('Y-m-d'),
			'letter' => $letter ? [
				'id' => $letter->id,
				'letter_uploaded_at' => $letter->letter_uploaded_at?->format('Y-m-d H:i:s'),
				'signed_status' => $letter->signed_status,
				'signed_uploaded_at' => $letter->signed_uploaded_at?->format('Y-m-d H:i:s'),
				'signed_nama_file' => $letter->signed_url ? $letter->signed_nama_file : null,
				'alasan_ditolak' => $rejection ? trim($rejection->alasan?->nama . ($rejection->catatan ? ': ' . $rejection->catatan : '')) : null,
			] : null,
		];
	}
}
