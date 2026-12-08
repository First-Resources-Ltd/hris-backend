<?php

namespace App\Recruitment\Models;

use App\Recruitment\Enums\RecruitmentStep;
use App\Recruitment\Models\Concerns\GeneratesSequentialKode;
use App\Recruitment\Support\RecruitmentFormCatalog;
use App\Recruitment\Support\TalentRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Table mst_recruitment_template in the talent_recruitment database: a recruitment process. kode: RTP + counter, insert with
 * createWithKode(). Its steps are grouped in stages by urutan (the same number = parallel), each step with the forms the candidate
 * fills in there. Recruiters use it (mst_recruitment_template_recruiter); one template is the default, for recruiters without
 * their own. When HR picks a candidate, the template of the PTK (forTalentRequest: the one HR chose on the PTK, else its recruiter's,
 * else the default) is copied into the candidate's process, which stays fixed from then on. So a template can always be edited (the user's call, 2026-10-27).
 */
class MstRecruitmentTemplateModel extends ParentModel
{
	use GeneratesSequentialKode;

	public const KODE_PREFIX = 'RTP';

	protected $primaryKey = 'kode';
	protected $keyType = 'string';
	public $incrementing = false;

	protected $fillable = ['kode', 'nama', 'aktif', 'is_default', 'kode_form_template', 'created_by', 'updated_by'];

	protected $casts = [
		'aktif' => 'boolean',
		'is_default' => 'boolean',
	];

	public function __construct(array $attributes = [])
	{
		parent::__construct($attributes);
		$this->table = $this->talent_recruitment . 'mst_recruitment_template';
	}

	public function steps(): HasMany
	{
		return $this->hasMany(MstRecruitmentTemplateStepModel::class, 'kode_template', 'kode')->orderBy('urutan')->orderBy('kode');
	}

	public function forms(): HasMany
	{
		return $this->hasMany(MstRecruitmentTemplateStepFormModel::class, 'kode_template', 'kode');
	}

	/** The form set the steps pick their forms from. */
	public function formTemplate(): BelongsTo
	{
		return $this->belongsTo(MstRecruitmentFormTemplateModel::class, 'kode_form_template', 'kode');
	}

	public function recruiters(): HasMany
	{
		return $this->hasMany(MstRecruitmentTemplateRecruiterModel::class, 'kode_template', 'kode')->orderBy('nik');
	}

	/**
	 * How many PTKs follow this template now (forTalentRequest): those HR chose it on, plus those with no choice whose recruiter is
	 * on it; for the default also those with no choice and no recruiter or a recruiter on no active template. 0 when inactive.
	 */
	public function ptkCount(): int
	{
		if (!$this->aktif) return 0;
		$ptks = DB::table(TalentRequest::table());
		$chosen = (clone $ptks)->where('kode_recruitment_template', $this->kode)->count();
		// PTKs whose own choice is an active template are not counted through their recruiter
		$withChoice = (clone $ptks)->whereIn('kode_recruitment_template', self::where('aktif', true)->select('kode'))->select('kode');
		$own = $this->recruiters()->select('nik');
		$query = TrnJobVacancyModel::query()->whereNotIn('kode_talent_request', $withChoice);
		if (!$this->is_default) return $chosen + $query->whereIn('nik_recruiter', $own)->count();

		$onActive = MstRecruitmentTemplateRecruiterModel::whereIn('kode_template', self::where('aktif', true)->select('kode'))->select('nik');

		return $chosen + $query->where(fn($q) => $q->whereNull('nik_recruiter')->orWhereIn('nik_recruiter', $own)->orWhereNotIn('nik_recruiter', $onActive))->count();
	}

	/**
	 * Replaces the steps and their forms. $steps: [{tahapan, urutan, forms: [kode_form, ...]}], already validated (the forms belong
	 * to the template's form set). The stage numbers are compacted to 1..n in their order. Call inside a transaction.
	 */
	public function syncSteps(array $steps, ?string $nik): void
	{
		$this->steps()->delete();
		$jenisOf = MstRecruitmentFormModel::whereIn('kode', collect($steps)->pluck('forms')->flatten()->filter()->all())
			->get()->mapWithKeys(fn($form) => [$form->kode => $form->jenis_form?->value]);

		$numbers = collect($steps)->pluck('urutan')->map(fn($n) => (int) $n)->unique()->sort()->values()->flip();
		foreach ($steps as $row) {
			$step = MstRecruitmentTemplateStepModel::createWithKode([
				'kode_template' => $this->kode,
				'urutan' => $numbers[(int) $row['urutan']] + 1,
				'tahapan' => $row['tahapan'],
				'created_by' => $nik,
				'updated_by' => $nik,
			]);
			foreach ($row['forms'] ?? [] as $form) {
				MstRecruitmentTemplateStepFormModel::createWithKode([
					'kode_template' => $this->kode, 'kode_template_step' => $step->kode, 'kode_form' => $form, 'jenis_form' => $jenisOf[$form] ?? null,
					'created_by' => $nik, 'updated_by' => $nik,
				]);
			}
		}
	}

	/**
	 * The process as the screens show it: {kode, nama, kode_form_template, stages: [{urutan, steps: [{tahapan, forms: [{kode, nama,
	 * jenis_form}]}]}]}, stages in order, inside a stage the steps in the enum's order and their forms in the form set's order.
	 */
	public function process(): array
	{
		$order = array_flip(array_map(fn(RecruitmentStep $step) => $step->value, RecruitmentStep::cases()));
		$steps = $this->steps()->with('forms.form')->get();

		return [
			'kode' => $this->kode,
			'nama' => $this->nama,
			'kode_form_template' => $this->kode_form_template,
			'stages' => $steps->groupBy('urutan')->sortKeys()->map(fn($stage, $urutan) => [
				'urutan' => (int) $urutan,
				'steps' => $stage->sortBy(fn($step) => $order[$step->tahapan->value] ?? 99)->map(fn($step) => [
					'tahapan' => $step->tahapan,
					'forms' => $step->forms->sortBy(fn($form) => [$form->form?->urutan ?? 99, $form->kode_form])->map(fn($form) => [
						'kode' => $form->kode_form,
						'nama' => $form->form?->nama ?? RecruitmentFormCatalog::kindLabel($form->jenis_form?->value),
						'jenis_form' => $form->jenis_form,
					])->values(),
				])->values(),
			])->values()->all(),
		];
	}

	/**
	 * The template for a PTK: the active one HR chose on it ($chosen, trn_talent_request.kode_recruitment_template), else
	 * forRecruiter($nik). A chosen template that was deactivated since is skipped.
	 */
	public static function forTalentRequest(?string $chosen, ?string $nik): ?self
	{
		$own = $chosen ? self::where('kode', $chosen)->where('aktif', true)->first() : null;

		return $own ?? self::forRecruiter($nik);
	}

	/**
	 * The template for a PTK of recruiter $nik: the active template assigned to them, else the active default template, else null.
	 * $nik null (no recruiter yet) = the default.
	 */
	public static function forRecruiter(?string $nik): ?self
	{
		$kode = $nik === null ? null : MstRecruitmentTemplateRecruiterModel::where('nik', $nik)->value('kode_template');
		$own = $kode ? self::where('kode', $kode)->where('aktif', true)->first() : null;

		return $own ?? self::where('is_default', true)->where('aktif', true)->first();
	}
}
