<?php

namespace App\Recruitment\Http\Controllers;

use App\Recruitment\Enums\CandidateForm;
use App\Recruitment\Support\CandidateFiles;
use App\Recruitment\Enums\OfferingAction;
use App\Recruitment\Enums\OfferingProposalStatus;
use App\Recruitment\Enums\OfferingStatus;
use App\Recruitment\Enums\SignedStatus;
use App\Recruitment\Http\Requests\OfferingProposalRequest;
use App\Recruitment\Http\Requests\OfferingReasonRequest;
use App\Recruitment\Http\Requests\OfferingUploadRequest;
use App\Recruitment\Http\Requests\SignedReviewRequest;
use App\Recruitment\Models\TrnCandidateModel;
use App\Recruitment\Models\TrnCnbProposalModel;
use App\Recruitment\Models\TrnOfferingModel;
use App\Recruitment\Models\TrnOfferingProposalModel;
use App\Recruitment\Support\OfferingRoles;
use App\Recruitment\Support\CnbProposalSheet;
use App\Recruitment\Support\OfferingLetter;
use App\Recruitment\Support\PayrollRates;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Versions of an offer (trn_offering_proposal), each also the offer letter's content.
 * C&B/Payroll drafts and submits; VP HR approves, revises or rejects; C&B records the call (offer, negotiate,
 * decline); HR uploads the letter and reviews the candidate's signed copy. Revisions and negotiation make new versions.
 * Every action is kept in trn_offering_proposal_history.
 */
class OfferingProposalController extends BaseController
{
	/** Letter fields a version must have before it goes to VP HR (durasi_kontrak_bulan depends on the status). */
	private const REQUIRED_ON_SUBMIT = [
		'kode_perusahaan', 'kode_posisi', 'kode_tingkat_jabatan', 'kode_tipe_karyawan', 'kode_lokasi', 'nik_atasan',
		'tanggal_bergabung', 'gaji_pokok', 'tunjangan_prestasi', 'tunjangan_transport', 'medical_rawat_jalan', 'medical_rawat_inap',
	];

	/**
	 * POST /offerings/{id}/proposals — a new draft version (C&B). Needs the C&B form confirmed by HR (when the process has one), and no version yet or the
	 * latest sent back (revision_requested or negotiated). Missing fields are copied from the latest version, or from the
	 * suggestion for version 1.
	 */
	public function store(OfferingProposalRequest $request, TrnOfferingModel $offering)
	{
		$nik = $this->nik($request);
		if (!OfferingRoles::isCnb($nik)) return $this->notCnb();
		if ($reason = OfferingController::cannotChange($offering)) return $this->jsonFalse($reason, 409);
		if ($response = OfferingController::needsApprovedCnb($offering->kode_candidate)) return $response;
		// when the process has the C&B form, HR must have confirmed it first (without one, C&B may draft straight away)
		$cnbForm = $offering->candidate->forms()->where('jenis_form', CandidateForm::CnbForm->value)->first();
		if ($cnbForm && $offering->candidate->formStatus($cnbForm) !== 'confirmed') {
			return $this->jsonFalse('HR has not confirmed the C&B Form yet.', 409);
		}
		$latest = $offering->latestProposal();
		if ($latest && !$latest->status->allowsNextVersion()) {
			return $this->jsonFalse("Version {$latest->versi} is {$latest->status->value}; a new version is not possible now.", 409);
		}

		$data = $request->validated();
		$base = $latest ? Arr::only($latest->getAttributes(), TrnOfferingProposalModel::FIELDS) : $offering->suggestion();
		$allowances = $data['allowances']
			?? ($latest ? $latest->allowances->map(fn($row) => Arr::only($row->getAttributes(), ['jenis', 'nama', 'jumlah']))->all() : []);

		$proposal = DB::transaction(function () use ($offering, $data, $base, $allowances, $nik) {
			$proposal = $offering->proposals()->create([
				...$base,
				...Arr::only($data, TrnOfferingProposalModel::FIELDS),
				// the company is the candidate's, picked by payroll on the C&B proposal; the letter only shows it
				'kode_perusahaan' => $offering->candidate->kode_perusahaan,
				'versi' => (int) $offering->proposals()->max('versi') + 1,
				'status' => OfferingProposalStatus::Draft,
				'created_by' => $nik,
				'updated_by' => $nik,
			]);
			$this->replaceAllowances($proposal, $allowances, $nik);

			return $proposal;
		});

		return $this->jsonTrue(['data' => $this->present($proposal), 'message' => "Version {$proposal->versi} drafted."]);
	}

