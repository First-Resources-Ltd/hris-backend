<?php

namespace App\Recruitment\Http\Controllers;

use App\Recruitment\Models\TrnInterviewFormReviewModel;
use App\Recruitment\Models\TrnInterviewInterviewerModel;
use App\Recruitment\Models\TrnInterviewModel;
use App\Recruitment\Support\CandidateEmails;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * The review of the user interview form behind a link, without login (web-career /interview-review/{token}; the user's call,
 * 2026-11-02). The token finds the reviewer (penyetuju, an invited user who is not the form filler); the page asks their NIK, then
 * shows the submitted user form read-only to approve, or reject with a reason. A rejected form waits until HR reopens it for the
 * filler (a new form link) and the filler submits it again; then it is reviewed again. Only the user form is reviewed, never the
 * HR form. Works while the session accepts forms and until FORM_LINK_DAYS after the interview starts. Plain JSON.
 */
class PublicInterviewReviewController extends BaseController
{
	/** @return array{0: ?TrnInterviewInterviewerModel, 1: ?TrnInterviewModel, 2: ?TrnInterviewInterviewerModel} reviewer, interview, filler */
	private function find(string $token): array
	{
		$reviewer = TrnInterviewInterviewerModel::findByReviewToken($token);
		$interview = $reviewer?->penyetuju ? TrnInterviewModel::with('candidate')->find($reviewer->kode_interview) : null;

		return $interview ? [$reviewer, $interview, $interview->userFormFiller()] : [null, null, null];
	}

	/**
	 * waiting (the user form is not submitted yet, or reopened for editing), pending (submitted, to review), approved, rejected
	 * (waiting for HR to reopen it), expired (past the deadline) or closed (the session was moved or ended).
	 */
	private function state(TrnInterviewInterviewerModel $reviewer, TrnInterviewModel $interview, ?TrnInterviewInterviewerModel $filler): string
	{
		if ($filler?->review_status === TrnInterviewInterviewerModel::REVIEW_APPROVED && $filler->form_submitted_at) return 'approved';
		if (!$interview->acceptsForm()) return 'closed';
		if (!$interview->formLinkOpen($reviewer)) return 'expired';
		if (!$filler?->form_submitted_at) return 'waiting';

		return $filler->review_status === TrnInterviewInterviewerModel::REVIEW_REJECTED ? 'rejected' : 'pending';
	}

	private function plain(array $body, int $code = 200)
	{
		return $this->exit($body, $code, false);
	}

	private function notFound()
	{
		return $this->plain(['success' => false, 'message' => 'Link tidak ditemukan atau sudah tidak berlaku.'], 404);
	}

	private function status(TrnInterviewInterviewerModel $reviewer, TrnInterviewModel $interview, ?TrnInterviewInterviewerModel $filler): array
	{
		return [
			'state' => $this->state($reviewer, $interview, $filler),
			'submitted_at' => $filler?->form_submitted_at?->format('Y-m-d H:i:s'),
			'reviewed_at' => $filler?->reviewed_at?->format('Y-m-d H:i:s'),
			'review_alasan' => $filler?->review_status === TrnInterviewInterviewerModel::REVIEW_REJECTED ? $filler->review_alasan : null,
			'expires_at' => $reviewer->formLinkExpiresAt($interview)?->format('Y-m-d H:i:s'),
		];
	}

	/** GET /interview-review/{token} — {state, submitted_at, reviewed_at, review_alasan, expires_at}; nothing about the candidate. */
	public function show(string $token)
	{
		[$reviewer, $interview, $filler] = $this->find($token);
		if (!$reviewer) return $this->notFound();

		return $this->plain(['success' => true, 'data' => $this->status($reviewer, $interview, $filler)]);
	}

	/** The NIK must be the reviewer's (422 otherwise). */
	private function checkNik(Request $request, TrnInterviewInterviewerModel $reviewer)
	{
		$nik = trim((string) $request->input('nik'));
		if ($nik === '' || !hash_equals((string) $reviewer->nik, $nik)) {
			return $this->plain(['success' => false, 'message' => 'NIK tidak sesuai dengan penerima link ini.', 'data' => ['nik' => ['NIK tidak sesuai dengan penerima link ini.']]], 422);
		}

		return null;
	}

