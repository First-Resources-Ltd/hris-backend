<?php

namespace App\Recruitment\Http\Controllers;

use App\Recruitment\Enums\CandidateAction;
use App\Recruitment\Enums\CandidateForm;
use App\Recruitment\Enums\OfferingProposalStatus;
use App\Recruitment\Enums\OfferingStatus;
use App\Recruitment\Enums\RecruitmentStep;
use App\Recruitment\Http\Requests\CnbAnswerRequest;
use App\Recruitment\Http\Requests\CnbPlacementRequest;
use App\Recruitment\Http\Requests\CnbProposalGenerateRequest;
use App\Recruitment\Http\Requests\CnbProposalKoreksiRequest;
use App\Recruitment\Http\Requests\CnbProposalRequest;
use App\Recruitment\Models\TrnCandidateModel;
use App\Recruitment\Models\TrnCnbProposalKoreksiModel;
use App\Recruitment\Models\TrnCnbProposalModel;
use App\Recruitment\Models\TrnOfferingProposalModel;
use App\Recruitment\Support\CandidateHistory;
use App\Recruitment\Support\CnbProposalCalculator;
use App\Recruitment\Support\CnbFormDefinition;
use App\Recruitment\Support\CnbProposalGenerator;
use App\Recruitment\Support\CnbProposalSheet;
use App\Recruitment\Support\OfferingLetter;
use App\Recruitment\Support\OfferingRoles;
use App\Recruitment\Support\PayrollRates;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

/**
 * The C&B proposal versions of a candidate (spec 2026-11-12-cnb-proposal-versions-design.md): payroll's proposal, many versions per
 * candidate, each kept. calculate is stateless (nothing is written), save writes a version with its finished result, a version used by an
 * offer letter version that was submitted to VP HR is locked and can only be duplicated. Every route carries an `access:` key
 * (hris_web.recruitment.recruitment_cnb_proposal.<action>), see routes/api.php.
 */
class CnbProposalController extends BaseController
{
	/** The version of a candidate by its number, or null. */
	private function find(TrnCandidateModel $candidate, int $versi): ?TrnCnbProposalModel
	{
		return TrnCnbProposalModel::query()->where('kode_candidate', $candidate->kode)->where('versi', $versi)->first();
	}

	private function notFound(int $versi)
	{
		return $this->jsonFalse("The candidate has no C&B proposal version $versi.", 404);
	}

	/**
	 * When the process has the candidate's C&B form, the recruiter and then payroll must have confirmed it first (UAT 2026-12-03, 409
	 * otherwise); a process without one has no gate.
	 */
	private function formGate(TrnCandidateModel $candidate)
	{
		$form = $candidate->forms()->where('jenis_form', CandidateForm::CnbForm->value)->first();
		if ($form && $candidate->formStatus($form) !== 'confirmed') {
			return $this->jsonFalse('The recruiter has not confirmed the C&B Form yet.', 409);
		}
		if ($form && !$candidate->cnb?->isPayrollConfirmed()) {
			return $this->jsonFalse('Payroll has not confirmed the C&B Form yet. Confirm it first.', 409);
		}

		return null;
	}

	/**
	 * 422 while the sheet cannot be saved or sent (Save and send both check it): an other line of the cash sections (A, B, C of the C&B
	 * form: a line with no component on this salary template) is not dealt with (moved into a component, set to 0, or ignored; UAT
	 * 2026-12-03; benefits (D) do not count). An "Items by Criteria" component without Salary by Criteria does not block (the user,
	 * 2026-12-03: it is 0, only filled rows are kept). $input: the generate inputs (kode_template_gaji, ...). No template, no check.
	 */
	private function sheetGate(TrnCandidateModel $candidate, array $input)
	{
		if (empty($input['kode_template_gaji']) || !$candidate->forms()->where('jenis_form', CandidateForm::CnbForm->value)->exists()) return null;

		// Salary by Criteria missing (kriteria.missing) only warns: the value is 0 and only filled rows are kept (2026-12-03)
		$sheet = CnbProposalGenerator::generate($candidate, $input);
		$open = array_values(array_filter($sheet['others'], fn(array $o): bool => empty($o['nol'])));
		if (!$open) return null;
		$where = ['gross' => 'Cash Monthly Gross', 'nett' => 'Cash Monthly Nett', 'tahunan' => 'Annual Cash'];
		$names = array_map(fn(array $o): string => $o['nama'] . ' (' . ($where[$o['bagian'] ?? ''] ?? $o['periode']) . ')', $open);

		return $this->jsonFalse([
			'message' => count($open) . ' other line(s) still need payroll: ' . implode(', ', $names)
				. '. Move each into a component, set it to 0, or ignore it before saving or sending.',
			'data' => ['reason' => 'others_open', 'others' => array_map(fn(array $o): array => ['kode_field' => $o['kode_field'], 'urutan' => $o['urutan'], 'nama' => $o['nama'], 'bagian' => $o['bagian'] ?? null], $open)],
		], 422);
	}