	/** PATCH /offering-proposals/{p} — edit a draft (C&B). allowances, when sent, replaces the list. */
	public function update(OfferingProposalRequest $request, TrnOfferingProposalModel $offeringProposal)
	{
		$nik = $this->nik($request);
		if ($response = $this->guard($offeringProposal, $nik, 'cnb', [OfferingProposalStatus::Draft])) return $response;

		$data = $request->validated();
		DB::transaction(function () use ($offeringProposal, $data, $nik) {
			$offeringProposal->update([
				...Arr::only($data, TrnOfferingProposalModel::FIELDS),
				'kode_perusahaan' => $offeringProposal->offering->candidate->kode_perusahaan,
				'updated_by' => $nik,
			]);
			if (array_key_exists('allowances', $data)) $this->replaceAllowances($offeringProposal, $data['allowances'], $nik);
		});

		return $this->jsonTrue(['data' => $this->present($offeringProposal), 'message' => 'Draft updated.']);
	}

	/** DELETE /offering-proposals/{p} — a draft made by mistake (C&B). */
	public function destroy(Request $request, TrnOfferingProposalModel $offeringProposal)
	{
		if ($response = $this->guard($offeringProposal, $this->nik($request), 'cnb', [OfferingProposalStatus::Draft])) return $response;

		$offeringProposal->delete();

		return $this->jsonTrue('Draft deleted.');
	}

	/**
	 * POST /offering-proposals/{p}/submit — send a complete draft to VP HR (C&B). 422 lists the missing fields ('cnb' = no calculated C&B
	 * proposal). Stores the candidate's latest C&B proposal on the version (which locks it); 409 when that one already went out with an
	 * earlier offer, so payroll must duplicate it into a new version first.
	 */
	public function submit(Request $request, TrnOfferingProposalModel $offeringProposal)
	{
		$nik = $this->nik($request);
		if ($response = $this->guard($offeringProposal, $nik, 'cnb', [OfferingProposalStatus::Draft])) return $response;

		$missing = array_values(array_filter(self::REQUIRED_ON_SUBMIT, fn($field) => $offeringProposal->$field === null));
		$months = $offeringProposal->kode_tipe_karyawan ? DB::table(resolve('db_prefix') . resolve('db_hr_master') . 'mst_tipe_karyawan')
			->where('kode', $offeringProposal->kode_tipe_karyawan)->value('bulan') : 0;
		if ($months > 0 && $offeringProposal->durasi_kontrak_bulan === null) $missing[] = 'durasi_kontrak_bulan';
		// the offer goes with the candidate's newest C&B proposal, which must be saved and calculated
		$cnb = TrnCnbProposalModel::latestOf($offeringProposal->offering->kode_candidate);
		if (!$cnb || !$cnb->dihitung_at) $missing[] = 'cnb';
		// HR may have changed the company after payroll made the C&B proposal: its salary template must belong to the offer's company
		elseif ($cnb->kode_template_gaji && $offeringProposal->kode_perusahaan && !PayrollRates::templateOfferedTo($cnb->kode_template_gaji, $offeringProposal->kode_perusahaan)) {
			$missing[] = 'cnb';
		}
		if ($missing) {
			return response()->json(['success' => false, 'message' => 'The offer is incomplete.', 'data' => ['missing' => $missing]], 422);
		}
		// the C&B proposal must be calculated with the inputs on the offering page as they are now
		$changed = CnbProposalSheet::changedInputs($cnb);
		if ($changed) {
			return $this->jsonFalse(['message' => "C&B proposal version {$cnb->versi} was calculated with other inputs (" . CnbProposalSheet::changedText($changed) . '); edit it or make a new version first.', 'data' => ['missing' => ['cnb'], 'isian_berubah' => $changed]], 422);
		}
		if ($cnb->isLocked()) {
			return $this->jsonFalse("C&B proposal version {$cnb->versi} was already sent with an offer; make a new C&B proposal version first.", 409);
		}

		DB::transaction(function () use ($offeringProposal, $cnb, $nik) {
			$offeringProposal->update(['id_cnb_proposal' => $cnb->id]);
			$offeringProposal->moveTo(OfferingProposalStatus::Submitted, OfferingAction::Submitted, $nik);
		});

		return $this->jsonTrue(['data' => $this->present($offeringProposal), 'message' => 'Sent to VP HR.']);
	}

