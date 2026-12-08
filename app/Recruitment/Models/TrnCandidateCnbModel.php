<?php

namespace App\Recruitment\Models;

use App\Recruitment\Support\CnbFormDefinition;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Arr;

/**
 * Table trn_candidate_cnb in the talent_recruitment database: the candidate's C&B form (header and take-home pay), one per
 * candidate; the lines are in trn_candidate_cnb_item and the pay slips in trn_candidate_cnb_payslip. Locked once submitted_at is
 * set, until HR rejects it.
 */
class TrnCandidateCnbModel extends ParentModel
{
	protected $fillable = [
		'kode_candidate', 'kode_tipe_ptkp', 'posisi_saat_ini', 'perusahaan_saat_ini', 'thp_saat_ini', 'thp_diharapkan',
		'submitted_at', 'payroll_confirmed_by', 'payroll_confirmed_at', 'created_by', 'updated_by',
	];

	protected $casts = [
		'thp_saat_ini' => 'decimal:2',
		'thp_diharapkan' => 'decimal:2',
		'submitted_at' => 'datetime:Y-m-d H:i:s',
		'payroll_confirmed_at' => 'datetime:Y-m-d H:i:s',
	];

	public function __construct(array $attributes = [])
	{
		parent::__construct($attributes);
		$this->table = $this->talent_recruitment . 'trn_candidate_cnb';
	}

	public function isSubmitted(): bool
	{
		return $this->submitted_at !== null;
	}

	/**
	 * Payroll confirmed the form after the recruiter (UAT 2026-12-03): the second of the two confirmations, needed before a C&B
	 * proposal version is made.
	 */
	public function isPayrollConfirmed(): bool
	{
		return $this->payroll_confirmed_at !== null;
	}

	/** Never saved by the candidate yet: the portal then suggests current position and company. */
	public function isBlank(): bool
	{
		return $this->posisi_saat_ini === null && $this->perusahaan_saat_ini === null && !$this->items()->exists();
	}

	public function candidate(): BelongsTo
	{
		return $this->belongsTo(TrnCandidateModel::class, 'kode_candidate', 'kode');
	}

	public function items(): HasMany
	{
		return $this->hasMany(TrnCandidateCnbItemModel::class, 'id_candidate_cnb', 'id')->orderBy('id');
	}

	public function payslips(): HasMany
	{
		return $this->hasMany(TrnCandidateCnbPayslipModel::class, 'id_candidate_cnb', 'id');
	}

	/**
	 * What submit still needs; current pay and pay slips are not asked of fresh graduates. Amount lines need nett/gross (by the
	 * template's input type of the line).
	 */
	public function missing(bool $isFreshGraduate): array
	{
		$items = $this->items()->get();
		$definition = CnbFormDefinition::lines($this->candidate);
		$amount = fn(string $sisi) => $items->first(fn($i) => $i->kode_field === CnbFormDefinition::BASIC_SALARY && $i->sisi === $sisi)?->jumlah;

		$missing = [];
		if (!$this->kode_tipe_ptkp) $missing[] = 'kode_tipe_ptkp';
		if ($amount('expected') === null) $missing[] = 'gaji_pokok.expected';
		if ($this->thp_diharapkan === null) $missing[] = 'thp_diharapkan';
		if (!$isFreshGraduate) {
			if ($amount('current') === null) $missing[] = 'gaji_pokok.current';
			if ($this->thp_saat_ini === null) $missing[] = 'thp_saat_ini';
			// both monthly pay slips (UAT 2026-11-30): payslip_1 = the latest month, payslip_2 = the month before
			foreach (TrnCandidateCnbPayslipModel::SLOTS as $slot) {
				if (!$this->payslips()->where('urutan', $slot)->exists()) $missing[] = "payslip_$slot";
			}
		}
		foreach ($items as $item) {
			if (($definition[$item->kode_field]['cnb_isian'] ?? null) === 'amount' && $item->jumlah !== null && $item->basis === null) {
				$missing[] = "{$item->kode_field}.{$item->sisi}" . ($item->urutan > 1 ? ".{$item->urutan}" : '') . '.basis';
			}
		}

		return $missing;
	}

