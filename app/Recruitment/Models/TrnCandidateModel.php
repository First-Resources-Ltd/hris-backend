<?php

namespace App\Recruitment\Models;

use App\Recruitment\Enums\CandidateAction;
use App\Recruitment\Enums\CandidateForm;
use App\Recruitment\Enums\CandidateStage;
use App\Recruitment\Enums\CandidateStatus;
use App\Recruitment\Enums\DocumentAdministrationStatus;
use App\Recruitment\Enums\DocumentStatus;
use App\Recruitment\Enums\McuResult;
use App\Recruitment\Enums\RecruitmentStatus;
use App\Recruitment\Enums\RecruitmentStep;
use App\Recruitment\Enums\ScreeningReviewStatus;
use App\Recruitment\Enums\StepProgress;
use App\Recruitment\Models\Concerns\GeneratesMonthlyKode;
use App\Recruitment\Support\CandidateHistory;
use App\Recruitment\Support\ScreeningReview;
use App\Recruitment\Support\TalentRequest;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * Table trn_candidate in the talent_recruitment database. A row is HR's pick: the shortlisted applicant copied here.
 * kode: CAND + YYYYMM + 4-digit monthly counter.
 */
class TrnCandidateModel extends ParentModel
{
	use GeneratesMonthlyKode;

	public const KODE_PREFIX = 'CAND';

	/** Applicant fields copied into a candidate when HR picks them. */
	public const COPIED_FROM_APPLICANT = [
		'kode_talent_request', 'kode_sumber_kandidat', 'nama_depan', 'nama_belakang', 'no_hp', 'email', 'kode_domisili',
		'is_fresh_graduate', 'tahun_pengalaman', 'kode_posisi', 'cv_url',
	];

	protected $primaryKey = 'kode';
	protected $keyType = 'string';
	public $incrementing = false;

	protected $fillable = [
		'kode', 'kode_applied_candidate', 'sumber', 'kode_sumber_kandidat', 'kode_talent_request', 'kode_perusahaan', 'kode_lokasi_payroll', 'kode_tingkat_jabatan', 'kode_template_gaji', 'tanggal_bergabung', 'tanggal_bergabung_mcu', 'kode_tipe_ptkp', 'kode_recruitment_template', 'kode_poh', 'nomor_mcu', 'nama_depan', 'nama_belakang', 'no_hp', 'email',
		'kode_domisili', 'is_fresh_graduate', 'tahun_pengalaman', 'kode_posisi', 'cv_url', 'status', 'status_rekrutmen',
		'kode_alasan_withdraw', 'confirmed_at', 'active', 'portal_submitted_at', 'created_by', 'updated_by',
	];

	protected $casts = [
		'tanggal_bergabung' => 'date:Y-m-d',
		// the join date updated at the MCU step; the onboarding starts from it (tanggal_bergabung stays the offer's)
		'tanggal_bergabung_mcu' => 'date:Y-m-d',
		'is_fresh_graduate' => 'boolean',
		'tahun_pengalaman' => \App\Recruitment\Casts\YearsOfExperience::class,
		'status' => CandidateStatus::class,
		'status_rekrutmen' => RecruitmentStatus::class,
		'tahap' => CandidateStage::class,
		'tahap_at' => 'datetime:Y-m-d H:i:s',
		'confirmed_at' => 'datetime:Y-m-d H:i:s',
		'active' => 'boolean',
		'portal_submitted_at' => 'datetime:Y-m-d H:i:s',
	];

	public function __construct(array $attributes = [])
	{
		parent::__construct($attributes);
		$this->table = $this->talent_recruitment . 'trn_candidate';
	}

	/**
	 * The Portal 2 account's deletion countdown follows status_rekrutmen, whatever changed it (a step result,
	 * withdraw, release, a reopen): failed or withdrawn starts it, any other status cancels it. It runs in the same
	 * transaction as the status change.
	 */
	protected static function booted(): void
	{
		static::saved(function (self $candidate) {
			if ($candidate->wasChanged('status_rekrutmen')) $candidate->syncAccountDeletion();
			// leaving the process (withdraw, a failed step, release) ends a screening still waiting for the PTK's users
			if ($candidate->wasChanged('status_rekrutmen') && $candidate->status_rekrutmen !== RecruitmentStatus::InProcess) {
				ScreeningReview::cancel($candidate, $candidate->updated_by, "The candidate is {$candidate->status_rekrutmen->value}.");
				// and a psikotes retest request still waiting for the recruitment manager (UAT 2026-11-30)
				TrnPsikotesRetestRequestModel::where('kode_candidate', $candidate->kode)->where('status', TrnPsikotesRetestRequestModel::PENDING)
					->update(['status' => TrnPsikotesRetestRequestModel::CANCELLED, 'decided_catatan' => "The candidate is {$candidate->status_rekrutmen->value}."]);
			}
			// the stage follows these three wherever they are saved (a reopen and the MCU correction too)
			if ($candidate->wasChanged(['status', 'status_rekrutmen', 'confirmed_at'])) $candidate->refreshStage();
		});
	}