	/** The generate inputs of a save body or a saved version (the template it is saved on, the version's header). */
	private function generateInput(TrnCandidateModel $candidate, array $data): array
	{
		$input = array_filter(Arr::only($data, ['tanggal_berlaku', 'kode_template_gaji', 'kode_perusahaan', 'kode_lokasi_payroll', 'kode_tingkat_jabatan']), fn($v) => $v !== null && $v !== '');
		if (isset($input['tanggal_berlaku'])) $input['tanggal_berlaku'] = substr((string) $input['tanggal_berlaku'], 0, 10);

		return $input;
	}

	/** The checks on the body that need the payroll database or look across lines; returns the error response or null. */
	private function checkBody(array $data, TrnCandidateModel $candidate)
	{
		// the payroll location must be one of the company's (trn_detail_perusahaan)
		if (filled($data['kode_lokasi_payroll'] ?? null)) {
			[$company, $location] = CnbProposalSheet::companyAndLocation($candidate, $data);
			if (!in_array($location, array_column(PayrollRates::payrollLocations($company), 'kode'), true)) {
				return $this->jsonFalse(['message' => "Payroll location $location is not a location of company " . ($company ?? '(none)') . '.', 'data' => ['field' => 'kode_lokasi_payroll']], 422);
			}
		}

		$lines = collect($data['lines'] ?? []);
		$twice = $lines->groupBy(fn(array $line) => $line['sisi'] . ' ' . $line['kode_komponen_gaji'])->filter(fn($group) => $group->count() > 1)->keys()->all();
		if ($twice) return $this->jsonFalse(['message' => 'A component can appear only once per side.', 'data' => ['duplicate' => $twice]], 400);
		foreach (['current', 'proposal'] as $sisi) {
			foreach (['thr', 'bpc'] as $peran) {
				if ($lines->where('sisi', $sisi)->where('peran', $peran)->count() > 1) {
					return $this->jsonFalse("Only one line per side can be the $peran line ($sisi).", 400);
				}
			}
		}

		$codes = $lines->pluck('kode_komponen_gaji')->unique()->all();
		$unknown = array_values(array_diff($codes, array_keys(PayrollRates::componentNames($codes))));
		foreach (['kode_template_gaji' => 'mst_template_gaji', 'kode_bpjs_tk' => 'mst_bpjs_tk', 'kode_bpjs_kes' => 'mst_bpjs_kes'] as $field => $master) {
			if (!empty($data[$field]) && !PayrollRates::knows($master, $data[$field])) $unknown[] = "$field {$data[$field]}";
		}
		if ($unknown) return $this->jsonFalse(['message' => 'Unknown payroll code.', 'data' => ['unknown' => $unknown]], 422);

		return null;
	}

	/** GET / — the history, newest first, with the stored totals. */
	public function index(TrnCandidateModel $candidate)
	{
		$rows = TrnCnbProposalModel::query()->where('kode_candidate', $candidate->kode)->orderByDesc('versi')->get();

		/** @var array<int, int> $versionById */
		$versionById = $rows->pluck('versi', 'id')->all();

		return $this->jsonTrue(['data' => $rows->map(fn(TrnCnbProposalModel $proposal): array => CnbProposalSheet::summary($proposal, $versionById))->all()]);
	}

