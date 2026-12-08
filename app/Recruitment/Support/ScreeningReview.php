<?php

namespace App\Recruitment\Support;

use App\Recruitment\Enums\CandidateAction;
use App\Recruitment\Enums\RecruitmentStep;
use App\Recruitment\Enums\ScreeningReviewStatus;
use App\Recruitment\Enums\StepProgress;
use App\Recruitment\Jobs\SendEssPush;
use App\Recruitment\Jobs\SendScreeningReviewEmail;
use App\Recruitment\Models\TrnCandidateFormModel;
use App\Recruitment\Models\TrnCandidateModel;
use App\Recruitment\Models\TrnCandidateScreeningReviewModel;
use App\Recruitment\Models\TrnCandidateScreeningReviewerModel;
use Illuminate\Support\Facades\DB;

/**
 * Screening approved by users in MSS (spec 2026-11-04-screening-user-approval-design.md). The recruiter's Confirm opens a review
 * that waits in the Shortlist; the Recruitment Asst. Manager / Manager approves it there and picks the users it goes to (any
 * employees, UAT 2026-12-01). The first of those users to decide decides: an approve passes screening at once, a reject closes the
 * review with the reason typed by the user and leaves the candidate at screening (the Rejected tab) until HR sends the CV again.
 * (The approval levels of spec 2026-11-21 are gone.) The candidate is never emailed about any of it. HR cannot decide for the
 * users; a candidate who leaves the process (withdraw, a failed step, a template edit dropping screening) cancels it.
 */
class ScreeningReview
{
	public const PUSH_CONTEXT = 'screening_review';

	/** The candidate's open review (waiting for the manager or for the users), or null. Screening stays locked while one is open. */
	public static function pending(TrnCandidateModel $candidate): ?TrnCandidateScreeningReviewModel
	{
		return TrnCandidateScreeningReviewModel::where('kode_candidate', $candidate->kode)
			->whereIn('status', [ScreeningReviewStatus::WaitingManager->value, ScreeningReviewStatus::Pending->value])->orderByDesc('id')->first();
	}

	/** The candidate's latest review (any status), or null. */
	public static function latest(TrnCandidateModel $candidate): ?TrnCandidateScreeningReviewModel
	{
		return TrnCandidateScreeningReviewModel::where('kode_candidate', $candidate->kode)->orderByDesc('id')->first();
	}

	/**
	 * The recruiter's Confirm: opens the review, waiting in the Shortlist. The candidate's status stays as it is: waiting_user_review
	 * would let the joint interview confirm them by itself (TrnInterviewModel::confirmCandidateIfUserApproved), without HR's Pass.
	 * Call inside the transaction, with the candidate row locked and no review pending. Returns the review.
	 */
	public static function open(TrnCandidateModel $candidate, ?string $nik, ?string $catatan = null): TrnCandidateScreeningReviewModel
	{
		// UAT 2026-11-30: the CV first waits for the Recruitment Asst. Manager / Manager; the users get it when the manager approves it in the Shortlist (approveBatch)
		$review = TrnCandidateScreeningReviewModel::create([
			'kode_candidate' => $candidate->kode, 'kode_talent_request' => $candidate->kode_talent_request,
			'status' => ScreeningReviewStatus::WaitingManager, 'catatan_screening' => $catatan, 'created_by' => $nik, 'updated_by' => $nik,
		]);
		CandidateHistory::log($candidate, CandidateAction::ScreeningSentToManager, RecruitmentStep::Screening, [
			'note' => 'Waiting for the Recruitment Asst. Manager / Manager', 'reference' => $review->id,
		]);

		return $review;
	}

