<?php

namespace App\Recruitment\Http\Controllers;

use App\Recruitment\Enums\OfferingAction;
use App\Recruitment\Enums\OfferingProposalStatus;
use App\Recruitment\Enums\SignedStatus;
use App\Recruitment\Models\MstTandaTanganModel;
use App\Recruitment\Models\TrnOfferingModel;
use App\Recruitment\Models\TrnOfferingProposalModel;
use App\Recruitment\Support\CandidateFiles;
use App\Recruitment\Support\McuLetter;
use App\Recruitment\Support\OfferingLetter;
use App\Recruitment\Support\OfferingRoles;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * The offering letter made from the approved C&B proposal (spec docs/superpowers/specs/2026-11-20-offering-letter-generate-design.md).
 * Payroll previews it (nothing stored) and sends it to the portal (the content is stored as `isi_surat`, no PDF file). The candidate
 * downloads it in the portal and uploads the signed copy; payroll accepts or rejects that copy with the existing signed routes.
 */
class OfferingLetterController extends BaseController
{

	/**
	 * POST /offering-proposals/{p}/letter/preview (multipart: masa_percobaan_bulan?, tanda_tangan? image) — the letter as a PDF shown
	 * in the browser. Nothing is stored, except a newly uploaded signature, which becomes the user's last one. 422 lists what is missing.
	 */
	public function preview(Request $request, TrnOfferingProposalModel $offeringProposal)
	{
		[$probation, $signature, $response] = $this->prepare($request, $offeringProposal);
		if ($response) return $response;

		return OfferingLetter::stream(OfferingLetter::content($offeringProposal, $probation, $this->nik($request)), $signature['data_uri']);
	}

	/**
	 * POST /offering-proposals/{p}/letter/send (same fields) — stores the letter content and the signature used, moves the version to
	 * offered and emails the candidate the letter (the existing offer letter email). Sending again replaces it and emails again.
	 */
	public function send(Request $request, TrnOfferingProposalModel $offeringProposal)
	{
		[$probation, $signature, $response] = $this->prepare($request, $offeringProposal);
		if ($response) return $response;

		$nik = $this->nik($request);
		$content = OfferingLetter::content($offeringProposal, $probation, $nik);
		// the letter keeps its own copy of the signature, so a later new signature of the user does not change a sent letter
		$letterSignature = CandidateFiles::copy($signature['path'], TrnOfferingModel::DISK, CandidateFiles::TANDA_TANGAN_SURAT,
			$offeringProposal->offering->kode_candidate);
		if (!$letterSignature) return $this->jsonFalse('The signature could not be saved with the letter, please try again.', 500);
		$oldSignature = $offeringProposal->ttd_url;

		try {
			DB::transaction(function () use ($offeringProposal, $content, $probation, $letterSignature, $nik) {
				$offeringProposal->update([
					'isi_surat' => $content,
					'masa_percobaan_bulan' => $probation,
					'ttd_url' => $letterSignature,
					'letter_url' => null,
					'letter_nama_file' => OfferingLetter::fileName($content),
					'letter_uploaded_at' => now(resolve('app_timezone')),
					'letter_sent_by' => $nik,
					'signed_status' => null,
					'updated_by' => $nik,
				]);
				if ($offeringProposal->status !== OfferingProposalStatus::Offered) {
					$offeringProposal->moveTo(OfferingProposalStatus::Offered, OfferingAction::Offered, $nik);
				}
				// the existing "Offer Letter" email, with the letter rendered from isi_surat attached
				$offeringProposal->log(OfferingAction::LetterUploaded, $nik);
			});
		} catch (\Throwable $e) {
			CandidateFiles::delete($letterSignature, TrnOfferingModel::DISK);
			throw $e;
		}
		if ($oldSignature && $oldSignature !== $letterSignature) CandidateFiles::delete($oldSignature, TrnOfferingModel::DISK);

		return $this->jsonTrue(['data' => self::present($offeringProposal->refresh()), 'message' => 'The offering letter was sent to the candidate portal.']);
	}