	/** GET /latest — the newest version, as stored. */
	public function latest(TrnCandidateModel $candidate)
	{
		$proposal = TrnCnbProposalModel::latestOf($candidate->kode);
		if (!$proposal) return $this->jsonFalse('The candidate has no C&B proposal yet.', 404);

		return $this->jsonTrue(['data' => CnbProposalSheet::present($proposal)]);
	}

	/** GET /{versi} — one version, as stored. */
	public function show(TrnCandidateModel $candidate, int $versi)
	{
		$proposal = $this->find($candidate, $versi);

		return $proposal ? $this->jsonTrue(['data' => CnbProposalSheet::present($proposal)]) : $this->notFound($versi);
	}

	/** GET /prefill — what the candidate wrote in the C&B form, read only, to type the first version from (409 until HR confirmed the form). */
	public function prefill(TrnCandidateModel $candidate)
	{
		if ($response = $this->formGate($candidate)) return $response;

		return $this->jsonTrue(['data' => CnbProposalSheet::prefill($candidate)]);
	}

	/**
	 * GET /options?kode_template_gaji=&kode_perusahaan=&search= — the company's salary templates (the candidate's company unless
	 * kode_perusahaan is sent), with a template its BPJS TK and Kes types, every payroll component for the line picker, and the active benefits.
	 * Also the company's payroll locations (lokasi_payroll) with the candidate's pick, the job levels, and what the PTK fixes (ptk:
	 * posisi, department, lokasi fisik, tipe karyawan; read only).
	 */
	public function options(Request $request, TrnCandidateModel $candidate)
	{
		$template = $request->query('kode_template_gaji');
		$template = is_string($template) && $template !== '' ? $template : null;
		$company = $request->query('kode_perusahaan', $candidate->kode_perusahaan);
		$company = is_string($company) && $company !== '' ? $company : null;
		$search = $request->query('search');

		return $this->jsonTrue(['data' => [
			'kode_perusahaan' => $company,
			'kode_lokasi_payroll' => $company === $candidate->kode_perusahaan ? $candidate->kode_lokasi_payroll : null,
			'nama_perusahaan' => $company ? DB::table(resolve('db_prefix') . resolve('db_hr_master') . 'mst_perusahaan')->where('kode', $company)->value('nama') : null,
			'kode_tingkat_jabatan' => $candidate->kode_tingkat_jabatan,
			// the rest of the header picked on the offering page, and the BPJS types its mappings give
			...self::headerOptions($candidate),
			'lokasi_payroll' => PayrollRates::payrollLocations($company),
			'tingkat_jabatan' => CnbProposalSheet::jobLevels(),
			'ptk' => CnbProposalSheet::ptkInfo($candidate),
			'templates' => PayrollRates::companyTemplates($company),
			'bpjs_tk' => $template ? PayrollRates::bpjsTkTypes($template) : [],
			'bpjs_kes' => $template ? PayrollRates::bpjsKesTypes($template) : [],
			'komponen' => PayrollRates::components(is_string($search) ? $search : null),
		]]);
	}

	/**
	 * POST /calculate — the same body as a save, calculated and returned, nothing saved (payroll's screen calls it while typing the
	 * PROPOSAL section). 422 {missing} when it cannot be calculated yet.
	 */
	public function calculate(CnbProposalRequest $request, TrnCandidateModel $candidate)
	{
		$data = $request->validated();
		if ($response = $this->checkBody($data, $candidate)) return $response;

		$computed = CnbProposalSheet::compute($data, $candidate->kode);
		if ($computed['missing']) {
			return response()->json(['success' => false, 'message' => 'The sheet cannot be calculated yet.', 'data' => ['missing' => $computed['missing'], 'messages' => CnbProposalSheet::messagesFor($computed['missing'])]], 422);
		}

		$hasil = $computed['hasil'];

		return $this->jsonTrue([
			'data' => ['hasil' => Arr::except($hasil, ['sheet', 'names', 'benefits', 'missing']), 'sheet' => $hasil['sheet'], 'benefits' => $hasil['benefits']],
			'message' => 'Calculated only, nothing was saved.',
		]);
	}

