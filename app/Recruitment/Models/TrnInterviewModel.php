<?php

namespace App\Recruitment\Models;

use App\Recruitment\Enums\CandidateStatus;
use App\Recruitment\Enums\InterviewerRole;
use App\Recruitment\Enums\InterviewRecommendation;
use App\Recruitment\Enums\InterviewStatus;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Table trn_interview in the talent_recruitment database: one interview session (joint or separate). */
class TrnInterviewModel extends ParentModel
{
	protected $fillable = [
		'kode_talent_request', 'kode_candidate', 'waktu_mulai', 'waktu_selesai', 'lokasi', 'link', 'catatan_kandidat',
		'kode_interview_sebelumnya', 'status', 'created_by', 'updated_by',
	];

	protected $casts = [
		'waktu_mulai' => 'datetime:Y-m-d H:i:s',
		'waktu_selesai' => 'datetime:Y-m-d H:i:s',
		'status' => InterviewStatus::class,
	];

	protected $appends = ['metode'];

	public function __construct(array $attributes = [])
	{
		parent::__construct($attributes);
		$this->table = $this->talent_recruitment . 'trn_interview';
	}

	/** offline when there is a location, online when there is a link; not stored. */
	public function getMetodeAttribute(): ?string
	{
		if (filled($this->lokasi)) return 'offline';
		if (filled($this->link)) return 'online';
		return null;
	}

	public function candidate(): BelongsTo
	{
		return $this->belongsTo(TrnCandidateModel::class, 'kode_candidate', 'kode');
	}

	public function previous(): BelongsTo
	{
		return $this->belongsTo(self::class, 'kode_interview_sebelumnya', 'id');
	}

	public function interviewers(): HasMany
	{
		return $this->hasMany(TrnInterviewInterviewerModel::class, 'kode_interview', 'id');
	}

	public function scores(): HasMany
	{
		return $this->hasMany(TrnInterviewScoreModel::class, 'kode_interview', 'id');
	}

	/** The user side's form filler submitted the report and the reviewer approved it: the interview session is over. */
	public function userReportApproved(): bool
	{
		return $this->interviewers()
			->where('peran', InterviewerRole::User->value)
			->where('pengisi_form', true)
			->whereNotNull('form_submitted_at')
			->where('review_status', 'approved')
			->exists();
	}

	/** The interview form (scores, notes, report) can be filled from the invitation on: while scheduled or done. */
	public function acceptsForm(): bool
	{
		return in_array($this->status, [InterviewStatus::Scheduled, InterviewStatus::Done], true);
	}

	/**
	 * Whether the form filler of this side submitted their interview form: a recommendation chosen and every criterion scored.
	 * False when the side has no form filler.
	 */
	public function formComplete(InterviewerRole $role): bool
	{
		$filler = $this->interviewers()->where('peran', $role->value)->where('pengisi_form', true)->first();
		if (!$filler || $filler->rekomendasi === null) return false;

		return !$this->scores()->where('nik', $filler->nik)->whereNull('skor')->exists();
	}

	/** NIKs of the invited users (the user side) of this session. */
	public function userNiks(): array
	{
		return $this->interviewers()->where('peran', InterviewerRole::User->value)->pluck('nik')->all();
	}

	/** The PTK's recruiter (the vacancy's nik_recruiter), the HR interviewer of every session; null when none is assigned. */
	public function recruiterNik(): ?string
	{
		return $this->kode_talent_request
			? TrnJobVacancyModel::where('kode_talent_request', $this->kode_talent_request)->value('nik_recruiter')
			: null;
	}

	/**
	 * Adds an interviewer with the scale and rules of the PTK's interview template. A form filler also gets its active criteria
	 * as empty scores; the reviewer of the user form ($reviews) gets the review link; the others are only invited.
	 */
	public function addInterviewer(string $interviewerNik, InterviewerRole $role, bool $fillsForm, ?string $nik, bool $reviews = false): TrnInterviewInterviewerModel
	{
		$template = MstInterviewTemplateModel::forTalentRequest($this->kode_talent_request);
		$interviewer = $this->interviewers()->create([
			...($template ? ['skor_min' => $template->skor_min, 'skor_max' => $template->skor_max, 'aturan' => $template->rules()] : []),
			'nik' => $interviewerNik,
			'peran' => $role,
			'pengisi_form' => $fillsForm,
			'penyetuju' => $reviews && $role === InterviewerRole::User,
			'created_by' => $nik,
			'updated_by' => $nik,
		]);
		if ($reviews && $role === InterviewerRole::User) $interviewer->issueReviewToken($nik);
		if ($fillsForm) $this->prefillScores($interviewerNik, $template?->activeKriteria() ?? [], $nik);
		// the user fills their form through a link, without login
		if ($fillsForm && $role === InterviewerRole::User) $interviewer->issueFormToken($nik);

		return $interviewer;
	}