	/** POST /offering-proposals/{p}/approve (VP HR) */
	public function approve(Request $request, TrnOfferingProposalModel $offeringProposal)
	{
		$nik = $this->nik($request);
		if ($response = $this->guard($offeringProposal, $nik, 'vp', [OfferingProposalStatus::Submitted])) return $response;

		$offeringProposal->moveTo(OfferingProposalStatus::Approved, OfferingAction::Approved, $nik);

		return $this->jsonTrue(['data' => $this->present($offeringProposal), 'message' => 'Offer approved.']);
	}

	/** POST /offering-proposals/{p}/revise {kode_alasan, catatan?} (VP HR) — C&B then drafts a new version. */
	public function revise(OfferingReasonRequest $request, TrnOfferingProposalModel $offeringProposal)
	{
		return $this->decide($request, $offeringProposal, 'vp', [OfferingProposalStatus::Submitted],
			OfferingProposalStatus::RevisionRequested, OfferingAction::RevisionRequested, 'Revision requested.');
	}

	/** POST /offering-proposals/{p}/reject {kode_alasan, catatan?} (VP HR) — fails the offering and the candidate. */
	public function reject(OfferingReasonRequest $request, TrnOfferingProposalModel $offeringProposal)
	{
		return $this->decide($request, $offeringProposal, 'vp', [OfferingProposalStatus::Submitted],
			OfferingProposalStatus::Rejected, OfferingAction::Rejected, 'Offer rejected.', OfferingStatus::Failed);
	}

	/** POST /offering-proposals/{p}/offer (C&B, after the call) — HR then uploads the letter. */
	public function offer(Request $request, TrnOfferingProposalModel $offeringProposal)
	{
		$nik = $this->nik($request);
		if ($response = $this->guard($offeringProposal, $nik, 'cnb', [OfferingProposalStatus::Approved])) return $response;

		$offeringProposal->moveTo(OfferingProposalStatus::Offered, OfferingAction::Offered, $nik);

		return $this->jsonTrue(['data' => $this->present($offeringProposal), 'message' => 'Offer confirmed. Upload the offer letter next.']);
	}

	/**
	 * POST /offering-proposals/{p}/negotiate {kode_alasan, catatan?} (C&B) — the candidate wants more, after the call
	 * or after reading the letter. C&B then drafts a new version.
	 */
	public function negotiate(OfferingReasonRequest $request, TrnOfferingProposalModel $offeringProposal)
	{
		if ($response = $this->cannotPushBack($offeringProposal)) return $response;

		return $this->decide($request, $offeringProposal, 'cnb', [OfferingProposalStatus::Approved, OfferingProposalStatus::Offered],
			OfferingProposalStatus::Negotiated, OfferingAction::Negotiated, 'Negotiation recorded. Draft the next version.');
	}

	/** POST /offering-proposals/{p}/decline {kode_alasan, catatan?} (C&B) — the negotiation failed: fails the offering. */
	public function decline(OfferingReasonRequest $request, TrnOfferingProposalModel $offeringProposal)
	{
		if ($response = $this->cannotPushBack($offeringProposal)) return $response;

		return $this->decide($request, $offeringProposal, 'cnb', [OfferingProposalStatus::Approved, OfferingProposalStatus::Offered],
			OfferingProposalStatus::Declined, OfferingAction::Declined, 'Offer declined.', OfferingStatus::Failed);
	}