	/**
	 * POST /generate — the sheet laid out for the header: every component of the salary template with Current / Expected from the
	 * candidate's C&B form, the Proposal already typed kept, "Items by Criteria" filled from Salary by Criteria and locked; the other
	 * lines, the benefit lines and the typed components no longer in the template (dropped). Nothing is saved. 409 until HR confirmed
	 * the C&B form; 422 for an unknown template or a payroll location not of the company.
	 */
	public function generate(CnbProposalGenerateRequest $request, TrnCandidateModel $candidate)
	{
		if ($response = $this->formGate($candidate)) return $response;
		$data = CnbProposalSheet::withHeader($request->validated(), $candidate->kode);
		if (empty($data['kode_template_gaji']) || empty($data['tanggal_berlaku'])) {
			$missing = array_values(array_filter(['kode_template_gaji', 'tanggal_berlaku'], fn($f) => empty($data[$f])));
			return response()->json(['success' => false, 'message' => 'Pick the salary template and join date on the offering page first.', 'data' => ['missing' => $missing, 'messages' => CnbProposalSheet::messagesFor($missing)]], 422);
		}
		if (!PayrollRates::knows('mst_template_gaji', $data['kode_template_gaji'])) {
			return $this->jsonFalse(['message' => 'Unknown payroll code.', 'data' => ['unknown' => ['kode_template_gaji ' . $data['kode_template_gaji']]]], 422);
		}
		if ($response = $this->checkBody($data, $candidate)) return $response;

		return $this->jsonTrue(['data' => CnbProposalGenerator::generate($candidate, $data), 'message' => 'Generated only, nothing was saved.']);
	}

	/**
	 * Why the inputs on the offering page cannot change any more: an offer letter version was already sent (to VP HR, approved,
	 * offered to the candidate or accepted). Null when they can.
	 */
	public static function placementLock(TrnCandidateModel $candidate): ?string
	{
		$waiting = TrnCnbProposalModel::waitingOf($candidate->kode);
		if ($waiting) return "C&B proposal version {$waiting->versi} is waiting for VP HR: the inputs cannot change until VP HR decides.";
		$sent = \App\Recruitment\Models\TrnOfferingProposalModel::query()
			->whereHas('offering', fn($q) => $q->where('kode_candidate', $candidate->kode))
			->whereIn('status', [\App\Recruitment\Enums\OfferingProposalStatus::Submitted, \App\Recruitment\Enums\OfferingProposalStatus::Approved, \App\Recruitment\Enums\OfferingProposalStatus::Offered, \App\Recruitment\Enums\OfferingProposalStatus::Accepted])
			->orderByDesc('versi')->first(['id', 'versi', 'status', 'id_offering']);

		return $sent ? "Offer letter version {$sent->versi} is {$sent->status->value}: the C&B inputs cannot change now (ask for a revision of the letter first)." : null;
	}

	/** The candidate's header for the options: template, join date, PTKP and the BPJS types with their names. */
	private static function headerOptions(TrnCandidateModel $candidate): array
	{
		$header = CnbProposalSheet::header($candidate->kode);
		$name = fn(string $table, ?string $kode, string $column = 'nama') => $kode
			? DB::table(resolve('db_prefix') . resolve('db_payroll') . $table)->where('kode', $kode)->value($column) : null;

		return [
			'kode_template_gaji' => $candidate->kode_template_gaji,
			'tanggal_bergabung' => $candidate->tanggal_bergabung?->format('Y-m-d'),
			'kode_tipe_ptkp' => $header['kode_tipe_ptkp'] ?? null,
			'penempatan_terkunci' => self::placementLock($candidate),
			'bpjs_tk_mapping' => $header['kode_bpjs_tk'] ? ['kode' => $header['kode_bpjs_tk'], 'nama' => $name('mst_bpjs_tk', $header['kode_bpjs_tk'], 'formula')] : null,
			'bpjs_kes_mapping' => $header['kode_bpjs_kes'] ? ['kode' => $header['kode_bpjs_kes'], 'nama' => $name('mst_bpjs_kes', $header['kode_bpjs_kes'])] : null,
			// the header of the C&B Calculation Overview (name, position, job level, tax status, ...)
			'overview' => CnbProposalSheet::overview($candidate),
			// "Detail membership" (UAT 2026-12-02): BPJS TK / Kes templates and NPPs and the PPh template, from the payroll mappings
			'membership' => CnbProposalSheet::membership($candidate, $header),
		];
	}