	/**
	 * POST /interview-review/{token}/open {nik} — the status plus the submitted user form, read-only: candidate, position, schedule,
	 * the form filler, scale, guide, rules, the criteria with their scores and notes, the recommendation and its note. Before the
	 * form is submitted only the status and the candidate.
	 */
	public function open(Request $request, string $token)
	{
		[$reviewer, $interview, $filler] = $this->find($token);
		if (!$reviewer) return $this->notFound();
		if ($response = $this->checkNik($request, $reviewer)) return $response;

		$candidate = $interview->candidate;
		$names = DB::table(resolve('db_prefix') . resolve('db_hr_master') . 'mst_biodata')
			->whereIn('nik', array_filter([$reviewer->nik, $filler?->nik]))->pluck('nama', 'nik');
		$rules = $filler?->aturan ?? [];
		$submitted = (bool) $filler?->form_submitted_at;

		return $this->plain(['success' => true, 'data' => [
			...$this->status($reviewer, $interview, $filler),
			'kandidat' => $candidate?->fullName(),
			'posisi' => $candidate ? CandidateEmails::position($candidate) : null,
			'waktu_mulai' => $interview->waktu_mulai?->format('Y-m-d H:i:s'),
			'waktu_selesai' => $interview->waktu_selesai?->format('Y-m-d H:i:s'),
			'lokasi' => $interview->lokasi,
			'link' => $interview->link,
			'penyetuju' => ['nik' => $reviewer->nik, 'nama' => $names[$reviewer->nik] ?? null],
			'interviewer' => $filler ? ['nik' => $filler->nik, 'nama' => $names[$filler->nik] ?? null] : null,
			'skor_min' => $filler?->skor_min,
			'skor_max' => $filler?->skor_max,
			'panduan_skor' => $rules['panduan_skor'] ?? [],
			'batas_lanjut' => $rules['batas_lanjut'] ?? null,
			'batas_pertimbangkan' => $rules['batas_pertimbangkan'] ?? null,
			// for the approver's edit (UAT 2026-11-30): the same rules as the filler's form
			'min_karakter_catatan' => (int) ($rules['min_karakter_catatan'] ?? 0),
			'min_catatan_kriteria' => PublicInterviewFormController::NOTE_MIN,
			'can_edit' => $this->state($reviewer, $interview, $filler) === 'pending',
			'rata_rata' => $submitted ? $filler->average() : null,
			'kriteria' => $submitted
				? $interview->scores()->with('kriteria')->where('nik', $filler->nik)->orderBy('id')->get()->map(fn($score) => [
					'id' => $score->id,
					'header' => $score->kriteria?->header,
					'subheader' => $score->kriteria?->subheader,
					'deskripsi' => $score->kriteria?->deskripsi,
					'skor' => $score->skor,
					'catatan' => $score->catatan,
				])->values()
				: [],
			'rekomendasi' => $submitted ? $filler->rekomendasi?->value : null,
			'catatan_rekomendasi' => $submitted ? $filler->catatan_rekomendasi : null,
		]]);
	}

	/**
	 * POST /interview-review/{token}/save {nik, scores: [{id, skor, catatan}], rekomendasi, catatan_rekomendasi?} — the approver
	 * corrects the submitted user report before deciding (UAT 2026-11-30): the same checks as the filler's submit (a note of at
	 * least 30 characters per criterion). It stays waiting for the approval; the edit is logged (keputusan `edited`). 409 unless it
	 * waits for the review.
	 */
	public function save(Request $request, string $token)
	{
		[$reviewer, $interview, $filler] = $this->find($token);
		if (!$reviewer) return $this->notFound();
		if ($response = $this->checkNik($request, $reviewer)) return $response;
		if ($this->state($reviewer, $interview, $filler) !== 'pending') {
			return $this->plain(['success' => false, 'message' => 'Form ini hanya bisa diubah selama menunggu persetujuan Anda.'], 409);
		}

		$rows = $interview->scores()->where('nik', $filler->nik)->get()->keyBy('id');
		[$data, $error] = PublicInterviewFormController::validateReport($request->all(), $filler, $rows);
		if ($error) return $this->plain(['success' => false, 'message' => $error[0], 'data' => $error[1]], 422);

		DB::transaction(function () use ($request, $interview, $reviewer, $filler, $rows, $data) {
			PublicInterviewFormController::saveReport($filler, $rows, $data, $reviewer->nik);
			TrnInterviewFormReviewModel::create([
				'kode_interview' => $interview->id,
				'nik_pengisi' => $filler->nik,
				'nik_penyetuju' => $reviewer->nik,
				'keputusan' => 'edited',
				'alasan' => null,
				'review_ip' => $request->ip(),
				'review_ua' => mb_substr((string) $request->userAgent(), 0, 255),
			]);
		});

		return $this->plain(['success' => true, 'message' => 'Perubahan form penilaian tersimpan. Silakan setujui atau tolak.', 'data' => ['state' => 'pending']]);
	}