	/** The recruiter ($fallback when the PTK has none) joins as the HR interviewer who fills the HR form, once. */
	public function ensureRecruiter(?string $fallback, ?string $nik): void
	{
		$recruiter = $this->recruiterNik() ?: $fallback;
		if (!$recruiter || $this->interviewers()->where('peran', InterviewerRole::Hr->value)->exists()) return;
		if ($this->interviewers()->where('nik', $recruiter)->exists()) return;

		$this->addInterviewer($recruiter, InterviewerRole::Hr, true, $nik);
	}

	/**
	 * The invited users of a scheduled session become $niks, $filler (one of them) the one who fills the user form and $reviewer
	 * (another one) the one who approves or rejects it. Users no longer listed are removed with their (still empty) scores; a
	 * user who stops filling the form loses the criteria, the new filler gets them; a new reviewer gets the review link.
	 * Returns the NIKs added, who are emailed an invitation.
	 *
	 * @param string[] $niks
	 * @return string[]
	 */
	public function syncUsers(array $niks, ?string $filler, ?string $reviewer, ?string $nik): array
	{
		$users = $this->interviewers()->where('peran', InterviewerRole::User->value)->get()->keyBy('nik');
		$niks = array_map('strval', $niks);
		$filler = $filler === null ? null : (string) $filler;
		$reviewer = $reviewer === null ? null : (string) $reviewer;

		foreach ($users as $userNik => $user) {
			// a numeric NIK becomes an int array key
			$userNik = (string) $userNik;
			if (in_array($userNik, $niks, true)) continue;
			$this->scores()->where('nik', $userNik)->delete();
			// composite key: delete through the query, Eloquent's delete() needs a single primary key
			$this->interviewers()->where('nik', $userNik)->delete();
		}

		$added = [];
		// an existing user who becomes the form filler gets the link by email too
		$linked = [];
		foreach ($niks as $userNik) {
			$user = $users->get($userNik);
			if (!$user) {
				$this->addInterviewer($userNik, InterviewerRole::User, $userNik === $filler, $nik, $userNik === $reviewer);
				$added[] = $userNik;
				continue;
			}
			$reviews = $userNik === $reviewer;
			if ($user->penyetuju !== $reviews) {
				// a reviewer who stops reviewing loses the link; the new one gets it
				$user->update(['penyetuju' => $reviews, ...($reviews ? [] : ['review_token_hash' => null, 'review_token' => null]), 'updated_by' => $nik]);
				if ($reviews) $user->issueReviewToken($nik);
			}
			$fills = $userNik === $filler;
			if ($user->pengisi_form === $fills) continue;
			// a user who stops filling the form also loses the link
			$user->update([
				'pengisi_form' => $fills,
				...($fills ? [] : ['form_token_hash' => null, 'form_token' => null]),
				'updated_by' => $nik,
			]);
			$this->scores()->where('nik', $userNik)->delete();
			if ($fills) {
				$this->prefillScores($userNik, MstInterviewTemplateModel::forTalentRequest($this->kode_talent_request)?->activeKriteria() ?? [], $nik);
				$user->issueFormToken($nik);
				$linked[] = $userNik;
			}
		}

		$this->newFormFillers = $linked;

		return $added;
	}

	/** Users of the last syncUsers() who already were invited and now fill the form: they are emailed the link. */
	public array $newFormFillers = [];

	/** The user who fills the user form, or null. */
	public function userFormFiller(): ?TrnInterviewInterviewerModel
	{
		return $this->interviewers()->where('peran', InterviewerRole::User->value)->where('pengisi_form', true)->first();
	}