	/**
	 * POST /offering-proposals/{p}/letter (multipart, file: PDF) — HR uploads the offer letter of an offered version.
	 * It can be replaced until the candidate's signed copy is approved, but not while a copy waits for review.
	 */
	public function uploadLetter(OfferingUploadRequest $request, TrnOfferingProposalModel $offeringProposal)
	{
		$nik = $this->nik($request);
		if ($response = $this->guard($offeringProposal, $nik, null, [OfferingProposalStatus::Offered])) return $response;
		if ($offeringProposal->signed_status === SignedStatus::Uploaded) {
			return $this->jsonFalse('The candidate has uploaded a signed copy. Review it before replacing the letter.', 409);
		}

		$upload = $request->file('file');
		$oldFile = $offeringProposal->letter_url;
		$path = TrnOfferingModel::storeFile($upload, CandidateFiles::OFFER_LETTER, $offeringProposal->offering->kode_candidate);
		try {
			DB::transaction(function () use ($offeringProposal, $upload, $path, $nik) {
				$offeringProposal->update([
					'letter_url' => $path,
					'letter_nama_file' => $upload->getClientOriginalName(),
					'letter_uploaded_at' => now(resolve('app_timezone')),
					'updated_by' => $nik,
				]);
				$offeringProposal->log(OfferingAction::LetterUploaded, $nik);
			});
		} catch (\Throwable $e) {
			CandidateFiles::delete($path, TrnOfferingModel::DISK);
			throw $e;
		}
		if ($oldFile) CandidateFiles::delete($oldFile, TrnOfferingModel::DISK);

		return $this->jsonTrue(['data' => $this->present($offeringProposal), 'message' => 'Offer letter uploaded.']);
	}

	/** GET /offering-proposals/{p}/letter */
	public function letter(TrnOfferingProposalModel $offeringProposal)
	{
		// a letter sent from the approved C&B proposal is rendered from its stored content (no file)
		if ($offeringProposal->isi_surat) {
			return OfferingLetter::stream($offeringProposal->isi_surat, OfferingLetter::signatureFromDisk($offeringProposal->ttd_url));
		}

		return $this->downloadFrom(CandidateFiles::diskOf($offeringProposal->letter_url, TrnOfferingModel::DISK), $offeringProposal->letter_url, 'Offer letter not found.', [], $offeringProposal->letter_nama_file);
	}

	/** GET /offering-proposals/{p}/signed */
	public function signed(TrnOfferingProposalModel $offeringProposal)
	{
		return $this->downloadFrom(CandidateFiles::diskOf($offeringProposal->signed_url, TrnOfferingModel::DISK), $offeringProposal->signed_url, 'Signed letter not found.', [], $offeringProposal->signed_nama_file);
	}

	/**
	 * POST /offering-proposals/{p}/signed/approve {signed_uploaded_at} — HR accepts the signed letter: the version is
	 * accepted and the offering passes (which may complete the candidate).
	 */
	public function approveSigned(SignedReviewRequest $request, TrnOfferingProposalModel $offeringProposal)
	{
		$nik = $this->nik($request);
		if ($response = $this->signedGuard($offeringProposal, $nik, $request->validated('signed_uploaded_at'))) return $response;

		DB::transaction(function () use ($offeringProposal, $nik) {
			$offeringProposal->update(['signed_status' => SignedStatus::Approved, 'updated_by' => $nik]);
			$offeringProposal->moveTo(OfferingProposalStatus::Accepted, OfferingAction::SignedApproved, $nik);
			$offeringProposal->offering->close(OfferingStatus::Passed, $nik);
		});

		return $this->jsonTrue(['data' => $this->present($offeringProposal), 'message' => 'Signed letter accepted. The offering has passed.']);
	}