	/**
	 * The tab of the recruitment screen this candidate is in: closed (released, failed or withdrawn), hired (every step passed),
	 * else the first unfinished step of the current stage (in the enum's order inside the stage).
	 */
	public function computeStage(): CandidateStage
	{
		if ($this->status === CandidateStatus::Released || in_array($this->status_rekrutmen, [RecruitmentStatus::Failed, RecruitmentStatus::Withdrawn], true)) {
			return CandidateStage::Closed;
		}
		if ($this->status_rekrutmen === RecruitmentStatus::Completed) return CandidateStage::Hired;

		$current = $this->currentSteps();

		return $current ? CandidateStage::ofStep($current[0]) : CandidateStage::Hired;
	}

	/**
	 * The steps the candidate is working on: the unfinished steps of the first stage that has not passed, in the enum's order.
	 * Empty when every stage passed.
	 *
	 * @return RecruitmentStep[]
	 */
	public function currentSteps(): array
	{
		foreach ($this->stages() as $stage) {
			if (!$stage['passed']) {
				return array_values(array_map(fn($row) => $row['tahapan'], array_filter($stage['steps'], fn($row) => $row['progress'] !== StepProgress::Passed)));
			}
		}

		return [];
	}

	/**
	 * The process in stages: [{urutan, open, passed, steps: [{tahapan, progress, own_progress, latest_id, forms: [...]}]}].
	 * A stage is open when every stage before it passed; it passed when all its steps passed. A step passes when its own result
	 * passed and HR confirmed every form on it.
	 */
	public function stages(): array
	{
		$order = array_flip(array_map(fn(RecruitmentStep $step) => $step->value, RecruitmentStep::cases()));
		$forms = $this->forms()->get()->groupBy(fn($form) => $form->tahapan->value);

		$stages = [];
		$open = true;
		foreach ($this->steps()->get()->groupBy('urutan')->sortKeys() as $urutan => $rows) {
			$steps = $rows->sortBy(fn($row) => $order[$row->tahapan->value] ?? 99)->map(function ($row) use ($forms) {
				$own = $this->ownStepProgress($row->tahapan, $row);
				$stepForms = ($forms->get($row->tahapan->value) ?? collect())->map(fn($form) => $this->presentForm($form))->values()->all();
				$unconfirmed = array_filter($stepForms, fn($form) => $form['status'] !== TrnCandidateFormModel::CONFIRMED);

				return [
					'tahapan' => $row->tahapan,
					'progress' => $own['progress'] === StepProgress::Passed && $unconfirmed ? StepProgress::InProgress : $own['progress'],
					'own_progress' => $own['progress'],
					'latest_id' => $own['id'],
					'forms' => $stepForms,
				];
			})->values()->all();
			$passed = !array_filter($steps, fn($row) => $row['progress'] !== StepProgress::Passed);
			$stages[] = ['urutan' => (int) $urutan, 'open' => $open, 'passed' => $passed, 'steps' => $steps];
			$open = $open && $passed;
		}

		return $stages;
	}

	/**
	 * Why the step cannot start yet: the unfinished steps of the stages before it ([] when its stage is open). A step that is not
	 * in the process answers [$step].
	 */
	public function stepBlockers(RecruitmentStep $step): array
	{
		$missing = [];
		foreach ($this->stages() as $stage) {
			if (in_array($step, array_column($stage['steps'], 'tahapan'), true)) return $missing;
			foreach ($stage['steps'] as $row) {
				if ($row['progress'] !== StepProgress::Passed) $missing[] = $row['tahapan']->value;
			}
		}

		return [$step->value];
	}

	/** The step a form of this candidate belongs to, or null when the form is not in their process. */
	public function stepOfForm(CandidateForm $form): ?RecruitmentStep
	{
		return $this->forms()->where('jenis_form', $form->value)->first()?->tahapan;
	}

	/**
	 * Copies the PTK's recruitment template into the candidate's steps and forms (HR's pick). The profile form comes with the
	 * application, so it starts as submitted (at the time of the application); the others are filled in by the candidate in
	 * Portal 2.
	 */
	public function copyProcess(MstRecruitmentTemplateModel $template, ?string $nik, ?string $appliedAt): void
	{
		// the template stays linked: its later edits reach this candidate while in process (CandidateProcessSync)
		$this->forceFill(['kode_recruitment_template' => $template->kode])->saveQuietly();
		foreach ($template->steps()->with('forms')->get() as $step) {
			$this->steps()->create(['tahapan' => $step->tahapan, 'urutan' => $step->urutan, 'created_by' => $nik, 'updated_by' => $nik]);
			foreach ($step->forms as $form) {
				$fromApplication = $form->jenis_form === CandidateForm::ProfileForm;
				$this->forms()->create([
					'jenis_form' => $form->jenis_form, 'kode_form' => $form->kode_form, 'tahapan' => $step->tahapan,
					'submitted_at' => $fromApplication ? ($appliedAt ?? now(resolve('app_timezone'))) : null,
					'created_by' => $nik, 'updated_by' => $nik,
				]);
			}
		}
	}