	/** The user who approves or rejects the user form, or null. */
	public function userFormReviewer(): ?TrnInterviewInterviewerModel
	{
		return $this->interviewers()->where('peran', InterviewerRole::User->value)->where('penyetuju', true)->first();
	}

	/** The user form was submitted and its reviewer approved it. */
	public function userFormApproved(): bool
	{
		$filler = $this->userFormFiller();

		return $filler?->form_submitted_at !== null && $filler->review_status === TrnInterviewInterviewerModel::REVIEW_APPROVED;
	}

	/** The user form link is open: the session is scheduled or done and the link has not expired. */
	public function formLinkOpen(TrnInterviewInterviewerModel $filler): bool
	{
		$expires = $filler->formLinkExpiresAt($this);

		return $this->acceptsForm() && $expires !== null && now(resolve('app_timezone'))->lte($expires);
	}

	/** Picks these criteria for an interviewer, in order, as empty scores (template pre-fill, reschedule copy). */
	public function prefillScores(string $interviewerNik, array $kriteria, ?string $nik): void
	{
		// $kriteria: [id => bobot] (template, reschedule copy)
		foreach ($kriteria as $id => $bobot) {
			$this->scores()->create([
				'nik' => $interviewerNik,
				'kode_kriteria' => $id,
				'bobot' => $bobot,
				'created_by' => $nik,
				'updated_by' => $nik,
			]);
		}
	}

	/**
	 * The candidate proceeds after the joint interview: when it is done, both HR and the user have entered a score,
	 * and a user-side interviewer recommends "lanjut", move a candidate waiting for the user's review to
	 * confirmed_by_user. Called after any of those facts changes (interview, interviewer or score saved).
	 * Does nothing for a candidate who is no longer in process (failed, withdrawn or completed).
	 */
	public function confirmCandidateIfUserApproved(?string $nik): void
	{
		if ($this->status !== InterviewStatus::Done) return;
		// the user form counts once its reviewer approved it
		if (!$this->userFormApproved()) return;

		$approved = $this->interviewers()
			->where('peran', InterviewerRole::User->value)
			->where('rekomendasi', InterviewRecommendation::Lanjut->value)
			->exists();
		if (!$approved || !$this->sideHasScore(InterviewerRole::Hr) || !$this->sideHasScore(InterviewerRole::User)) return;

		$candidate = $this->candidate;
		if ($candidate && $candidate->isInProcess() && $candidate->status === CandidateStatus::WaitingUserReview
			&& !\App\Recruitment\Support\CandidateCosts::missing($candidate, \App\Recruitment\Enums\RecruitmentStep::Interview)) {
			$candidate->confirmByUser($nik);
		}
	}

	/** Whether an interviewer on this side has filled in at least one skor. */
	private function sideHasScore(InterviewerRole $role): bool
	{
		$niks = $this->interviewers()->where('peran', $role->value)->pluck('nik');

		return $this->scores()->whereIn('nik', $niks)->whereNotNull('skor')->exists();
	}

	/**
	 * HR score and user score as percentages: each filled score is normalised by its interviewer's skor_max
	 * (scales differ per interviewer), then averaged per side. A side with no filled scores is null.
	 */
	public function result(): array
	{
		$interviewers = $this->interviewers()->get()->keyBy('nik');
		$sums = [];
		$counts = [];

		foreach ($this->scores()->whereNotNull('skor')->get() as $score) {
			$interviewer = $interviewers->get($score->nik);
			if (!$interviewer || $interviewer->skor_max < 1) continue;

			$side = $interviewer->peran->value;
			$sums[$side] = ($sums[$side] ?? 0) + $score->skor / $interviewer->skor_max;
			$counts[$side] = ($counts[$side] ?? 0) + 1;
		}

		$percentage = fn(string $side) => isset($counts[$side]) ? round($sums[$side] / $counts[$side] * 100, 2) : null;

		return [
			'skor_hr' => $percentage(InterviewerRole::Hr->value),
			'skor_user' => $percentage(InterviewerRole::User->value),
			'rekomendasi' => $interviewers->values()->map(fn($i) => [
				'nik' => $i->nik,
				'peran' => $i->peran,
				'rekomendasi' => $i->rekomendasi,
				...$i->only(TrnInterviewInterviewerModel::REPORT_FIELDS),
			]),
		];
	}
}