	/**
	 * The form as the screens show it (Portal 2 and HR): header, name, birth date, lines, pay slips (no file paths) and `definisi`,
	 * the lines of the candidate's C&B form template (CnbFormDefinition) to draw the form and group the answers. Each line keeps
	 * kode_komponen (= kode_field) and nama for the screens not yet updated. The current position and company are suggested from the
	 * latest job experience while the form has never been saved.
	 */
	public function present(): array
	{
		$this->refresh()->load('items', 'payslips', 'candidate.detail', 'candidate.jobExperiences');
		$candidate = $this->candidate;
		// the latest start month (a job still held wins over an ended one starting the same month); rows without one by id
		$latestJob = $candidate->jobExperiences->sortByDesc(fn($job) => [$job->tanggal_mulai ?? '', $job->tanggal_selesai === null, $job->id])->first();

		$form = Arr::only($this->toArray(), ['kode_tipe_ptkp', 'posisi_saat_ini', 'perusahaan_saat_ini', 'thp_saat_ini', 'thp_diharapkan', 'submitted_at']);
		if ($this->isBlank()) {
			$form['posisi_saat_ini'] = $latestJob?->posisi_terakhir;
			$form['perusahaan_saat_ini'] = $latestJob?->nama_perusahaan;
		}
		$status = $candidate->forms()->where('jenis_form', \App\Recruitment\Enums\CandidateForm::CnbForm->value)->first();
		// lines the candidate filled have no created_by; lines payroll added carry who did (UAT 2026-12-02)
		$creators = $this->items->pluck('created_by')->filter()->unique()->values()->all();
		// the two confirmations in order (UAT 2026-12-03): the recruiter (the form review), then payroll
		$hrConfirmed = $status && $candidate->formStatus($status) === TrnCandidateFormModel::CONFIRMED;
		$creators = array_values(array_unique(array_filter([...$creators, $hrConfirmed ? $status->reviewed_by : null, $this->payroll_confirmed_by])));
		$names = $creators ? \Illuminate\Support\Facades\DB::table(resolve('db_prefix') . resolve('db_hr_master') . 'mst_biodata')->whereIn('nik', $creators)->pluck('nama', 'nik')->all() : [];

		return [
			'id' => $this->id,
			'nama' => $candidate->fullName(),
			'tanggal_lahir' => $candidate->detail?->tanggal_lahir?->format('Y-m-d'),
			'status' => $status ? $candidate->formStatus($status) : null,
			'catatan' => $status && $candidate->formStatus($status) === TrnCandidateFormModel::REJECTED ? $status->catatan : null,
			...$form,
			'hr_confirmed_by' => $hrConfirmed ? $status->reviewed_by : null,
			'hr_confirmed_by_nama' => $hrConfirmed && $status->reviewed_by ? ($names[$status->reviewed_by] ?? $status->reviewed_by) : null,
			'hr_confirmed_at' => $hrConfirmed ? $status->reviewed_at?->format('Y-m-d H:i:s') : null,
			'payroll_confirmed_by' => $this->payroll_confirmed_by,
			'payroll_confirmed_by_nama' => $this->payroll_confirmed_by ? ($names[$this->payroll_confirmed_by] ?? $this->payroll_confirmed_by) : null,
			'payroll_confirmed_at' => $this->payroll_confirmed_at?->format('Y-m-d H:i:s'),
			'items' => $this->items->map(fn($item) => [
				...Arr::only($item->toArray(), ['kode_field', 'kode_komponen_gaji', 'nama_komponen', 'sisi', 'urutan', 'basis', 'jumlah', 'ya_tidak', 'hari', 'tenor_tahun', 'keterangan']),
				'kode_komponen' => $item->kode_field,
				'nama' => $item->kode_field === 'benefit_lainnya' ? $item->nama_komponen : null,
				'created_by' => $item->created_by,
				'created_by_nama' => $item->created_by ? ($names[$item->created_by] ?? $item->created_by) : null,
			])->values(),
			// with the salary component lines payroll added, in the section of the component
			'definisi' => array_values(CnbFormDefinition::forForm($candidate, $this->items->pluck('kode_field')->all())),
			'payslips' => $this->payslips->sortBy(fn($p) => $p->urutan ?? 99)->map(fn($p) => Arr::only($p->toArray(), ['id', 'urutan', 'file_nama_file', 'file_uploaded_at']))->values(),
		];
	}
}