	/**
	 * Whether the recruiter may still edit the screening notes (UAT 2026-12-02): the candidate is in process, screening is in their
	 * process and undecided, and no review is open (once confirmed the Shortlist reads the review's copy; a send-back opens them again).
	 */
	public static function notesEditable(TrnCandidateModel $candidate): bool
	{
		if (!$candidate->isInProcess() || !$candidate->kode_applied_candidate) return false;
		$step = $candidate->steps()->where('tahapan', RecruitmentStep::Screening->value)->first();

		return $step !== null && $step->hasil === null && !self::pending($candidate);
	}

	/** Most candidates the manager approves at once in the Shortlist (UAT 2026-12-01: one email per user carries all their CVs). */
	public const BATCH_MAX = 3;

	/**
	 * The manager sends a review waiting for them back to the recruiter (Shortlist, UAT 2026-12-01): rejected_manager with the reason;
	 * the recruiter may confirm screening again (a new review) or Fail. Returns null when done, else [http code, message].
	 */
	public static function sendBack(int $reviewId, string $nik, string $alasan): ?array
	{
		return DB::transaction(function () use ($reviewId, $nik, $alasan) {
			$review = TrnCandidateScreeningReviewModel::whereKey($reviewId)->lockForUpdate()->first();
			$candidate = $review ? TrnCandidateModel::whereKey($review->kode_candidate)->lockForUpdate()->first() : null;
			if (!$review || !$candidate) return [404, 'This candidate is not in the Shortlist.'];
			if ($review->status !== ScreeningReviewStatus::WaitingManager) return [409, 'This candidate is no longer waiting in the Shortlist.'];

			$review->update(['status' => ScreeningReviewStatus::RejectedManager, 'manager_by' => $nik, 'manager_at' => now(resolve('app_timezone')),
				'manager_alasan' => $alasan, 'updated_by' => $nik]);
			CandidateHistory::log($candidate, CandidateAction::ScreeningRejectedByManager, RecruitmentStep::Screening, ['note' => $alasan, 'reference' => $review->id]);
			$candidate->refreshStage();

			return null;
		});
	}

	/** Most users the CVs of one Shortlist approval go to. */
	public const USERS_MAX = 10;