	/** POST /offering-proposals/{p}/signed/reject {signed_uploaded_at, kode_alasan, catatan?} — the candidate uploads again. */
	public function rejectSigned(OfferingReasonRequest $request, TrnOfferingProposalModel $offeringProposal)
	{
		$nik = $this->nik($request);
		$data = $request->validated();
		if ($response = $this->signedGuard($offeringProposal, $nik, $data['signed_uploaded_at'])) return $response;

		DB::transaction(function () use ($offeringProposal, $data, $nik) {
			$offeringProposal->update(['signed_status' => SignedStatus::Rejected, 'updated_by' => $nik]);
			$offeringProposal->log(OfferingAction::SignedRejected, $nik, $data['kode_alasan'], $data['catatan'] ?? null);
		});

		return $this->jsonTrue(['data' => $this->present($offeringProposal), 'message' => 'Signed letter rejected.']);
	}

	/**
	 * The common refusals: the role ('cnb', 'vp' or null for any HR user), the offering open with the candidate in
	 * process, and the version in one of $statuses. Returns the error response, or null when the action may go on.
	 */
	private function guard(TrnOfferingProposalModel $proposal, ?string $nik, ?string $role, array $statuses)
	{
		if ($role === 'cnb' && !OfferingRoles::isCnb($nik)) return $this->notCnb();
		if ($role === 'vp' && !OfferingRoles::isVpHr($nik)) {
			return $this->jsonFalse('Only the VP HR can decide on an offer.', 403);
		}
		if ($reason = OfferingController::cannotChange($proposal->offering)) return $this->jsonFalse($reason, 409);
		if (!in_array($proposal->status, $statuses, true)) {
			return $this->jsonFalse("Version {$proposal->versi} is {$proposal->status->value}; this is not possible now.", 409);
		}

		return null;
	}

	/** Negotiate and decline on an offered version only while its signed copy is not yet approved. */
	private function cannotPushBack(TrnOfferingProposalModel $proposal)
	{
		return $proposal->signed_status === SignedStatus::Approved
			? $this->jsonFalse('The signed letter has already been accepted.', 409)
			: null;
	}

	/** A signed copy that waits for review, and is still the one HR looked at. */
	private function signedGuard(TrnOfferingProposalModel $proposal, ?string $nik, string $signedUploadedAt)
	{
		if ($response = $this->guard($proposal, $nik, null, [OfferingProposalStatus::Offered])) return $response;
		if ($proposal->signed_status !== SignedStatus::Uploaded) {
			return $this->jsonFalse('There is no signed letter waiting for review.', 409);
		}
		if ($proposal->signed_uploaded_at?->format('Y-m-d H:i:s') !== $signedUploadedAt) {
			return $this->jsonFalse('The candidate uploaded a new signed letter. Please check it again.', 409);
		}

		return null;
	}

	/** A decision with a reason; $closeAs also closes the offering (failed) in the same transaction. */
	private function decide(OfferingReasonRequest $request, TrnOfferingProposalModel $proposal, string $role, array $from,
		OfferingProposalStatus $to, OfferingAction $aksi, string $message, ?OfferingStatus $closeAs = null)
	{
		$nik = $this->nik($request);
		if ($response = $this->guard($proposal, $nik, $role, $from)) return $response;

		$data = $request->validated();
		DB::transaction(function () use ($proposal, $to, $aksi, $data, $nik, $closeAs) {
			$proposal->moveTo($to, $aksi, $nik, $data['kode_alasan'], $data['catatan'] ?? null);
			if ($closeAs) $proposal->offering->close($closeAs, $nik);
		});

		return $this->jsonTrue(['data' => $this->present($proposal), 'message' => $message]);
	}

	private function replaceAllowances(TrnOfferingProposalModel $proposal, array $allowances, ?string $nik): void
	{
		$proposal->allowances()->delete();
		foreach ($allowances as $allowance) {
			$proposal->allowances()->create([...Arr::only($allowance, ['jenis', 'nama', 'jumlah']), 'created_by' => $nik, 'updated_by' => $nik]);
		}
	}

	private function notCnb()
	{
		return $this->jsonFalse('Only C&B/Payroll can draft and handle an offer.', 403);
	}

	private function present(TrnOfferingProposalModel $proposal): TrnOfferingProposalModel
	{
		return $proposal->refresh()->load('allowances', 'history.alasan');
	}
}