	/** GET /koreksi — payroll's corrections of the candidate's C&B form lines (only the corrected lines). */
	public function koreksi(TrnCandidateModel $candidate)
	{
		return $this->jsonTrue(['data' => TrnCnbProposalKoreksiModel::query()->where('kode_candidate', $candidate->kode)->orderBy('id')->get()->map->present()->all()]);
	}

	/**
	 * PUT /koreksi — save one correction (one row per line and side; pindah / abaikan / nol replace each other). kode_field is a line of the
	 * candidate's C&B form, or "#<payroll code>" (ubah only) for a component the candidate did not fill; pindah needs a payroll
	 * component. Generate applies it; saved versions keep their own figures.
	 */
	public function saveKoreksi(CnbProposalKoreksiRequest $request, TrnCandidateModel $candidate)
	{
		$data = $request->validated();
		$field = $data['kode_field'];
		if ($data['aksi'] === 'rumus' && !in_array($field, CnbProposalCalculator::CURRENT_RUMUS, true)) {
			return $this->jsonFalse(['message' => 'Current dari rumus is only for ' . implode(', ', CnbProposalCalculator::CURRENT_RUMUS) . '.', 'data' => ['field' => 'kode_field']], 422);
		}
		// a line of the form (payroll's added lines included), or "#<kode>" not on the form: ubah only
		$onForm = array_key_exists($field, CnbFormDefinition::forForm($candidate));
		$synthetic = !$onForm && str_starts_with($field, '#');
		if ($data['aksi'] !== 'rumus' && ($synthetic ? $data['aksi'] !== 'ubah' || !PayrollRates::componentNames([substr($field, 1)]) : !$onForm)) {
			return $this->jsonFalse(['message' => "$field is not a line of the candidate's C&B form.", 'data' => ['field' => 'kode_field']], 422);
		}
		if ($data['aksi'] === 'pindah' && !PayrollRates::componentNames([$data['kode_komponen_gaji']])) {
			return $this->jsonFalse(['message' => 'Unknown payroll code.', 'data' => ['unknown' => [$data['kode_komponen_gaji']]]], 422);
		}

		$nik = $this->nik($request);
		$urutan = (int) ($data['urutan'] ?? 1);
		$sisi = $data['aksi'] === 'ubah' ? $data['sisi'] : 'semua';
		$values = [
			'aksi' => $data['aksi'],
			'kode_komponen_gaji' => $data['aksi'] === 'pindah' ? $data['kode_komponen_gaji'] : null,
			'mode' => $data['aksi'] === 'pindah' ? $data['mode'] : null,
			'jumlah' => $data['aksi'] === 'ubah' ? ($data['jumlah'] ?? null) : null,
			'basis' => $data['aksi'] === 'ubah' ? ($data['basis'] ?? null) : null,
			'alasan' => $data['alasan'] ?? null,
			'updated_by' => $nik,
		];
		$row = TrnCnbProposalKoreksiModel::query()->firstOrNew(['kode_candidate' => $candidate->kode, 'kode_field' => $field, 'urutan' => $urutan, 'sisi' => $sisi]);
		if (!$row->exists) $row->created_by = $nik;
		$row->fill($values)->save();

		return $this->jsonTrue(['data' => $row->refresh()->present(), 'message' => 'Correction saved.']);
	}

	/** DELETE /koreksi/{id} — back to what the candidate wrote. */
	public function deleteKoreksi(TrnCandidateModel $candidate, int $id)
	{
		$deleted = TrnCnbProposalKoreksiModel::query()->where('kode_candidate', $candidate->kode)->whereKey($id)->delete();
		if (!$deleted) return $this->jsonFalse('Correction not found.', 404);

		return $this->jsonTrue(['message' => 'Back to what the candidate wrote.']);
	}