	/**
	 * When the form was last submitted, read from where it lives: the profile form here, the application
	 * form = the Portal 2 submit, the C&B form = the candidate's own C&B form. The administration form has no single submission.
	 * A custom form (no jenis_form) keeps its submission here, like the profile form.
	 */
	public function formSubmittedAt(TrnCandidateFormModel $form): ?string
	{
		$at = match ($form->jenis_form) {
			CandidateForm::ProfileForm, null => $form->submitted_at,
			CandidateForm::ApplicationForm => $this->portal_submitted_at,
			CandidateForm::CnbForm => $this->cnb?->submitted_at,
			CandidateForm::AdministrationForm => null,
		};

		return $at?->format('Y-m-d H:i:s');
	}

	/**
	 * not_started | submitted | confirmed | rejected. A decision counts for the submission HR looked at: a new submission after it
	 * is `submitted` again. A rejected form waits for the candidate to submit again. The administration form follows the latest
	 * document request: passed = confirmed, failed or a rejected required document = rejected, every required document uploaded =
	 * submitted.
	 */
	public function formStatus(TrnCandidateFormModel $form): string
	{
		if ($form->jenis_form === CandidateForm::AdministrationForm) {
			$request = $this->latestDocumentAdministration();
			if (!$request || $request->status === DocumentAdministrationStatus::Cancelled) return 'not_started';
			if ($request->status === DocumentAdministrationStatus::Passed) return TrnCandidateFormModel::CONFIRMED;
			if ($request->status === DocumentAdministrationStatus::Failed) return TrnCandidateFormModel::REJECTED;
			// optional documents never hold the form back
			$items = $request->items()->where('wajib', true)->get();
			if ($items->contains(fn($item) => $item->status === DocumentStatus::Rejected)) return TrnCandidateFormModel::REJECTED;

			return !$items->contains(fn($item) => $item->status === DocumentStatus::Requested) ? 'submitted' : 'not_started';
		}

		// the profile form comes with the application and needs no review: HR edits it directly when something changes
		if ($form->jenis_form === CandidateForm::ProfileForm) return TrnCandidateFormModel::CONFIRMED;

		$submitted = $this->formSubmittedAt($form);
		if ($submitted === null) return $form->keputusan === TrnCandidateFormModel::REJECTED ? TrnCandidateFormModel::REJECTED : 'not_started';

		return $form->keputusan && $form->keputusan_submitted_at?->format('Y-m-d H:i:s') === $submitted ? $form->keputusan : 'submitted';
	}

	/** One form as the screens show it. */
	public function presentForm(TrnCandidateFormModel $form): array
	{
		return [
			'jenis_form' => $form->jenis_form,
			'kode_form' => $form->kode_form,
			'nama_form' => $form->form?->nama ?? \App\Recruitment\Support\RecruitmentFormCatalog::kindLabel($form->jenis_form?->value),
			'status' => $this->formStatus($form),
			'submitted_at' => $this->formSubmittedAt($form),
			'keputusan' => $form->keputusan,
			'catatan' => $form->catatan,
			'reviewed_by' => $form->reviewed_by,
			'reviewed_at' => $form->reviewed_at?->format('Y-m-d H:i:s'),
		];
	}

	/** Work out the stage again and store it, without events and without touching updated_at. */
	public function refreshStage(): void
	{
		$stage = $this->computeStage();
		if ($this->tahap === $stage) return;

		$this->timestamps = false;
		$this->forceFill(['tahap' => $stage, 'tahap_at' => now(resolve('app_timezone'))])->saveQuietly();
		$this->timestamps = true;
	}

	public function syncAccountDeletion(): void
	{
		$ending = in_array($this->status_rekrutmen, [RecruitmentStatus::Failed, RecruitmentStatus::Withdrawn], true);
		$account = $this->account;
		if (!$account || ($ending && $account->delete_at)) return;

		$account->update([
			'delete_at' => $ending ? now(resolve('app_timezone'))->addDays(config('recruitment.account_delete_days')) : null,
			'updated_by' => $this->updated_by,
		]);
	}

	/** The Portal 2 login pointing at this candidate, if HR generated one. */
	public function account(): HasOne
	{
		return $this->hasOne(TrnCandidateAccountModel::class, 'kode_candidate', 'kode');
	}

	public function isInProcess(): bool
	{
		return $this->status_rekrutmen === RecruitmentStatus::InProcess;
	}