	/**
	 * The manager approves 1–3 reviews of one PTK waiting in the Shortlist and picks who gets them (UAT 2026-12-01: any employees,
	 * the PTK's requester and approvers only suggested). Each review goes to those users in MSS (their rows and history); each
	 * user gets one push and one email carrying every CV of the batch. The first of them to decide in MSS decides (decide()).
	 * All or nothing. Returns null when done, else [http code, message].
	 *
	 * @param int[] $reviewIds
	 * @param string[] $userNiks the employees the CVs go to (1..USERS_MAX)
	 */
	public static function approveBatch(array $reviewIds, string $nik, ?string $catatan, array $userNiks): ?array
	{
		$reviewIds = array_values(array_unique(array_map('intval', $reviewIds)));
		if (!$reviewIds || count($reviewIds) > self::BATCH_MAX) return [422, 'Pick 1 to ' . self::BATCH_MAX . ' candidates.'];
		$userNiks = array_values(array_unique(array_filter(array_map(fn($n) => trim((string) $n), $userNiks))));
		if (!$userNiks || count($userNiks) > self::USERS_MAX) return [422, 'Pick 1 to ' . self::USERS_MAX . ' users to send the CVs to.'];
		$unknown = array_diff($userNiks, array_keys(self::names($userNiks)));
		if ($unknown) return [422, 'Unknown employee: ' . implode(', ', $unknown) . '.'];

		return DB::transaction(function () use ($reviewIds, $nik, $catatan, $userNiks) {
			$reviews = TrnCandidateScreeningReviewModel::whereKey($reviewIds)->orderBy('id')->lockForUpdate()->get();
			if ($reviews->count() !== count($reviewIds)) return [404, 'Some of these candidates are not in the Shortlist.'];
			if ($reviews->contains(fn($r) => $r->status !== ScreeningReviewStatus::WaitingManager)) {
				return [409, 'Some of these candidates are no longer waiting in the Shortlist. Reload the page.'];
			}
			$ptk = (string) $reviews->first()->kode_talent_request;
			if ($reviews->contains(fn($r) => (string) $r->kode_talent_request !== $ptk)) return [422, 'Approve candidates of one PTK at a time.'];

			$candidates = TrnCandidateModel::whereKey($reviews->pluck('kode_candidate')->all())->lockForUpdate()->get()->keyBy('kode');
			foreach ($reviews as $review) {
				$candidate = $candidates[$review->kode_candidate] ?? null;
				if (!$candidate?->isInProcess()) return [409, ($candidate?->fullName() ?? $review->kode_candidate) . ' is no longer in process.'];
			}
			// peran tells the PTK's creator and approvers apart from other employees; there are no levels any more (first decides)
			$ptkUsers = TalentRequest::screeningUsers($ptk);
			$users = [];
			foreach ($userNiks as $userNik) $users[$userNik] = $ptkUsers[$userNik] ?? TrnCandidateScreeningReviewerModel::USER;

			$now = now(resolve('app_timezone'));
			$names = self::names(array_keys($users));
			foreach ($reviews as $review) {
				$candidate = $candidates[$review->kode_candidate];
				$review->update(['status' => ScreeningReviewStatus::Pending, 'released_at' => $now, 'manager_by' => $nik, 'manager_at' => $now,
					'manager_alasan' => $catatan, 'updated_by' => $nik]);
				CandidateHistory::log($candidate, CandidateAction::ScreeningApprovedByManager, RecruitmentStep::Screening, ['note' => $catatan, 'reference' => $review->id]);
				foreach ($users as $userNik => $peran) {
					TrnCandidateScreeningReviewerModel::create([
						// level 2 for everyone: each of them decides alone (an older MSS build reads level 2 as "can decide")
						'id_review' => $review->id, 'nik' => $userNik, 'peran' => $peran, 'level' => 2, 'created_at' => $now,
					]);
				}
				CandidateHistory::log($candidate, CandidateAction::ScreeningSentToUser, RecruitmentStep::Screening, [
					'note' => implode(', ', array_map(fn($n) => $names[$n] ?? $n, array_keys($users))), 'reference' => $review->id,
				]);
				$candidate->refreshStage();
			}

			$first = $candidates[$reviews->first()->kode_candidate];
			$posisi = CandidateEmails::position($first);
			$subtitle = $reviews->count() === 1
				? "{$first->fullName()} for $posisi is waiting for your approval."
				: "{$reviews->count()} candidates for $posisi are waiting for your approval.";
			self::push(array_keys($users), 'Candidate Approval', $subtitle, $reviews->first()->id, $nik, true);
			self::emailBatch($reviews->pluck('id')->all(), array_keys($users));

			return null;
		});
	}

	/**
	 * The Shortlist (UAT 2026-12-01): reviews waiting for the manager whose candidate is still in process, grouped by PTK (the
	 * longest waiting first), with the PTK, its users, its SLA and each candidate's profile and screening notes.
	 */
	public static function shortlist(?string $search = null): array
	{
		$reviews = TrnCandidateScreeningReviewModel::with('candidate.appliedCandidate')
			->where('status', ScreeningReviewStatus::WaitingManager->value)->orderBy('created_at')->orderBy('id')->get()
			->filter(fn($r) => $r->candidate?->isInProcess())->values();

		return self::groups($reviews, $search, false);
	}

	/**
	 * The Shortlist's "Sent to users" history (UAT 2026-12-01): every review the manager sent to users (released) for a PTK that is
	 * still active (not rejected, cancelled or closed), grouped by PTK (the latest sent first, newest first inside), with who sent
	 * it, the users and each one's decision, and the outcome.
	 */
	public static function sentHistory(?string $search = null): array
	{
		$finished = TalentRequest::select(TalentRequest::query())
			->whereIn('r.kode', TrnCandidateScreeningReviewModel::whereNotNull('released_at')->distinct()->pluck('kode_talent_request')->all())
			->get()->filter(fn($p) => in_array($p->status, TalentRequest::FINISHED, true))->pluck('kode')->all();
		$reviews = TrnCandidateScreeningReviewModel::with(['candidate.appliedCandidate', 'reviewers'])
			->whereNotNull('released_at')->whereNotIn('kode_talent_request', $finished)
			->orderByDesc('released_at')->orderByDesc('id')->get()
			->filter(fn($r) => $r->candidate)->values();

		return self::groups($reviews, $search, true);
	}