	/**
	 * PUT /penempatan — the company, payroll location (one of the company's trn_detail_perusahaan rows) and job level payroll picks on
	 * the offering page, saved on the candidate. The C&B proposal sheet, the offer letter and the MCU letter read them there.
	 */
	public function savePlacement(CnbPlacementRequest $request, TrnCandidateModel $candidate)
	{
		if ($lock = self::placementLock($candidate)) return $this->jsonFalse($lock, 409);
		$data = $request->validated();
		if (!in_array($data['kode_lokasi_payroll'], array_column(PayrollRates::payrollLocations($data['kode_perusahaan']), 'kode'), true)) {
			return $this->jsonFalse(['message' => "Payroll location {$data['kode_lokasi_payroll']} is not a location of company {$data['kode_perusahaan']}.", 'data' => ['field' => 'kode_lokasi_payroll']], 422);
		}
		if (!PayrollRates::templateBelongsToCompany($data['kode_perusahaan'], $data['kode_template_gaji'])) {
			return $this->jsonFalse(['message' => "Salary template {$data['kode_template_gaji']} is not a template of company {$data['kode_perusahaan']}.", 'data' => ['field' => 'kode_template_gaji']], 422);
		}
		$candidate->update([...$data, 'updated_by' => $this->nik($request)]);
		$header = CnbProposalSheet::header($candidate->kode);

		return $this->jsonTrue(['data' => $header, 'message' => 'Saved.']);
	}

	/** POST / — save a new version (the next number). The inputs are kept even when the calculation is incomplete (`blocked_by`). */
	public function store(CnbProposalRequest $request, TrnCandidateModel $candidate)
	{
		if ($response = $this->formGate($candidate)) return $response;
		if ($response = $this->waitingGate($candidate)) return $response;
		$data = $request->validated();
		if ($response = $this->checkBody($data, $candidate)) return $response;
		if ($response = $this->sheetGate($candidate, $this->generateInput($candidate, $data))) return $response;

		$proposal = CnbProposalSheet::store($candidate->kode, $data, $this->nik($request));

		return $this->saved($proposal, "Version {$proposal->versi} saved");
	}

	/** PUT /{versi} — re-save a version that no submitted letter version uses; a locked one answers 409 (duplicate it instead). */
	public function update(CnbProposalRequest $request, TrnCandidateModel $candidate, int $versi)
	{
		$proposal = $this->find($candidate, $versi);
		if (!$proposal) return $this->notFound($versi);
		if ($proposal->isLocked()) {
			return $this->jsonFalse("Version $versi was sent to VP HR (or is used by an offer letter); duplicate it (POST .../$versi/duplicate) to change the figures.", 409);
		}
		$data = $request->validated();
		if ($response = $this->checkBody($data, $candidate)) return $response;
		if ($response = $this->sheetGate($candidate, $this->generateInput($candidate, $data))) return $response;

		return $this->saved(CnbProposalSheet::update($proposal, $data, $this->nik($request)), "Version $versi saved");
	}

	/** POST /{versi}/duplicate — the next version, copied from this one (locked or not) and calculated again. */
	public function duplicate(Request $request, TrnCandidateModel $candidate, int $versi)
	{
		$from = $this->find($candidate, $versi);
		if (!$from) return $this->notFound($versi);
		if ($response = $this->formGate($candidate)) return $response;
		if ($response = $this->waitingGate($candidate)) return $response;

		$proposal = CnbProposalSheet::duplicate($from, $this->nik($request));

		return $this->saved($proposal, "Version {$proposal->versi} drafted from version $versi");
	}