	public function hasStep(RecruitmentStep $step): bool
	{
		return $this->steps()->where('tahapan', $step->value)->exists();
	}

	/** Whether the step's own table already has a row for this candidate (steps without a table never do). */
	public function hasStepRows(RecruitmentStep $step): bool
	{
		return match ($step) {
			RecruitmentStep::Interview => $this->interviews()->exists(),
			RecruitmentStep::TechnicalTest => $this->technicalTestResults()->exists(),
			RecruitmentStep::Mcu => $this->mcus()->exists(),
			RecruitmentStep::DocumentAdministration => $this->documentAdministrations()->exists(),
			RecruitmentStep::Offering => $this->offerings()->exists(),
			RecruitmentStep::Onboarding => $this->onboardings()->exists(),
			default => false,
		};
	}

	/**
	 * Progress of one step: its own result, but in progress while HR has not confirmed every form on it.
	 *
	 * @return array{progress: StepProgress, id: ?int}
	 */
	public function stepProgress(RecruitmentStep $step): array
	{
		$own = $this->ownStepProgress($step);
		if ($own['progress'] !== StepProgress::Passed) return $own;

		foreach ($this->forms()->where('tahapan', $step->value)->get() as $form) {
			if ($this->formStatus($form) !== TrnCandidateFormModel::CONFIRMED) return ['progress' => StepProgress::InProgress, 'id' => $own['id']];
		}

		return $own;
	}

	/**
	 * The step's own result and the id of the latest row of its table ("latest" = highest id), forms aside.
	 * The interview passes when confirmed_at is set and fails when HR rejected it or the candidate was released without it. Screening and
	 * psychotest are HR's decision on the step row ($row when the caller has it).
	 *
	 * @return array{progress: StepProgress, id: ?int}
	 */
	public function ownStepProgress(RecruitmentStep $step, ?TrnCandidateStepModel $row = null): array
	{
		if (in_array($step, TrnCandidateStepModel::DECIDED_BY_HR, true)) {
			$row ??= $this->steps()->where('tahapan', $step->value)->first();
			// screening after HR's Pass waits for the PTK's users (ScreeningReview): in progress until one of them decides
			$waiting = $step === RecruitmentStep::Screening && $row?->hasil === null && ScreeningReview::pending($this) !== null;

			return ['progress' => $row?->hasil ?? ($waiting ? StepProgress::InProgress : StepProgress::NotStarted), 'id' => $row?->id];
		}

		if ($step === RecruitmentStep::Interview) {
			$id = $this->interviews()->max('id');
			$row ??= $this->steps()->where('tahapan', $step->value)->first();
			$progress = match (true) {
				$this->confirmed_at !== null => StepProgress::Passed,
				// HR rejected the interview on the step row
				$row?->hasil === StepProgress::Failed => StepProgress::Failed,
				// a candidate released (e.g. after withdrawing) before any interview never failed one
				$id === null => StepProgress::NotStarted,
				$this->status === CandidateStatus::Released => StepProgress::Failed,
				$id !== null => StepProgress::InProgress,
				default => StepProgress::NotStarted,
			};

			return ['progress' => $progress, 'id' => $id];
		}

		if ($step === RecruitmentStep::TechnicalTest) {
			// HR's pass / fail on the step row; in progress once a result file is uploaded
			$row ??= $this->steps()->where('tahapan', $step->value)->first();
			$id = $this->technicalTestResults()->max('id');
			$progress = $row?->hasil ?? ($id !== null ? StepProgress::InProgress : StepProgress::NotStarted);

			return ['progress' => $progress, 'id' => $id];
		}

		if ($step === RecruitmentStep::DocumentAdministration) {
			$latest = $this->latestDocumentAdministration();

			return ['progress' => $latest?->status->progress() ?? StepProgress::NotStarted, 'id' => $latest?->id];
		}

		if ($step === RecruitmentStep::Offering) {
			// HR's pass / fail on the step row; until then the offering record (open = in progress)
			$row ??= $this->steps()->where('tahapan', $step->value)->first();
			$latest = $this->latestOffering();

			return ['progress' => $row?->hasil ?? $latest?->status->progress() ?? StepProgress::NotStarted, 'id' => $latest?->id];
		}

		if ($step === RecruitmentStep::Mcu) {
			// HR's pass / fail on the step row; until then in progress once an MCU is scheduled
			$row ??= $this->steps()->where('tahapan', $step->value)->first();
			$latest = $this->latestMcu();
			$progress = $row?->hasil ?? ($latest ? StepProgress::InProgress : StepProgress::NotStarted);

			return ['progress' => $progress, 'id' => $latest?->id];
		}

		if ($step === RecruitmentStep::Onboarding) {
			$latest = $this->latestOnboarding();

			return ['progress' => $latest?->status->progress() ?? StepProgress::NotStarted, 'id' => $latest?->id];
		}

		// no table yet for the other steps
		return ['progress' => StepProgress::NotStarted, 'id' => null];
	}