	/** Shortlist / history rows grouped by PTK; $sent adds what was sent, to whom and the outcome to each candidate. */
	private static function groups(\Illuminate\Support\Collection $reviews, ?string $search, bool $sent): array
	{
		if ($reviews->isEmpty()) return [];

		$kodes = $reviews->pluck('kode_talent_request')->filter()->unique()->values()->all();
		$ptks = TalentRequest::select(TalentRequest::query())->whereIn('r.kode', $kodes)->get()->keyBy('kode');
		$sla = PtkSla::of($ptks->values());
		$hrMaster = resolve('db_prefix') . resolve('db_hr_master');
		$provinces = DB::table($hrMaster . 'mst_provinsi')->whereIn('kode', $reviews->pluck('candidate.kode_domisili')->filter()->unique()->all())->pluck('nama', 'kode');
		$positions = DB::table($hrMaster . 'mst_posisi')->whereIn('kode', $reviews->map(fn($r) => $r->candidate->appliedCandidate?->kode_posisi)->filter()->unique()->all())->pluck('nama', 'kode');
		$names = self::names([
			...$reviews->pluck('created_by')->all(), ...$reviews->pluck('manager_by')->all(), ...$reviews->pluck('diputuskan_by')->all(),
			...($sent ? $reviews->flatMap(fn($r) => $r->reviewers->pluck('nik'))->all() : []),
		]);
		$search = mb_strtolower(trim((string) $search));

		return $reviews->groupBy('kode_talent_request')->map(function ($group, $kode) use ($ptks, $sla, $provinces, $positions, $names, $sent) {
			$ptk = $ptks[$kode] ?? null;
			$users = TalentRequest::screeningUsers((string) $kode);
			$userNames = self::names(array_keys($users));

			return [
				'kode' => $kode,
				'posisi' => $ptk?->posisi_nama,
				'department' => $ptk?->department_nama,
				'lokasi' => $ptk?->lokasi_nama,
				'jumlah_kebutuhan' => $ptk ? (int) $ptk->jumlah_kebutuhan : null,
				'sla' => $sla[$kode] ?? null,
				'users' => collect($users)->map(fn($peran, $nik) => ['nik' => $nik, 'nama' => $userNames[$nik] ?? null, 'peran' => $peran])->values()->all(),
				'oldest_at' => $group->first()->created_at?->format('Y-m-d H:i:s'),
				'candidates' => $group->map(function ($review) use ($provinces, $positions, $names, $sent) {
					$candidate = $review->candidate;
					$applied = $candidate->appliedCandidate;
					// the apply form's last position / company, else the latest job experience (an HR-sourced candidate has no application)
					$job = $candidate->jobExperiences()->orderByDesc('tanggal_mulai')->first();

					return [
						'review_id' => $review->id,
						'kode_candidate' => $candidate->kode,
						'has_profile_form' => $applied !== null,
						'nama' => $candidate->fullName(),
						'posisi_terakhir' => $applied?->posisi_pengalaman ?: ($applied?->kode_posisi ? ($positions[$applied->kode_posisi] ?? null) : null) ?: $job?->posisi_terakhir,
						'perusahaan_terakhir' => $applied?->perusahaan_terakhir ?: $job?->nama_perusahaan,
						'pendidikan_terakhir' => $applied?->pendidikan_terakhir,
						'is_fresh_graduate' => (bool) $candidate->is_fresh_graduate,
						'tahun_pengalaman' => $candidate->tahun_pengalaman,
						'domisili' => $candidate->kode_domisili ? ($provinces[$candidate->kode_domisili] ?? null) : null,
						'catatan_screening' => $review->catatan_screening,
						'confirmed_by' => $review->created_by,
						'confirmed_by_nama' => $names[$review->created_by] ?? null,
						'confirmed_at' => $review->created_at?->format('Y-m-d H:i:s'),
						'has_cv' => (bool) $candidate->cv_url,
						...($sent ? [
							'status' => $review->status->value,
							'sent_at' => $review->released_at?->format('Y-m-d H:i:s'),
							'sent_by' => $review->manager_by,
							'sent_by_nama' => $names[$review->manager_by] ?? null,
							'catatan_manager' => $review->manager_alasan,
							'users' => $review->reviewers->map(fn($u) => [
								'nik' => $u->nik, 'nama' => $names[$u->nik] ?? null, 'peran' => $u->peran, 'label' => $u->levelLabel(),
								'keputusan' => $u->keputusan, 'diputuskan_at' => $u->diputuskan_at?->format('Y-m-d H:i:s'),
							])->values()->all(),
							'diputuskan_by_nama' => $review->diputuskan_by ? ($names[$review->diputuskan_by] ?? null) : null,
							'diputuskan_at' => $review->diputuskan_at?->format('Y-m-d H:i:s'),
							'alasan' => $review->alasan,
						] : []),
					];
				})->values()->all(),
			];
		})->filter(fn($g) => $search === '' || str_contains(mb_strtolower(implode(' ', [
			$g['kode'], $g['posisi'], $g['department'], $g['lokasi'], ...array_column($g['candidates'], 'nama'),
		])), $search))->values()->all();
	}