	/** POST /interview-review/{token}/approve {nik} — approves the submitted user form. 409 unless it waits for the review. */
	public function approve(Request $request, string $token)
	{
		return $this->decide($request, $token, TrnInterviewInterviewerModel::REVIEW_APPROVED);
	}

	/** POST /interview-review/{token}/reject {nik, alasan} — rejects it with a reason (required); HR reopens it for the filler. */
	public function reject(Request $request, string $token)
	{
		return $this->decide($request, $token, TrnInterviewInterviewerModel::REVIEW_REJECTED);
	}

	private function decide(Request $request, string $token, string $decision)
	{
		[$reviewer, $interview, $filler] = $this->find($token);
		if (!$reviewer) return $this->notFound();
		if ($response = $this->checkNik($request, $reviewer)) return $response;

		$state = $this->state($reviewer, $interview, $filler);
		if ($state !== 'pending') {
			return $this->plain(['success' => false, 'message' => match ($state) {
				'approved' => 'Form ini sudah disetujui.',
				'rejected' => 'Form ini sudah ditolak dan menunggu diperbaiki oleh pengisi form.',
				'waiting' => 'Form penilaian user belum dikirim oleh pengisi form.',
				'expired' => 'Link ini sudah melewati batas waktu.',
				default => 'Interview ini sudah tidak menerima penilaian.',
			}], 409);
		}

		$alasan = trim((string) $request->input('alasan'));
		if ($decision === TrnInterviewInterviewerModel::REVIEW_REJECTED && $alasan === '') {
			$error = 'Alasan penolakan wajib diisi.';
			return $this->plain(['success' => false, 'message' => $error, 'data' => ['alasan' => [$error]]], 422);
		}
		if (mb_strlen($alasan) > 5000) {
			$error = 'Alasan maksimal 5000 karakter.';
			return $this->plain(['success' => false, 'message' => $error, 'data' => ['alasan' => [$error]]], 422);
		}

		$at = now(resolve('app_timezone'));
		DB::transaction(function () use ($request, $interview, $reviewer, $filler, $decision, $alasan, $at) {
			$filler->update([
				'review_status' => $decision,
				'review_alasan' => $alasan === '' ? null : $alasan,
				'reviewed_at' => $at,
				'reviewed_by' => $reviewer->nik,
				'updated_by' => $reviewer->nik,
			]);
			TrnInterviewFormReviewModel::create([
				'kode_interview' => $interview->id,
				'nik_pengisi' => $filler->nik,
				'nik_penyetuju' => $reviewer->nik,
				'keputusan' => $decision,
				'alasan' => $alasan === '' ? null : $alasan,
				'review_ip' => $request->ip(),
				'review_ua' => mb_substr((string) $request->userAgent(), 0, 255),
			]);
			if ($decision === TrnInterviewInterviewerModel::REVIEW_APPROVED) $interview->confirmCandidateIfUserApproved($reviewer->nik);
		});

		return $this->plain(['success' => true, 'message' => $decision === TrnInterviewInterviewerModel::REVIEW_APPROVED
			? 'Form penilaian disetujui. Terima kasih.'
			: 'Form penilaian ditolak. Recruiter akan meminta pengisi form memperbaikinya.', 'data' => [
			'state' => $decision === TrnInterviewInterviewerModel::REVIEW_APPROVED ? 'approved' : 'rejected',
			'reviewed_at' => $at->format('Y-m-d H:i:s'),
		]]);
	}
}