	/** The candidate's steps with their progress (forms counted), stage by stage: [{tahapan, urutan, progress, latest_id}]. */
	public function stepsWithProgress(): array
	{
		$rows = [];
		foreach ($this->stages() as $stage) {
			foreach ($stage['steps'] as $row) {
				$rows[] = ['tahapan' => $row['tahapan'], 'urutan' => $stage['urutan'], 'progress' => $row['progress'], 'latest_id' => $row['latest_id']];
			}
		}

		return $rows;
	}

	/**
	 * Work out status_rekrutmen again from the steps: a failed step fails the candidate, every step passed
	 * completes them, anything else keeps (or puts them back) in process. failed and withdrawn are final.
	 * Call it inside the transaction of every event that can change a step's progress or the list.
	 */
	public function recalculateRecruitmentStatus(?string $nik): void
	{
		if (in_array($this->status_rekrutmen, [RecruitmentStatus::Failed, RecruitmentStatus::Withdrawn], true)) return;

		$steps = $this->stepsWithProgress();
		$this->stampStepResults($steps, $nik);
		$progress = array_column($steps, 'progress');
		$next = match (true) {
			in_array(StepProgress::Failed, $progress, true) => RecruitmentStatus::Failed,
			$progress && !array_filter($progress, fn($p) => $p !== StepProgress::Passed) => RecruitmentStatus::Completed,
			default => RecruitmentStatus::InProcess,
		};

		if ($next !== $this->status_rekrutmen) {
			$previous = $this->status_rekrutmen;
			$this->update(['status_rekrutmen' => $next, 'updated_by' => $nik]);
			// an automatic change of the summary, whoever's action caused it: the timeline shows it as the system's
			CandidateHistory::log($this, CandidateAction::StatusChanged, null, ['system' => true, 'from' => $previous, 'to' => $next]);
		}

		// a step may have changed its progress without the summary changing
		$this->refreshStage();
	}

	/**
	 * Every step's result and date on its trn_candidate_step row, for the reports (the user's call, 2026-10-29): hasil +
	 * diputuskan_at once a step has passed or failed, however it got there. HR's own decisions (Pass / Fail) are already there;
	 * this fills the steps that follow their own records (interview confirmed by the user, document administration, offering,
	 * MCU, onboarding) with the date of that record, and clears them again if the record is reopened.
	 *
	 * @param array $steps stepsWithProgress()
	 */
	public function stampStepResults(array $steps, ?string $nik): void
	{
		$rows = $this->steps()->get()->keyBy(fn($row) => $row->tahapan->value);
		foreach ($steps as $step) {
			$tahapan = $step['tahapan'] instanceof RecruitmentStep ? $step['tahapan'] : RecruitmentStep::from($step['tahapan']);
			$row = $rows[$tahapan->value] ?? null;
			if (!$row) continue;
			$progress = $step['progress'];
			$final = in_array($progress, [StepProgress::Passed, StepProgress::Failed], true);
			// HR decides these on the row itself (Pass / Fail); the interview may also pass by the user's confirmation
			$byHr = in_array($tahapan, TrnCandidateStepModel::RESULT_BY_HR, true);

			if ($final && $row->hasil !== $progress) {
				if ($byHr && $row->hasil !== null) continue;
				$row->update([
					'hasil' => $progress,
					'diputuskan_at' => $this->stepResultDate($tahapan) ?? now(resolve('app_timezone')),
					'diputuskan_by' => $row->diputuskan_by ?? $nik,
					'updated_by' => $nik,
				]);
			} elseif (!$final && $row->hasil !== null && !$byHr) {
				// the record behind it was reopened (e.g. an MCU result corrected): no result any more
				$row->update(['hasil' => null, 'diputuskan_at' => null, 'diputuskan_by' => null, 'updated_by' => $nik]);
			}
		}
	}

	/** When a step that follows its own record got its result: that record's date; null = now. */
	public function stepResultDate(RecruitmentStep $step): ?\DateTimeInterface
	{
		return match ($step) {
			RecruitmentStep::Interview => $this->confirmed_at,
			RecruitmentStep::Offering => $this->latestOffering()?->closed_at ?? $this->latestOffering()?->updated_at,
			RecruitmentStep::Mcu => $this->latestMcu()?->recorded_at ?? $this->latestMcu()?->updated_at,
			RecruitmentStep::Onboarding => $this->latestOnboarding()?->transferred_at ?? $this->latestOnboarding()?->posted_at
				?? $this->latestOnboarding()?->updated_at,
			RecruitmentStep::DocumentAdministration => $this->latestDocumentAdministration()?->closed_at
				?? $this->latestDocumentAdministration()?->updated_at,
			default => null,
		};
	}