	/**
	 * A user's decision from MSS. Returns null when done, else [http code, message, data] (403 not one of the users, 409 already
	 * decided / candidate out of process / screening no longer open, 422 forms no longer confirmed).
	 */
	public static function decide(int $reviewId, string $nik, bool $approve, ?string $alasan): ?array
	{
		return DB::transaction(function () use ($reviewId, $nik, $approve, $alasan) {
			$review = TrnCandidateScreeningReviewModel::whereKey($reviewId)->lockForUpdate()->first();
			if (!$review) return [404, 'This candidate approval does not exist.', ['reason' => 'not_found']];
			if (!$review->hasReviewer($nik)) return [403, 'You are not one of the users of this candidate approval.', ['reason' => 'not_reviewer']];
			if (!$review->isPending()) {
				return [409, 'This candidate approval has already been decided.', [
					'reason' => $review->status === ScreeningReviewStatus::Cancelled ? 'cancelled' : 'already_decided',
					'status' => $review->status->value,
					'diputuskan_by' => $review->diputuskan_by,
					'diputuskan_by_nama' => $review->diputuskan_by ? (self::names([$review->diputuskan_by])[$review->diputuskan_by] ?? null) : null,
				]];
			}

			/** @var TrnCandidateScreeningReviewerModel $mine */
			$mine = $review->reviewers()->where('nik', $nik)->first();
			if ($mine->keputusan !== null) {
				return [409, 'You have already decided this candidate approval.', ['reason' => 'already_decided_by_you', 'status' => $review->status->value, 'keputusan' => $mine->keputusan]];
			}

			$candidate = TrnCandidateModel::whereKey($review->kode_candidate)->lockForUpdate()->first();
			$row = $candidate?->steps()->where('tahapan', RecruitmentStep::Screening->value)->first();
			if (!$candidate || !$candidate->isInProcess() || !$row || $row->hasil !== null) {
				return [409, 'This candidate is no longer waiting at screening.', ['reason' => 'not_in_process']];
			}
			if ($approve) {
				if ($candidate->stepBlockers(RecruitmentStep::Screening)) return [409, 'Screening is not open for this candidate.', ['reason' => 'not_open']];
				$open = $candidate->forms()->where('tahapan', RecruitmentStep::Screening->value)->get()
					->filter(fn($form) => $candidate->formStatus($form) !== TrnCandidateFormModel::CONFIRMED)
					->map(fn($form) => $form->jenis_form?->value ?? $form->kode_form)->values()->all();
				if ($open) return [422, 'HR has to confirm the screening forms again first.', ['reason' => 'forms_open', 'missing' => $open]];
			}

			$now = now(resolve('app_timezone'));
			$alasan = $approve ? null : trim((string) $alasan);
			$mine->update(['keputusan' => $approve ? 'approved' : 'rejected', 'diputuskan_at' => $now]);

			// the first user to decide decides, approve or reject (UAT 2026-12-01; the approval levels are gone)
			$review->update([
				'status' => $approve ? ScreeningReviewStatus::Approved : ScreeningReviewStatus::Rejected,
				'diputuskan_by' => $nik, 'diputuskan_at' => $now, 'alasan' => $alasan, 'updated_by' => $nik,
			]);
			CandidateHistory::log($candidate, $approve ? CandidateAction::ScreeningApprovedByUser : CandidateAction::ScreeningRejectedByUser,
				RecruitmentStep::Screening, ['note' => $alasan, 'reference' => $review->id]);
			// a reject leaves the candidate at screening, in the Rejected tab; HR may send the CV to the users again (a new review)
			if ($approve) {
				$row->update([
					'hasil' => StepProgress::Passed, 'kode_alasan' => null, 'catatan' => null,
					'diputuskan_by' => $nik, 'diputuskan_at' => $now, 'updated_by' => $nik,
				]);
				$candidate->recalculateRecruitmentStatus($nik);
			}

			$others = $review->reviewers()->where('nik', '!=', $nik)->pluck('nik')->all();
			$name = self::names([$nik])[$nik] ?? $nik;
			self::push($others, 'Candidate Approval', "{$candidate->fullName()} was " . ($approve ? 'approved' : 'rejected') . " by $name.", $review->id, $nik, false);
			self::email($review->id, ['recruiter'], SendScreeningReviewEmail::DECIDED);

			return null;
		});
	}