	/**
	 * POST /{versi}/submit {catatan?} — send the latest version to VP HR. It must be the newest version, still a draft, calculated, and
	 * valid (made with the inputs on the offering page as they are now); no other version may be waiting. The version is then locked.
	 */
	public function submit(Request $request, TrnCandidateModel $candidate, int $versi)
	{
		$data = $request->validate(['catatan' => ['nullable', 'string', 'max:2000']]);
		$proposal = $this->find($candidate, $versi);
		if (!$proposal) return $this->notFound($versi);
		$latest = TrnCnbProposalModel::latestOf($candidate->kode);
		if ($latest?->id !== $proposal->id) return $this->jsonFalse("Only the newest version (v{$latest?->versi}) can be sent to VP HR.", 409);
		if ($response = $this->waitingGate($candidate)) return $response;
		if (($proposal->status ?? 'draft') !== TrnCnbProposalModel::STATUS_DRAFT) {
			return $this->jsonFalse("Version $versi is {$proposal->status}; make a new version to send again.", 409);
		}
		if (!$proposal->dihitung_at) return $this->jsonFalse("Version $versi is not calculated yet.", 422);
		// a version saved before the other lines had to be dealt with is held here too
		if ($response = $this->sheetGate($candidate, $this->generateInput($candidate, $proposal->toArray()))) return $response;
		$changed = CnbProposalSheet::changedInputs($proposal);
		if ($changed) {
			return $this->jsonFalse(['message' => "Version $versi was calculated with other inputs (" . CnbProposalSheet::changedText($changed) . '); edit it first.', 'data' => ['isian_berubah' => $changed]], 422);
		}

		$nik = $this->nik($request);
		DB::transaction(function () use ($proposal, $data, $nik) {
			$proposal->update(['status' => TrnCnbProposalModel::STATUS_SUBMITTED, 'submitted_at' => now(resolve('app_timezone')), 'submitted_by' => $nik,
				'catatan_kirim' => $data['catatan'] ?? null, 'decided_at' => null, 'decided_by' => null, 'catatan_keputusan' => null, 'updated_by' => $nik]);
			$proposal->history()->create(['aksi' => 'kirim', 'catatan' => $data['catatan'] ?? null, 'nik' => $nik, 'created_at' => now(resolve('app_timezone'))]);
		});

		return $this->jsonTrue(['data' => CnbProposalSheet::present($proposal->refresh()), 'message' => "Version $versi sent to VP HR."]);
	}

	/**
	 * 409 while a version of the candidate waits for VP HR (nothing may change until VP HR decides), or while the candidate's offering
	 * is open on an agreed offer (the candidate said yes to an approved version; cancel the offering to change the numbers).
	 */
	private function waitingGate(TrnCandidateModel $candidate)
	{
		$waiting = TrnCnbProposalModel::waitingOf($candidate->kode);
		if ($waiting) return $this->jsonFalse("Version {$waiting->versi} is waiting for VP HR; wait for the decision first.", 409);
		$offer = self::agreedOffer($candidate);

		return $offer ? $this->jsonFalse('The candidate agreed to C&B proposal version ' . ($offer->cnbProposal?->versi ?? '-')
			. '; cancel the offering first to change the numbers.', 409) : null;
	}

	/** The latest version of the candidate's open offering when it carries an agreed offer (approved, offered or accepted), else null. */
	private static function agreedOffer(TrnCandidateModel $candidate): ?TrnOfferingProposalModel
	{
		$offering = $candidate->latestOffering();
		if (!$offering?->isOpen()) return null;
		$latest = $offering->latestProposal();

		return $latest && $latest->id_cnb_proposal
			&& in_array($latest->status, [OfferingProposalStatus::Approved, OfferingProposalStatus::Offered, OfferingProposalStatus::Accepted], true)
			? $latest : null;
	}