	/**
	 * The latest MCU that is not cancelled: the one that decides the MCU step. Skipping cancelled rows means
	 * cancelling a second opinion lets the earlier unfit result stand again.
	 */
	public function latestMcu(): ?TrnMcuModel
	{
		return $this->mcus()->where('hasil', '!=', McuResult::Cancelled->value)->orderByDesc('id')->first();
	}

	/** The latest offering attempt (cancelled ones included): the one that decides the step. */
	public function latestOffering(): ?TrnOfferingModel
	{
		return $this->offerings()->orderByDesc('id')->first();
	}

	/** The latest onboarding attempt (cancelled ones included): the one that decides the step. */
	public function latestOnboarding(): ?TrnOnboardingModel
	{
		return $this->onboardings()->orderByDesc('id')->first();
	}

	/** The latest document request (cancelled ones included): the one that decides the step. */
	public function latestDocumentAdministration(): ?TrnDocumentAdministrationModel
	{
		return $this->documentAdministrations()->orderByDesc('id')->first();
	}

	/**
	 * Opens the candidate's document administration once its step is open: the document fields of their Administration Form
	 * template (active, bound to an active mst_dokumen), minus the ones that do not apply (paklaring for a fresh graduate).
	 * wajib comes from the template field, or from the marital status for syarat menikah. Nothing happens when the form is not
	 * in the process, the step has not opened or already passed, the candidate is not in process, or a request already exists
	 * (only a cancelled one from the time HR picked the documents is replaced). Called when the documents are read.
	 */
	public function openDocumentAdministration(?string $nik): void
	{
		$form = $this->forms()->where('jenis_form', CandidateForm::AdministrationForm->value)->first();
		if (!$form || !$this->isInProcess() || $this->stepBlockers($form->tahapan)) return;
		if ($this->stepProgress($form->tahapan)['progress'] === StepProgress::Passed) return;

		$fresh = (bool) $this->is_fresh_graduate;
		$married = $this->isMarried();
		$documents = [];
		foreach ($form->form?->sections()->with('fields')->get() ?? [] as $section) {
			foreach ($section->fields as $field) {
				if (!$field->aktif || !str_starts_with((string) $field->binding, 'document.')) continue;
				$dokumen = MstDokumenModel::where('aktif', true)->find(substr($field->binding, strlen('document.')));
				if (!$dokumen || !$dokumen->syarat->applies($fresh)) continue;
				$documents[$dokumen->kode] = $dokumen->syarat->required((bool) $field->wajib, $married);
			}
		}
		if (!$documents) return;

		\Illuminate\Support\Facades\DB::transaction(function () use ($documents, $nik) {
			// one request even when the candidate and HR open the documents at the same moment
			static::whereKey($this->kode)->lockForUpdate()->first();
			$latest = $this->latestDocumentAdministration();
			if ($latest && $latest->status !== DocumentAdministrationStatus::Cancelled) return;

			$request = $this->documentAdministrations()->create([
				'status' => DocumentAdministrationStatus::Open, 'created_by' => $nik, 'updated_by' => $nik,
			]);
			foreach ($documents as $kode => $wajib) {
				$request->items()->create([
					'kode_dokumen' => $kode, 'wajib' => $wajib, 'status' => DocumentStatus::Requested,
					'created_by' => $nik, 'updated_by' => $nik,
				]);
			}
			CandidateHistory::log($this, CandidateAction::DocumentRequestOpened, RecruitmentStep::DocumentAdministration, [
				'reference' => $request->id, 'note' => count($documents) . ' document(s) from the Administration Form',
			]);
			$this->recalculateRecruitmentStatus($nik);
		});
	}

	/** Married by the marital status in the candidate data (mst_status_pernikahan.nama Nikah). */
	public function isMarried(): bool
	{
		$kode = $this->detail?->kode_status_pernikahan;
		if (!$kode) return false;
		$nama = \Illuminate\Support\Facades\DB::connection('hr_master_2026')->table('mst_status_pernikahan')->where('kode', $kode)->value('nama');

		return strcasecmp(trim((string) $nama), 'Nikah') === 0;
	}

	/**
	 * Why the candidate cannot take a new outcome of $step that may bring them back from failed, or null when
	 * they can. A failed candidate can come back only if they are not released and no other step failed.
	 * Withdrawn is never reopened. Only the MCU's result correction and second opinion use this.
	 */
	public function cannotReopenFor(RecruitmentStep $step): ?string
	{
		if ($this->status_rekrutmen === RecruitmentStatus::Withdrawn) return 'A withdrawn candidate cannot be reopened.';
		if ($this->status_rekrutmen !== RecruitmentStatus::Failed) return null;
		if ($this->status === CandidateStatus::Released) return 'This candidate has already been released.';

		foreach ($this->stepsWithProgress() as $row) {
			if ($row['tahapan'] !== $step && $row['progress'] === StepProgress::Failed) {
				return "This candidate also failed the {$row['tahapan']->value} step and cannot be reopened.";
			}
		}

		return null;
	}