	/**
	 * Cancels the candidate's pending review (the candidate left the process, or a template edit removed screening), logs it and
	 * tells its users in MSS. Call inside the action's transaction. Nothing when no review is pending.
	 */
	public static function cancel(TrnCandidateModel $candidate, ?string $nik, string $why): void
	{
		$review = self::pending($candidate);
		if (!$review) return;

		$review->update(['status' => ScreeningReviewStatus::Cancelled, 'updated_by' => $nik]);
		CandidateHistory::log($candidate, CandidateAction::ScreeningReviewCancelled, RecruitmentStep::Screening, [
			'system' => true, 'note' => $why, 'reference' => $review->id, 'from' => null, 'to' => null,
		]);
		self::push($review->reviewers()->pluck('nik')->all(), 'Candidate Approval',
			"The approval of {$candidate->fullName()} is no longer needed.", $review->id, (string) $nik, false);
	}

	/**
	 * The review as HRIS and MSS show it. $internal adds the internal notes (UAT 2026-12-01): the recruiter's screening notes and
	 * the recruitment manager's decision. Pass true only for the recruiter who wrote them or a holder of recruitment_shortlist.approve (see
	 * mayReadNotes); MSS never gets them.
	 */
	public static function present(?TrnCandidateScreeningReviewModel $review, bool $internal = false): ?array
	{
		if (!$review) return null;
		$reviewers = $review->reviewers()->get();
		$names = self::names([...$reviewers->pluck('nik')->all(), $review->created_by, $review->diputuskan_by]);

		$manager = $review->manager_by ? (self::names([$review->manager_by])[$review->manager_by] ?? null) : null;

		return [
			'id' => $review->id,
			'status' => $review->status->value,
			// sent to the users (after the manager approved); before that, when HR confirmed
			'sent_at' => ($review->released_at ?? $review->created_at)?->format('Y-m-d H:i:s'),
			'confirmed_at' => $review->created_at?->format('Y-m-d H:i:s'),
			'released_at' => $review->released_at?->format('Y-m-d H:i:s'),
			...($internal ? [
				'catatan_screening' => $review->catatan_screening,
				'manager_by' => $review->manager_by,
				'manager_by_nama' => $manager,
				'manager_at' => $review->manager_at?->format('Y-m-d H:i:s'),
				'manager_alasan' => $review->manager_alasan,
			] : []),
			'sent_by' => $review->created_by,
			'sent_by_nama' => $names[$review->created_by] ?? null,
			'users' => $reviewers->map(fn($r) => [
				'nik' => $r->nik, 'nama' => $names[$r->nik] ?? null, 'peran' => $r->peran,
				'level' => (int) $r->level, 'label' => $r->levelLabel(),
				'keputusan' => $r->keputusan, 'diputuskan_at' => $r->diputuskan_at?->format('Y-m-d H:i:s'),
			])->values()->all(),
			'diputuskan_by' => $review->diputuskan_by,
			'diputuskan_by_nama' => $review->diputuskan_by ? ($names[$review->diputuskan_by] ?? null) : null,
			'diputuskan_at' => $review->diputuskan_at?->format('Y-m-d H:i:s'),
			'alasan' => $review->alasan,
		];
	}