	/** GET /offering-proposals/tanda-tangan — the logged-in user's last signature (for the dialog), or ada: false. */
	public function mySignature(Request $request)
	{
		$row = MstTandaTanganModel::find($this->nik($request));
		$dataUri = $row ? OfferingLetter::signatureFromDisk($row->file_url) : null;

		return $this->jsonTrue(['data' => [
			'ada' => $dataUri !== null,
			'data_uri' => $dataUri,
			'updated_at' => $row?->updated_at?->format('Y-m-d H:i:s'),
			'masa_percobaan_default' => OfferingLetter::defaultProbation(),
		]]);
	}

	/** The letter fields HRIS shows (no file paths). */
	public static function present(TrnOfferingProposalModel $version): array
	{
		return [
			'id' => $version->id,
			'status' => $version->status,
			'terkirim' => $version->isi_surat !== null,
			'letter_uploaded_at' => $version->letter_uploaded_at?->format('Y-m-d H:i:s'),
			'letter_sent_by' => $version->letter_sent_by,
			'masa_percobaan_bulan' => $version->masa_percobaan_bulan,
			'signed_status' => $version->signed_status,
		];
	}

	/**
	 * Validates and resolves the inputs: [probation, signature {path, data_uri}, error response]. Allowed for payroll on the open
	 * offering's latest version, made from a C&B proposal, approved or offered, while no signed copy waits or was accepted.
	 */
	private function prepare(Request $request, TrnOfferingProposalModel $version): array
	{
		$data = $request->validate([
			'masa_percobaan_bulan' => ['nullable', 'integer', 'min:0', 'max:24'],
			'tanda_tangan' => ['nullable', 'file', 'image', 'mimes:png,jpg,jpeg', 'max:1024'],
		]);
		$nik = $this->nik($request);
		if (!OfferingRoles::isCnb($nik)) return [null, null, $this->jsonFalse('Only C&B/Payroll can make the offering letter.', 403)];
		if ($reason = OfferingController::cannotChange($version->offering)) return [null, null, $this->jsonFalse($reason, 409)];
		if ($version->offering->latestProposal()?->id !== $version->id || !$version->id_cnb_proposal
			|| !in_array($version->status, [OfferingProposalStatus::Approved, OfferingProposalStatus::Offered], true)) {
			return [null, null, $this->jsonFalse('This offer is not one the candidate agreed to from an approved C&B proposal.', 409)];
		}
		if (in_array($version->signed_status, [SignedStatus::Uploaded, SignedStatus::Approved], true)) {
			return [null, null, $this->jsonFalse('The candidate already uploaded the signed letter; the letter cannot be changed now.', 409)];
		}

		$upload = $request->file('tanda_tangan');
		$signature = $upload instanceof UploadedFile ? $this->saveSignature($nik, $upload) : null;
		if (!$signature) {
			$row = MstTandaTanganModel::find($nik);
			$dataUri = $row ? OfferingLetter::signatureFromDisk($row->file_url) : null;
			$signature = $dataUri ? ['path' => $row->file_url, 'data_uri' => $dataUri] : null;
		}

		$missing = OfferingLetter::missing($version, $signature !== null);
		if ($missing) {
			return [null, null, $this->jsonFalse([
				'message' => 'The offering letter cannot be made yet: ' . implode(' ', array_map([OfferingLetter::class, 'missingText'], $missing)),
				'data' => ['missing' => $missing, 'messages' => array_combine($missing, array_map([OfferingLetter::class, 'missingText'], $missing))],
			], 422)];
		}
		$isPermanent = $version->kode_tipe_karyawan === 'PMN';
		$probation = $isPermanent ? ($data['masa_percobaan_bulan'] ?? null) : null;

		return [$probation ?: null, $signature, null];
	}

	/** Stores an uploaded signature as the user's last one (the previous file is removed). */
	private function saveSignature(string $nik, UploadedFile $upload): array
	{
		$path = CandidateFiles::store($upload, CandidateFiles::TANDA_TANGAN, $nik);
		$old = MstTandaTanganModel::find($nik);
		MstTandaTanganModel::updateOrCreate(['nik' => $nik], [
			'file_url' => $path, 'nama_file' => $upload->getClientOriginalName(), 'updated_at' => now(resolve('app_timezone')),
		]);
		if ($old?->file_url && $old->file_url !== $path) CandidateFiles::delete($old->file_url, TrnOfferingModel::DISK);

		return ['path' => $path, 'data_uri' => McuLetter::dataUri(base64_encode(Storage::disk(CandidateFiles::DISK)->get($path)))];
	}
}