	/** Put a failed candidate back in process (see cannotReopenFor()); the caller recalculates afterwards. */
	public function reopen(?string $nik): void
	{
		if ($this->status_rekrutmen === RecruitmentStatus::Failed) {
			$this->update(['status_rekrutmen' => RecruitmentStatus::InProcess, 'updated_by' => $nik]);
			CandidateHistory::log($this, CandidateAction::StatusChanged, null, ['system' => true, 'from' => RecruitmentStatus::Failed, 'to' => RecruitmentStatus::InProcess]);
		}
	}

	/** The candidate passed the interview: confirmed_by_user, confirmed_at recorded once, then the summary. */
	public function confirmByUser(?string $nik, ?CandidateStatus $from = null): void
	{
		// $from: the stage before, when the caller already saved the new one (the manual confirmation does)
		$from ??= $this->status;
		$this->update([
			'status' => CandidateStatus::ConfirmedByUser,
			'confirmed_at' => $this->confirmed_at ?? now(resolve('app_timezone')),
			'updated_by' => $nik,
		]);
		CandidateHistory::log($this, CandidateAction::ConfirmedByUser, null, ['from' => $from, 'to' => CandidateStatus::ConfirmedByUser]);
		$this->recalculateRecruitmentStatus($nik);
	}

	public function fullName(): string
	{
		return trim($this->nama_depan . ' ' . $this->nama_belakang);
	}

	public function appliedCandidate(): BelongsTo
	{
		return $this->belongsTo(TrnAppliedCandidateModel::class, 'kode_applied_candidate', 'kode');
	}

	public function detail(): HasOne
	{
		return $this->hasOne(TrnCandidateDetailModel::class, 'kode_candidate', 'kode');
	}

	public function families(): HasMany
	{
		return $this->hasMany(TrnCandidateFamilyModel::class, 'kode_candidate', 'kode');
	}

	public function trainings(): HasMany
	{
		return $this->hasMany(TrnCandidateTrainingModel::class, 'kode_candidate', 'kode');
	}

	public function jobExperiences(): HasMany
	{
		return $this->hasMany(TrnCandidateJobExperienceModel::class, 'kode_candidate', 'kode');
	}

	/**
	 * What the profile lacks for HRIS's new-employee form, checked when the application form is submitted: the current address in
	 * parts, the KTP question, the KTP address in parts when it is not the current one, the last education (level, institution, major and both years: HRIS's stage 2 asks for
	 * all five), a family member's gender (relations that give none) and marital status (relations HRIS takes), a job's start month
	 * and title.
	 * Row fields are named with the row id (families.12.jenis_kelamin). Empty = complete.
	 */
	public function hrisProfileMissing(): array
	{
		$detail = $this->detail;
		$missing = [];
		// an institution or major typed under "Others" is complete for the candidate; HR maps it to a code before the transfer
		foreach (['jenjang', 'kode_institusi_pendidikan', 'kode_jurusan_pendidikan', 'tahun_mulai', 'tahun_selesai'] as $field) {
			$other = \App\Recruitment\Http\Requests\CandidateDetailRequest::OTHERS[$field] ?? null;
			if (blank($detail?->{$field}) && ($other === null || blank($detail?->{$other}))) $missing[] = $field;
		}
		if (!\App\Recruitment\Support\HrisTransfer::emergencyContactOk($detail)) {
			foreach (['darurat_nama', 'darurat_kode_hubungan', 'darurat_no_hp'] as $field) {
				if ($field === 'darurat_kode_hubungan' ? !in_array($detail?->darurat_kode_hubungan, \App\Recruitment\Support\HrisTransfer::emergencyRelationCodes(), true) : blank($detail?->{$field})) $missing[] = $field;
			}
		}
		// the addresses in parts (CandidateAddress): Indonesia needs all but the kode pos; abroad the street (and the negara)
		$address = $detail?->only(array_merge(...array_map(\App\Recruitment\Support\CandidateAddress::fields(...), \App\Recruitment\Support\CandidateAddress::KINDS))) ?? [];
		array_push($missing, ...\App\Recruitment\Support\CandidateAddress::missing($address, 'saat_ini'));
		if ($detail?->alamat_ktp_sama === null) $missing[] = 'alamat_ktp_sama';
		elseif ($detail->alamat_ktp_sama === false) array_push($missing, ...\App\Recruitment\Support\CandidateAddress::missing($address, 'ktp'));

		foreach ($this->families()->orderBy('id')->get() as $row) {
			if ($row->tanggal_lahir === null) $missing[] = "families.$row->id.tanggal_lahir";
			if ($row->jenis_kelamin === null) $missing[] = "families.$row->id.jenis_kelamin";
			if (isset(TrnCandidateFamilyModel::HRIS_RELATION[$row->kode_hubungan]) && blank($row->kode_status_pernikahan)) $missing[] = "families.$row->id.kode_status_pernikahan";
		}
		foreach ($this->jobExperiences()->orderBy('id')->get() as $row) {
			if ($row->tanggal_mulai === null) $missing[] = "job_experiences.$row->id.tanggal_mulai";
			if (blank($row->posisi_terakhir)) $missing[] = "job_experiences.$row->id.posisi_terakhir";
		}

		return $missing;
	}