	/** May the caller read a review's internal notes: the recruiter who confirmed it, or a holder of recruitment_shortlist.approve. */
	public static function mayReadNotes(?TrnCandidateScreeningReviewModel $review, \Illuminate\Http\Request $request): bool
	{
		if (!$review) return false;
		$nik = (string) $request->attributes->get('nik');

		return ($nik !== '' && $nik === (string) $review->created_by) || app(RecruiterScope::class)->approvesScreening($request);
	}

	/** [nik => nama] from mst_biodata. */
	public static function names(array $niks): array
	{
		$niks = array_values(array_unique(array_filter(array_map('strval', $niks))));
		if (!$niks) return [];

		return DB::table(resolve('db_prefix') . resolve('db_hr_master') . 'mst_biodata')->whereIn('nik', $niks)->pluck('nama', 'nik')->all();
	}

	/** Queues an MSS notification to [niks] (not the actor) once the transaction commits. */
	private static function push(array $niks, string $title, string $subtitle, int $reviewId, ?string $actor, bool $push): void
	{
		$niks = array_values(array_diff(array_unique(array_filter(array_map('strval', $niks))), [(string) $actor]));
		if (!$niks) return;
		DB::afterCommit(function () use ($niks, $title, $subtitle, $reviewId, $actor, $push) {
			SendEssPush::dispatch($niks, $title, $subtitle, ['type' => self::PUSH_CONTEXT, 'id' => (string) $reviewId], (string) $actor, $push);
			AfterResponse::workQueue();
		});
	}

	/** Queues one email per user for a Shortlist batch (every CV of the batch attached) once the transaction commits. */
	private static function emailBatch(array $reviewIds, array $niks): void
	{
		DB::afterCommit(function () use ($reviewIds, $niks) {
			foreach ($niks as $to) SendScreeningReviewEmail::dispatch($reviewIds, (string) $to, SendScreeningReviewEmail::SENT);
			AfterResponse::workQueue();
		});
	}

	/** Queues one email per recipient (a NIK, or 'recruiter' = the PTK's recruiter) once the transaction commits. */
	private static function email(int $reviewId, array $recipients, string $kind): void
	{
		DB::afterCommit(function () use ($reviewId, $recipients, $kind) {
			foreach ($recipients as $to) SendScreeningReviewEmail::dispatch($reviewId, (string) $to, $kind);
			AfterResponse::workQueue();
		});
	}
}
