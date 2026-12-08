<?php

namespace App\Http\Controllers;

use App\Services\ScreeningReviewReader;
use Illuminate\Http\Client\Response;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * MSS "Candidate Approval": the screening approvals of the logged-in employee (spec
 * api-portal-recruitment/docs/superpowers/specs/2026-11-04-screening-user-approval-design.md). HR's Pass on screening sends the
 * CV to the PTK's creator and approvers; the first one to approve or reject decides it. The data lives in
 * api-portal-recruitment. The list is read from its tables by ScreeningReviewReader; the detail, the CV and the decision are
 * forwarded to its /internal/screening-reviews routes (header X-Internal-Key, the caller's NIK from the token), which decide who
 * may see or decide what, and this controller maps their `reason` codes to messages.
 */
class ScreeningReviewController extends BaseController
{
	/** Portal reason code => domain message key. */
	private const REASONS = [
		'not_found' => 'candidate_approval_not_found_4f1a2b',
		'not_reviewer' => 'you_are_not_a_user_of_this_candidate_approval_8c3d1e',
		'already_decided' => 'this_candidate_approval_has_already_been_decided_by_value_2b7e90',
		'already_decided_by_you' => 'you_have_already_decided_this_candidate_approval_a41c7d',
		'cancelled' => 'this_candidate_approval_is_no_longer_needed_6d0f3c',
		'not_in_process' => 'this_candidate_is_no_longer_waiting_at_screening_91ac4e',
		'not_open' => 'this_candidate_is_no_longer_waiting_at_screening_91ac4e',
		'forms_open' => 'hr_has_to_confirm_the_screening_forms_again_first_e5b812',
		'alasan_invalid' => 'please_type_the_reason_for_rejecting_at_least_5_characters_3f9a07',
	];

	/** GET /screening_review?status=pending|decided&page=&limit= — newest first, with `counts` {pending, decided}. */
	public function index(Request $request, ScreeningReviewReader $reader): mixed
	{
		$limit = min(50, max(1, (int) $request->query('limit', 20)));
		$page = max(1, (int) $request->query('page', 1));
		$result = $reader->list($this->nik($request), $request->query('status') === 'decided' ? 'decided' : 'pending', $page, $limit);

		return $this->jsonTrue([
			'message' => __('domain.ok_565339'),
			'data' => $result['data'],
			'counts' => $result['counts'],
			'current_page' => $page,
			'total_page' => (int) max(1, ceil($result['total'] / $limit)),
			'total' => $result['total'],
		]);
	}

	/** GET /screening_review/{id} — the candidate's summary, the approval and `can_decide`. */
	public function show(Request $request, int $id): mixed
	{
		$response = $this->portal('get', "/internal/screening-reviews/$id", ['nik' => $this->nik($request)]);

		return $this->jsonTrue(['message' => __('domain.ok_565339'), 'data' => $response->json('data') ?? []]);
	}

	/** GET /screening_review/{id}/cv — the CV as PDF bytes (not encrypted). */
	public function cv(Request $request, int $id): mixed
	{
		$response = $this->portal('get', "/internal/screening-reviews/$id/cv", ['nik' => $this->nik($request)]);

		return response($response->body(), 200, [
			'Content-Type' => 'application/pdf',
			'Content-Disposition' => "inline; filename=\"cv-$id.pdf\"",
		]);
	}

	/** PUT /screening_review/{id}/approve — screening passes; the candidate goes on to the next step. */
	public function approve(Request $request, int $id): mixed
	{
		$response = $this->portal('post', "/internal/screening-reviews/$id/approve", ['nik' => $this->nik($request)]);

		// approval 1 only records its approval: the portal answers a review that is still pending (approval 2 has to decide)
		$waiting = $response->json('data.status') === 'pending';

		return $this->jsonTrue([
			'message' => __('domain.' . ($waiting ? 'your_approval_was_recorded_waiting_for_approval_2_d83f10' : 'candidate_approved_7a2c51')),
			'data' => $response->json('data') ?? [],
		]);
	}

	/** PUT /screening_review/{id}/reject {alasan} — the candidate fails, with the typed reason (5–1000 characters). */
	public function reject(Request $request, int $id): mixed
	{
		$alasan = trim((string) $request->input('alasan'));
		if (mb_strlen($alasan) < 5 || mb_strlen($alasan) > 1000) {
			return $this->jsonFalse(['message' => __('domain.' . self::REASONS['alasan_invalid']), 'data' => ['reason' => 'alasan_invalid']], 400);
		}
		$response = $this->portal('post', "/internal/screening-reviews/$id/reject", ['nik' => $this->nik($request), 'alasan' => $alasan]);

		return $this->jsonTrue(['message' => __('domain.candidate_rejected_0d4e88'), 'data' => $response->json('data') ?? []]);
	}

	private function nik(Request $request): string
	{
		return (string) ($request->attributes->get('nik') ?? $this->getNik($request->bearerToken()));
	}

	/** Calls the portal; answers the caller (and exits) with a localized message when it is off, down or refuses. */
	private function portal(string $method, string $path, array $data): Response
	{
		$url = rtrim((string) config('services.portal_recruitment.url'), '/');
		$key = (string) config('services.portal_recruitment.internal_key');
		if ($url === '' || $key === '') {
			Log::error('Screening review: PORTAL_RECRUITMENT_URL or INTERNAL_API_KEY is not set.');
			$this->jsonFalse(__('domain.candidate_approval_is_not_available_right_now_c81b4d'), 503);
		}

		try {
			$client = Http::withHeaders(['X-Internal-Key' => $key, 'User-Agent' => 'api-employee-self-service'])->acceptJson()->timeout(30);
			$response = $method === 'get' ? $client->get($url . $path, $data) : $client->post($url . $path, $data);
		} catch (Throwable $e) {
			Log::error("Screening review: portal unreachable: {$e->getMessage()}", ['path' => $path]);
			$this->jsonFalse(__('domain.candidate_approval_is_not_available_right_now_c81b4d'), 503);
		}

		if ($response->successful()) return $response;

		$reason = (string) $response->json('data.reason');
		if (isset(self::REASONS[$reason])) {
			$name = (string) ($response->json('data.diputuskan_by_nama') ?? '-');
			$this->jsonFalse([
				'message' => __('domain.' . self::REASONS[$reason], ['arg1' => $name]),
				'data' => array_filter(['reason' => $reason, 'status' => $response->json('data.status'), 'diputuskan_by_nama' => $response->json('data.diputuskan_by_nama')], fn($v) => $v !== null),
			], $response->status());
		}
		// Only the CV download has a reason-less 404 of its own ("no CV file"); elsewhere it is the portal's InternalKey refusing a wrong key or route.
		if ($response->status() === 404 && str_ends_with($path, '/cv')) $this->jsonFalse(__('domain.candidate_cv_not_found_b6e2d9'), 404);

		Log::error("Screening review: portal answered {$response->status()}", ['path' => $path, 'body' => mb_substr($response->body(), 0, 500)]);
		$this->jsonFalse(__('domain.candidate_approval_is_not_available_right_now_c81b4d'), 502);
	}
}
