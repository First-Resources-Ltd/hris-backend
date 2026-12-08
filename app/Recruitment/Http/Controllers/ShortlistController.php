<?php

namespace App\Recruitment\Http\Controllers;

use App\Recruitment\Enums\ScreeningReviewStatus;
use App\Recruitment\Models\TrnCandidateModel;
use App\Recruitment\Models\TrnCandidateScreeningReviewModel;
use App\Recruitment\Support\ScreeningReview;
use Illuminate\Http\Request;

/**
 * The Shortlist (UAT 2026-12-01): the CVs the recruiters confirmed at screening, waiting for the Recruitment Asst. Manager / Manager
 * (hris_web.recruitment.recruitment_shortlist.*). Approve sends 1–3 candidates of one PTK to the PTK's users at once (one email per
 * user with every CV); Send back returns one candidate to the recruiter with a reason.
 */
class ShortlistController extends BaseController
{
	/**
	 * GET /shortlist?search= — the waiting candidates grouped by PTK, the longest waiting PTK first (each PTK's `users` = its
	 * creator and approvers, suggested as the users to send to); `total` counts the candidates, `batch_max` is the most one
	 * approval may take, `users_max` the most users it may go to.
	 */
	public function index(Request $request)
	{
		$groups = ScreeningReview::shortlist($request->query('search'));

		return $this->jsonTrue([
			'data' => $groups,
			'total' => array_sum(array_map(fn($g) => count($g['candidates']), $groups)),
			'batch_max' => ScreeningReview::BATCH_MAX,
			'users_max' => ScreeningReview::USERS_MAX,
		]);
	}

	/**
	 * GET /shortlist/history?search= — "Sent to users": the CVs sent to users for PTKs that are still active, grouped by PTK (latest
	 * sent first); each candidate adds status, sent_at, sent_by(_nama), catatan_manager, users (with their decisions),
	 * diputuskan_by_nama, diputuskan_at, alasan. `total` counts the candidates, `waiting` those no user has decided yet.
	 */
	public function history(Request $request)
	{
		$groups = ScreeningReview::sentHistory($request->query('search'));
		$rows = array_merge(...array_map(fn($g) => $g['candidates'], $groups ?: [['candidates' => []]]));

		return $this->jsonTrue([
			'data' => $groups,
			'total' => count($rows),
			'waiting' => count(array_filter($rows, fn($c) => $c['status'] === ScreeningReviewStatus::Pending->value)),
		]);
	}

	/** GET /shortlist/{review}/cv — the CV of a candidate in the Shortlist or its history (PDF). */
	public function cv(int $review)
	{
		$candidate = $this->shortlisted($review);
		if (!$candidate) return $this->jsonFalse('This candidate is not in the Shortlist.', 404);

		return $this->downloadCv($candidate->cv_url);
	}

	/**
	 * GET /shortlist/{review}/profile-form — the Application Form the candidate filled in on the job portal (the applicant row with its
	 * candidate, like GET /applied-candidates/{kode}), for the Recruitment Asst. Manager / Manager, who may not be the PTK's recruiter
	 * (UAT 2026-12-02). 404 for a candidate entered by HR without an application.
	 */
	public function profileForm(int $review)
	{
		$candidate = $this->shortlisted($review);
		if (!$candidate) return $this->jsonFalse('This candidate is not in the Shortlist.', 404);
		$applied = $candidate->appliedCandidate;
		if (!$applied) return $this->jsonFalse('This candidate was entered by HR: there is no profile form from the job portal.', 404);

		return $this->jsonTrue(['data' => $applied->load('candidate')]);
	}

	/** The candidate of a review waiting for the manager or already sent to users (what the Shortlist shows), else null. */
	private function shortlisted(int $review): ?TrnCandidateModel
	{
		return TrnCandidateScreeningReviewModel::with('candidate')->whereKey($review)
			->where(fn($q) => $q->where('status', ScreeningReviewStatus::WaitingManager->value)->orWhereNotNull('released_at'))
			->first()?->candidate;
	}

	/**
	 * POST /shortlist/approve {review_ids: 1–3 ids of one PTK, users: 1–10 employee NIKs, catatan?} — sends the CVs to the picked
	 * users (any employees; the first of them to decide in MSS decides).
	 */
	public function approve(Request $request)
	{
		$data = $request->validate([
			'review_ids' => ['required', 'array', 'min:1', 'max:' . ScreeningReview::BATCH_MAX],
			'review_ids.*' => ['integer', 'distinct'],
			'users' => ['required', 'array', 'min:1', 'max:' . ScreeningReview::USERS_MAX],
			'users.*' => ['string', 'max:20', 'distinct'],
			'catatan' => ['nullable', 'string', 'max:1000'],
		], ['users.required' => 'Pick the users to send the CVs to.', 'users.min' => 'Pick the users to send the CVs to.']);
		$failed = ScreeningReview::approveBatch($data['review_ids'], (string) $this->nik($request),
			trim((string) ($data['catatan'] ?? '')) ?: null, $data['users']);
		if ($failed) return $this->jsonFalse($failed[1], $failed[0]);

		$count = count($data['review_ids']);

		return $this->jsonTrue(['message' => $count === 1 ? 'The CV was sent to the users.' : "$count CVs were sent to the users."]);
	}

	/** POST /shortlist/{review}/send-back {alasan: 5–1000 chars} — returns the candidate to the recruiter at screening. */
	public function sendBack(Request $request, int $review)
	{
		$data = $request->validate(['alasan' => ['required', 'string', 'min:5', 'max:1000']]);
		$failed = ScreeningReview::sendBack($review, (string) $this->nik($request), trim($data['alasan']));
		if ($failed) return $this->jsonFalse($failed[1], $failed[0]);

		return $this->jsonTrue(['message' => 'The candidate was sent back to the recruiter.']);
	}
}