	/**
	 * POST /{versi}/jawaban {jawaban: setuju|nego|tolak, catatan?, kode_alasan?} — payroll records the candidate's answer to the latest
	 * version after VP HR approved it (spec 2026-11-20-offering-letter-generate-design.md). Once per version.
	 * - setuju: opens the offering when none is open and writes the next offer version (status approved) from the approved C&B proposal;
	 *   the offering letter is then previewed and sent to the portal.
	 * - nego: only recorded; payroll makes a new version (Duplicate) and sends it to VP HR again.
	 * - tolak: opens the offering when none is open and closes it failed with the reason (the candidate fails the offering).
	 * No email to the candidate: the answer was given by phone.
	 */
	public function answer(CnbAnswerRequest $request, TrnCandidateModel $candidate, int $versi)
	{
		$nik = $this->nik($request);
		if (!OfferingRoles::isCnb($nik)) return $this->jsonFalse('Only C&B/Payroll records the candidate\'s answer.', 403);
		$proposal = $this->find($candidate, $versi);
		if (!$proposal) return $this->notFound($versi);
		$latest = TrnCnbProposalModel::latestOf($candidate->kode);
		if ($latest?->id !== $proposal->id) return $this->jsonFalse("Only the newest version (v{$latest?->versi}) can be answered.", 409);
		if ($proposal->status !== TrnCnbProposalModel::STATUS_APPROVED) return $this->jsonFalse("Version $versi is not approved by VP HR.", 409);
		if ($proposal->jawaban_kandidat) return $this->jsonFalse("The candidate already answered version $versi ({$proposal->jawaban_kandidat}).", 409);

		$data = $request->validated();
		$jawaban = $data['jawaban'];
		$opensOffering = $jawaban !== TrnCnbProposalModel::JAWABAN_NEGO;
		if ($opensOffering) {
			if (!$candidate->hasStep(RecruitmentStep::Offering)) return $this->jsonFalse("The offering is not in this candidate's process.", 409);
			if (!$candidate->isInProcess()) return $this->jsonFalse("A candidate who is {$candidate->status_rekrutmen->value} cannot get an offering.", 409);
			if ($response = $this->stepNotOpen($candidate, RecruitmentStep::Offering)) return $response;
			$open = $candidate->latestOffering();
			if ($open?->isOpen() && $open->latestProposal() && !$open->latestProposal()->status->allowsNextVersion()) {
				return $this->jsonFalse('The open offering already has an offer in progress; cancel it first.', 409);
			}
		}

		DB::transaction(function () use ($candidate, $proposal, $data, $jawaban, $nik, $opensOffering) {
			$now = now(resolve('app_timezone'));
			$proposal->update(['jawaban_kandidat' => $jawaban, 'jawaban_at' => $now, 'jawaban_by' => $nik,
				'catatan_jawaban' => $data['catatan'] ?? null, 'updated_by' => $nik]);
			$proposal->history()->create(['aksi' => $jawaban, 'catatan' => $data['catatan'] ?? null, 'nik' => $nik, 'created_at' => $now]);
			if (!$opensOffering) return;

			$offering = $candidate->latestOffering();
			if (!$offering?->isOpen()) {
				$offering = $candidate->offerings()->create(['status' => OfferingStatus::Open, 'created_by' => $nik, 'updated_by' => $nik]);
				CandidateHistory::log($candidate, CandidateAction::OfferingOpened, RecruitmentStep::Offering, ['reference' => $offering->id, 'quiet' => true]);
			}
			// Setuju: the join date agreed on the call goes on the candidate (the offer letter, MCU and onboarding read it there)
			if ($jawaban === TrnCnbProposalModel::JAWABAN_SETUJU) {
				$candidate->update(['tanggal_bergabung' => $data['tanggal_bergabung'], 'updated_by' => $nik]);
			}
			if ($jawaban === TrnCnbProposalModel::JAWABAN_TOLAK) {
				CandidateHistory::log($candidate, CandidateAction::OfferDeclined, RecruitmentStep::Offering,
					['reference' => $offering->id, 'reason' => $data['kode_alasan'], 'note' => $data['catatan'] ?? null, 'quiet' => true]);
				$offering->close(OfferingStatus::Failed, $nik);

				return;
			}
			$offering->proposals()->create([
				...OfferingLetter::terms($candidate, $proposal),
				'versi' => ((int) $offering->proposals()->max('versi')) + 1,
				'status' => OfferingProposalStatus::Approved,
				'created_by' => $nik, 'updated_by' => $nik,
			]);
			$candidate->recalculateRecruitmentStatus($nik);
		});

		$message = match ($jawaban) {
			TrnCnbProposalModel::JAWABAN_SETUJU => 'The candidate agreed; the offering letter can be sent now.',
			TrnCnbProposalModel::JAWABAN_NEGO => 'Negotiation recorded; make a new version and send it to VP HR.',
			default => 'The candidate declined; the offering failed.',
		};

		return $this->jsonTrue(['data' => CnbProposalSheet::present($proposal->refresh()), 'message' => $message]);
	}

	/** The answer of a save: the stored version, and why it is not calculated when it is not. */
	private function saved(TrnCnbProposalModel $proposal, string $what)
	{
		$data = CnbProposalSheet::present($proposal);

		return $this->jsonTrue([
			'data' => $data,
			'blocked_by' => $data['blocked_by'],
			'message' => $data['blocked_by'] ? "$what, but the calculation is incomplete." : "$what and calculated.",
		]);
	}
}