	public function references(): HasMany
	{
		return $this->hasMany(TrnCandidateReferenceModel::class, 'kode_candidate', 'kode');
	}

	public function interviews(): HasMany
	{
		return $this->hasMany(TrnInterviewModel::class, 'kode_candidate', 'kode');
	}

	public function screeningReviews(): HasMany
	{
		return $this->hasMany(TrnCandidateScreeningReviewModel::class, 'kode_candidate', 'kode')->orderBy('id');
	}

	/**
	 * Candidates payroll's C&B people work on: at the offering tab, or already with an offer, a C&B proposal or a C&B form.
	 * See RecruiterScope::seesOffering.
	 */
	public function scopeAtOffering($query)
	{
		return $query->where(fn($q) => $q
			->where('tahap', CandidateStage::Offering->value)
			->orWhereHas('offerings')
			->orWhereHas('cnb')
			->orWhereIn('kode', TrnCnbProposalModel::query()->select('kode_candidate')));
	}

	/**
	 * Candidates in process at screening whose latest screening review was rejected by a PTK user (the Rejected tab), or with
	 * $rejected false everyone except them. HR sending the CV again makes the latest review pending, so the candidate leaves the tab.
	 */
	public function scopeScreeningRejected($query, bool $rejected = true)
	{
		$table = (new TrnCandidateScreeningReviewModel)->getTable();
		$latestRejected = TrnCandidateScreeningReviewModel::query()
			->where('status', ScreeningReviewStatus::Rejected->value)
			->whereNotExists(fn($q) => $q->from("$table as newer")
				->whereColumn('newer.kode_candidate', "$table.kode_candidate")->whereColumn('newer.id', '>', "$table.id"))
			->select('kode_candidate');

		if (!$rejected) return $query->whereNot(fn($q) => $q->screeningRejected());

		return $query
			->where('status_rekrutmen', RecruitmentStatus::InProcess->value)
			->where('tahap', CandidateStage::Screening->value)
			->whereIn('kode', $latestRejected);
	}

	public function steps(): HasMany
	{
		return $this->hasMany(TrnCandidateStepModel::class, 'kode_candidate', 'kode')->orderBy('urutan')->orderBy('id');
	}

	public function forms(): HasMany
	{
		return $this->hasMany(TrnCandidateFormModel::class, 'kode_candidate', 'kode')->orderBy('id');
	}

	/** The recruitment template of the candidate's PTK (see TalentRequest::template), or null. */
	public function template(): ?MstRecruitmentTemplateModel
	{
		return $this->kode_talent_request ? TalentRequest::template($this->kode_talent_request) : null;
	}

	public function technicalTestResults(): HasMany
	{
		return $this->hasMany(TrnTechnicalTestResultModel::class, 'kode_candidate', 'kode');
	}

	public function technicalTests(): HasMany
	{
		return $this->hasMany(TrnTechnicalTestModel::class, 'kode_candidate', 'kode');
	}

	public function mcus(): HasMany
	{
		return $this->hasMany(TrnMcuModel::class, 'kode_candidate', 'kode');
	}

	public function cnb(): HasOne
	{
		return $this->hasOne(TrnCandidateCnbModel::class, 'kode_candidate', 'kode');
	}

	public function offerings(): HasMany
	{
		return $this->hasMany(TrnOfferingModel::class, 'kode_candidate', 'kode');
	}

	public function onboardings(): HasMany
	{
		return $this->hasMany(TrnOnboardingModel::class, 'kode_candidate', 'kode');
	}

	public function documentAdministrations(): HasMany
	{
		return $this->hasMany(TrnDocumentAdministrationModel::class, 'kode_candidate', 'kode');
	}

	public function alasanWithdraw(): BelongsTo
	{
		return $this->belongsTo(MstAlasanModel::class, 'kode_alasan_withdraw', 'kode');
	}

	public function provinsi(): BelongsTo
	{
		return $this->belongsTo(ProvinsiModel::class, 'kode_domisili', 'kode');
	}

	public function posisi(): BelongsTo
	{
		return $this->belongsTo(PosisiModel::class, 'kode_posisi', 'kode');
	}

	public function createdByBiodata(): BelongsTo
	{
		return $this->belongsTo(BiodataModel::class, 'created_by', 'nik');
	}

	public function updatedByBiodata(): BelongsTo
	{
		return $this->belongsTo(BiodataModel::class, 'updated_by', 'nik');
	}
}
