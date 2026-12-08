<?php

namespace App\Recruitment\Support;

use App\Recruitment\Models\TrnCandidateModel;
use App\Recruitment\Models\TrnCnbProposalBenefitModel;
use App\Recruitment\Models\TrnCnbProposalItemModel;
use App\Recruitment\Models\TrnCnbProposalModel;
use Carbon\Carbon;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

/**
 * The C&B proposal versions of a candidate (spec 2026-11-12-cnb-proposal-versions-design.md): the stateless calculation, saving a
 * version with the finished result, duplicating one, and reading a stored one. The maths is in CnbProposalCalculator, the payroll reads
 * in PayrollRates, the Excel-shaped view in ProposalSheetView; the controllers stay thin.
 *
 * Input shape (the validated request body) used by compute / store / update:
 *   tanggal_berlaku, kode_template_gaji, kode_bpjs_tk, kode_bpjs_kes, kode_tipe_ptkp, current_rumus (CnbProposalCalculator::CURRENT_RUMUS),
 *   lines    [['kode_komponen_gaji', 'sisi' (current|proposal), 'periode', 'peran', 'basis', 'jumlah']],
 *   benefits [['kode_field'?, 'urutan'?, 'nama', 'cnb_isian', 'nilai_current', 'nilai_expected', 'nilai_proposal', 'keterangan'?]]
 */
class CnbProposalSheet
{
	/** The inputs picked on the offering page (with the BPJS types they map to) that a version is calculated with. */
	public const HEADER_KEYS = [
		'tanggal_berlaku', 'kode_template_gaji', 'kode_tipe_ptkp', 'kode_tingkat_jabatan', 'kode_perusahaan', 'kode_lokasi_payroll',
		'kode_bpjs_tk', 'kode_bpjs_kes',
	];

	/** Readable names of HEADER_KEYS, for "the inputs changed" messages. */
	public const HEADER_LABELS = [
		'tanggal_berlaku' => 'Join date', 'kode_template_gaji' => 'Salary template', 'kode_tipe_ptkp' => 'PTKP',
		'kode_tingkat_jabatan' => 'Tingkat jabatan', 'kode_perusahaan' => 'Perusahaan', 'kode_lokasi_payroll' => 'Lokasi payroll',
		'kode_bpjs_tk' => 'BPJS TK', 'kode_bpjs_kes' => 'BPJS Kesehatan',
	];

	/** What each code of `missing` / `blocked_by` means for a person, so the screen does not have to print raw codes. */
	public const MISSING_MESSAGES = [
		'tanggal_berlaku' => 'Pick the join date on the offering page.',
		'kode_template_gaji' => 'Pick the salary template on the offering page.',
		'kode_bpjs_tk' => 'No BPJS TK type for the company, payroll location and employee type (mst_bpjs_tk_detail) with a rate in force on the join date and a formula for the salary template.',
		'kode_bpjs_kes' => 'No BPJS Kesehatan type for the job level (mst_bpjs_kes_detail) with a rate in force on the join date and a formula for the salary template.',
		'kode_tipe_ptkp' => 'Pick the PTKP status on the offering page.',
		'bpjs_tk_formula' => 'The BPJS TK type has no formula in payroll for this salary template.',
		'unsupported_bpjs_formula' => 'This BPJS TK type is not supported yet; only "Salary Template" types can be calculated.',
		'bpjs_tk_rate' => 'The BPJS TK rate for the effective date is missing in payroll.',
		'bpjs_kes_formula' => 'The BPJS Kesehatan type has no formula in payroll for this salary template.',
		'bpjs_kes_rate' => 'The BPJS Kesehatan rate for the effective date is missing in payroll.',
		'ptkp' => 'The PTKP amounts for this tax status and effective date are missing in payroll.',
		'pph_tarif' => 'The income tax rates (Pasal 17) for the effective date are missing in payroll.',
		'biaya_jabatan' => 'The biaya jabatan (occupational expense) for the effective date is missing in payroll.',
		'pph_template' => 'No PPh template in payroll for the candidate\'s company, location and employee type (mst_template_pph_detail_kriteria); the company is picked on the C&B proposal, the location and employee type come from the PTK.',
	];

	/**
	 * The readable text of each code, keyed by the code (an unknown code gets the code itself).
	 *
	 * @param  array<int, string>  $codes
	 * @return array<string, string>
	 */
	public static function messagesFor(array $codes): array
	{
		$messages = [];
		foreach ($codes as $code) $messages[$code] = self::MISSING_MESSAGES[$code] ?? $code;

		return $messages;
	}

	/** The effective date and the choices still empty in the input. */
	public static function missingChoices(array $input): array
	{
		$missing = [];
		foreach (['tanggal_berlaku', ...TrnCnbProposalModel::CHOICES] as $field) {
			if (empty($input[$field])) $missing[] = $field;
		}

		return $missing;
	}

	/**
	 * The lines split by side, in the shape CnbProposalCalculator takes.
	 *
	 * @return array{0: array, 1: array}  [current, proposal]
	 */
	public static function sides(array $lines): array
	{
		$shape = fn(array $line): array => [
			'kode' => $line['kode_komponen_gaji'], 'jumlah' => (float) $line['jumlah'], 'basis' => $line['basis'] ?? 'gross',
			'periode' => $line['periode'] ?? 'bulanan', 'peran' => $line['peran'] ?? null,
			'potongan' => !empty($line['potongan']),
		];
		$bySide = fn(string $sisi): array => array_values(array_map($shape, array_filter($lines, fn(array $line): bool => $line['sisi'] === $sisi)));

		return [$bySide('current'), $bySide('proposal')];
	}

	/** A benefit row: kode_field, urutan, nama, cnb_isian and the answer per side, with a note. */
	private static function benefitRow(array $row): array
	{
		return [
			'kode_field' => $row['kode_field'] ?? null,
			'urutan' => (int) ($row['urutan'] ?? 1),
			'nama' => $row['nama'] ?? null,
			'cnb_isian' => $row['cnb_isian'] ?? null,
			'nilai_current' => $row['nilai_current'] ?? null,
			'nilai_expected' => $row['nilai_expected'] ?? null,
			'nilai_proposal' => $row['nilai_proposal'] ?? null,
			'keterangan' => $row['keterangan'] ?? null,
		];
	}

	/** The benefit rows as the sheet shows them. */
	private static function benefitRows(array $benefits): array
	{
		return array_values(array_map(fn(array $row): array => self::benefitRow($row), $benefits));
	}

	/**
	 * The pure part of the calculation: no database. $payroll is PayrollRates::forCalc() (null while the choices are incomplete).
	 * Returns the complete stored result (hasil: the calculator's figures at the top level when it could be calculated, plus the finished
	 * `sheet`, the component `names`, the `benefits` rows and `missing`, the reasons it could not be calculated) and what is missing;
	 * with something missing only the typed lines show.
	 *
	 * @return array{hasil: array, missing: array}
	 */
	public static function assemble(array $input, ?array $payroll, array $names): array
	{
		[$current, $proposed] = self::sides($input['lines'] ?? []);
		$missing = self::missingChoices($input);
		if ($payroll && $payroll['missing']) $missing = [...$missing, ...$payroll['missing']];
		$missing = array_values(array_unique($missing));

		$result = null;
		if (!$missing && $payroll) {
			$result = CnbProposalCalculator::calculate($current, $proposed, $payroll['rates'], $input['current_rumus'] ?? []);
			$result['sumber'] = $payroll['info'];
		}
		$benefits = self::benefitRows($input['benefits'] ?? []);
		// until payroll picks the payroll location the PPh template is not read: every component is taxed (say so on the sheet)
		$warnings = $result && empty($result['sumber']['pph_template'])
			? [['jenis' => 'lokasi_payroll_kosong', 'pesan' => 'Payroll location not picked yet: every component is taxed until it is (the PPh template decides what is taxed).']]
			: [];
		$sheet = ProposalSheetView::build($current, $proposed, $result, $names, ['benefits' => $benefits, 'warnings' => $warnings]);

		// the inputs it was calculated with: a later change on the offering page makes the version out of date
		$header = array_intersect_key($input, array_flip(self::HEADER_KEYS));

		return ['hasil' => [...($result ?? []), 'sheet' => $sheet, 'names' => $names, 'benefits' => $benefits, 'missing' => $missing, 'header' => $header], 'missing' => $missing];
	}

	/**
	 * The stateless calculation: reads the payroll masters (rates, formulas, names), writes nothing.
	 *
	 * @return array{hasil: array, missing: array}
	 */
	public static function compute(array $input, ?string $kodeCandidate = null): array
	{
		if ($kodeCandidate) $input = self::withHeader($input, $kodeCandidate);
		$input = self::withFormulas($input);
		$payroll = null;
		if (!self::missingChoices($input)) {
			$payroll = PayrollRates::forCalc(
				$input['kode_template_gaji'], $input['kode_bpjs_tk'], $input['kode_bpjs_kes'], $input['kode_tipe_ptkp'],
				Carbon::parse($input['tanggal_berlaku'])->format('Y-m-d'), $kodeCandidate ? self::taxCriteria($kodeCandidate, $input) : [],
			);
		}
		$codes = array_column($input['lines'] ?? [], 'kode_komponen_gaji');
		// a line of a deduction component (iod Deduction) is a typed deduction, whatever the screen sent
		$isDeduction = array_flip(PayrollRates::deductionComponents(array_values(array_unique($codes))));
		foreach ($input['lines'] ?? [] as $i => $line) {
			$input['lines'][$i]['potongan'] = isset($isDeduction[$line['kode_komponen_gaji'] ?? '']);
		}
		$deductions = array_filter($payroll['info']['kode_potongan'] ?? []);
		$names = PayrollRates::componentNames(array_values(array_unique([...$codes, ...$deductions])));
		$result = self::assemble($input, $payroll, $names);
		if (isset($result['hasil']['sheet']['deductions_monthly'])) {
			$result['hasil']['sheet']['deductions_monthly'] = self::categorised($result['hasil']['sheet']['deductions_monthly']);
		}

		return $result;
	}

	/** The monthly deduction rows with the `kategori` of their component, read from the master now (ProposalSheetView::withCategories). */
	private static function categorised(?array $rows): ?array
	{
		$codes = array_values(array_unique(array_filter(array_map(fn($row) => is_array($row) ? ($row['kode'] ?? null) : null, $rows ?? []))));

		return ProposalSheetView::withCategories($rows, PayrollRates::componentCategories($codes));
	}

	/** The columns of a version that come from the input and from its calculation. */
	private static function columns(array $input, array $computed): array
	{
		return [
			...array_combine(TrnCnbProposalModel::CHOICES, array_map(fn(string $field) => $input[$field] ?? null, TrnCnbProposalModel::CHOICES)),
			'tanggal_berlaku' => $input['tanggal_berlaku'] ?? null,
			'kode_tingkat_jabatan' => $input['kode_tingkat_jabatan'] ?? null,
			'current_rumus' => ($input['current_rumus'] ?? []) ? implode(',', $input['current_rumus']) : null,
			'hasil' => $computed['hasil'],
			'dihitung_at' => $computed['missing'] ? null : now(resolve('app_timezone')),
		];
	}

	private static function writeRows(TrnCnbProposalModel $proposal, array $input, ?string $nik): void
	{
		foreach ($input['lines'] ?? [] as $line) {
			TrnCnbProposalItemModel::create([
				'id_cnb_proposal' => $proposal->id, 'kode_komponen_gaji' => $line['kode_komponen_gaji'], 'sisi' => $line['sisi'],
				'periode' => $line['periode'] ?? 'bulanan', 'peran' => $line['peran'] ?? null, 'basis' => $line['basis'] ?? 'gross',
				'jumlah' => $line['jumlah'], 'created_by' => $nik, 'updated_by' => $nik,
			]);
		}
		foreach ($input['benefits'] ?? [] as $row) {
			TrnCnbProposalBenefitModel::create([
				'id_cnb_proposal' => $proposal->id, ...self::benefitRow($row), 'created_by' => $nik, 'updated_by' => $nik,
			]);
		}
	}

	/**
	 * The header of the candidate's C&B proposal, all picked on the offering page and kept on the candidate (the sheet has no choices):
	 * join date (the effective date), salary template, PTKP (else the C&B form's), job level, company and payroll location; BPJS TK and
	 * Kes from the payroll mappings (PayrollRates::bpjsTkFor / bpjsKesFor). A value not found is null (the calculation says what is
	 * missing).
	 */
	public static function header(string $kodeCandidate): array
	{
		$candidate = TrnCandidateModel::query()->whereKey($kodeCandidate)->first();
		if (!$candidate) return [];
		$date = $candidate->tanggal_bergabung ? Carbon::parse($candidate->tanggal_bergabung)->format('Y-m-d') : null;
		$tipe = self::taxCriteria($kodeCandidate)['kode_tipe_karyawan'];
		$template = $candidate->kode_template_gaji;
		$on = $date ?? now(resolve('app_timezone'))->format('Y-m-d');

		return [
			// the date the rates are read on: the join date once the candidate agreed (Setuju), else today (UAT 2026-12-02: the join
			// date is no longer picked before the proposal)
			'tanggal_berlaku' => $on,
			'kode_template_gaji' => $template,
			'kode_tipe_ptkp' => $candidate->kode_tipe_ptkp ?? $candidate->cnb?->kode_tipe_ptkp,
			'kode_tingkat_jabatan' => $candidate->kode_tingkat_jabatan,
			'kode_perusahaan' => $candidate->kode_perusahaan,
			'kode_lokasi_payroll' => $candidate->kode_lokasi_payroll,
			'kode_bpjs_tk' => PayrollRates::bpjsTkFor($candidate->kode_perusahaan, $candidate->kode_lokasi_payroll, $tipe, $template, $on),
			'kode_bpjs_kes' => PayrollRates::bpjsKesFor($candidate->kode_tingkat_jabatan, $template, $on),
		];
	}

	/**
	 * The inputs that changed since a version was calculated: HEADER_KEYS whose value differs from the candidate's header now. What a
	 * version was made with is its own columns (join date, template, PTKP, job level, BPJS TK / Kes) and, for company and payroll
	 * location, the inputs kept in hasil.header (a version saved before they were kept is not judged on those two). Empty = still valid.
	 */
	public static function changedInputs(TrnCnbProposalModel $proposal, ?array $now = null): array
	{
		static $headers = [];
		$now ??= $headers[$proposal->kode_candidate] ??= self::header($proposal->kode_candidate);
		$kept = is_array($proposal->hasil['header'] ?? null) ? $proposal->hasil['header'] : [];
		$stored = [
			...$kept,
			'tanggal_berlaku' => $proposal->tanggal_berlaku?->format('Y-m-d'),
			'kode_template_gaji' => $proposal->kode_template_gaji,
			'kode_tipe_ptkp' => $proposal->kode_tipe_ptkp,
			'kode_tingkat_jabatan' => $proposal->kode_tingkat_jabatan,
			'kode_bpjs_tk' => $proposal->kode_bpjs_tk,
			'kode_bpjs_kes' => $proposal->kode_bpjs_kes,
		];
		$changed = [];
		foreach (self::HEADER_KEYS as $key) {
			// the calculation date follows the day (or the join date picked at Setuju), not a choice payroll made: never "changed"
			if ($key === 'tanggal_berlaku') continue;
			if (!array_key_exists($key, $stored)) continue;
			if ((string) ($stored[$key] ?? '') !== (string) ($now[$key] ?? '')) $changed[] = $key;
		}

		return $changed;
	}

	/**
	 * The approval of a version: status (draft, submitted, approved, revision_requested), who sent it and when with the note, who
	 * decided and when with the note. Names are the people's names from mst_biodata.
	 */
	public static function approval(TrnCnbProposalModel $proposal): array
	{
		$name = fn(?string $nik) => $nik ? DB::table(resolve('db_prefix') . resolve('db_hr_master') . 'mst_biodata')->where('nik', $nik)->value('nama') : null;

		return [
			'status' => $proposal->status ?? TrnCnbProposalModel::STATUS_DRAFT,
			'submitted_at' => $proposal->submitted_at?->format('Y-m-d H:i:s'),
			'submitted_by' => $proposal->submitted_by,
			'submitted_by_nama' => $name($proposal->submitted_by),
			'catatan_kirim' => $proposal->catatan_kirim,
			'decided_at' => $proposal->decided_at?->format('Y-m-d H:i:s'),
			'decided_by' => $proposal->decided_by,
			'decided_by_nama' => $name($proposal->decided_by),
			'catatan_keputusan' => $proposal->catatan_keputusan,
			'jawaban_kandidat' => $proposal->jawaban_kandidat,
			'jawaban_at' => $proposal->jawaban_at?->format('Y-m-d H:i:s'),
			'jawaban_by' => $proposal->jawaban_by,
			'jawaban_by_nama' => $name($proposal->jawaban_by),
			'catatan_jawaban' => $proposal->catatan_jawaban,
		];
	}

	/** {valid, isian_berubah: [keys], isian_berubah_teks} of a version. */
	public static function validity(TrnCnbProposalModel $proposal): array
	{
		$changed = self::changedInputs($proposal);

		return ['valid' => !$changed, 'isian_berubah' => $changed, 'isian_berubah_teks' => $changed ? self::changedText($changed) : null];
	}

	/** The readable form of changedInputs(): "PTKP, Salary template". */
	public static function changedText(array $changed): string
	{
		return implode(', ', array_map(fn($k) => self::HEADER_LABELS[$k] ?? $k, $changed));
	}

	/** The body with the candidate's header on top (the header always wins: payroll picks it on the offering page, not in the body). */
	/**
	 * The Proposal lines of the formula components (mst_komponen_gaji.formula_cnb_proposal, e.g. THR = I01+I31) worked out here from
	 * the other Proposal lines, whatever the screen sent: the sheet shows them locked. Needs kode_template_gaji; see applyFormulas().
	 */
	public static function withFormulas(array $input): array
	{
		if (empty($input['kode_template_gaji'])) return $input;
		$formulas = [];
		foreach (PayrollRates::templateComponents($input['kode_template_gaji']) as $c) {
			if (!empty($c['formula']) && $c['cnb'] && ($c['iod'] ?? 'Income') !== 'Deduction') $formulas[$c['kode']] = $c;
		}

		return self::applyFormulas($input, $formulas);
	}

	/**
	 * Pure part of withFormulas(). $formulas [kode => {formula: codes, kategori}]: each one's Proposal line = the sum of the Proposal
	 * lines of its codes (another formula component counts 0, a code without a line counts 0); 0 drops the line. A line the screen did
	 * not send is added with the period and role of the component's Current line, else annual when its kategori_cnb is annual.
	 */
	public static function applyFormulas(array $input, array $formulas): array
	{
		if (!$formulas) return $input;
		$lines = $input['lines'] ?? [];
		$sum = [];
		foreach ($lines as $line) {
			$kode = $line['kode_komponen_gaji'] ?? null;
			if ($line['sisi'] === 'proposal' && !isset($formulas[$kode])) $sum[$kode] = ($sum[$kode] ?? 0.0) + (float) $line['jumlah'];
		}
		foreach ($formulas as $kode => $component) {
			$value = (float) array_sum(array_map(fn(string $c) => $sum[$c] ?? 0.0, $component['formula']));
			$current = null;
			$found = false;
			foreach ($lines as $i => $line) {
				if (($line['kode_komponen_gaji'] ?? null) !== $kode) continue;
				if ($line['sisi'] === 'current') $current = $line;
				if ($line['sisi'] !== 'proposal') continue;
				if ($found || $value == 0.0) {
					unset($lines[$i]);
				} else {
					$lines[$i]['jumlah'] = $value;
				}
				$found = true;
			}
			if (!$found && $value != 0.0) {
				$lines[] = [
					'kode_komponen_gaji' => $kode, 'sisi' => 'proposal', 'jumlah' => $value, 'basis' => 'gross',
					'periode' => $current['periode'] ?? (($component['kategori'] ?? null) === 'annual' ? 'tahunan' : 'bulanan'),
					'peran' => $current['peran'] ?? null,
				];
			}
		}
		$input['lines'] = array_values($lines);

		return $input;
	}

	public static function withHeader(array $input, string $kodeCandidate): array
	{
		return [...$input, ...self::header($kodeCandidate)];
	}

	/**
	 * What picks the candidate's PPh template: the company and the payroll location (the body's when sent, else the candidate's,
	 * trn_candidate.kode_perusahaan / kode_lokasi_payroll) and the employee type of the PTK. A value not found is null.
	 *
	 * @return array{kode_perusahaan: ?string, kode_lokasi: ?string, kode_tipe_karyawan: ?string}
	 */
	public static function taxCriteria(string $kodeCandidate, array $input = []): array
	{
		$candidate = TrnCandidateModel::query()->whereKey($kodeCandidate)->first(['kode', 'kode_perusahaan', 'kode_lokasi_payroll', 'kode_talent_request']);
		[$company, $location] = self::companyAndLocation($candidate, $input);
		$tipe = $candidate?->kode_talent_request
			? DB::table(TalentRequest::table())->where('kode', $candidate->kode_talent_request)->value('kode_tipe_karyawan')
			: null;

		return ['kode_perusahaan' => $company, 'kode_lokasi' => $location, 'kode_tipe_karyawan' => $tipe];
	}

	/**
	 * The company and payroll location a body asks for, falling back to the candidate's. A body that changes the company without a
	 * location drops the candidate's location (it belonged to the other company).
	 *
	 * @return array{0: ?string, 1: ?string}
	 */
	public static function companyAndLocation(?TrnCandidateModel $candidate, array $input): array
	{
		$company = array_key_exists('kode_perusahaan', $input) && filled($input['kode_perusahaan']) ? $input['kode_perusahaan'] : $candidate?->kode_perusahaan;
		if (array_key_exists('kode_lokasi_payroll', $input) && filled($input['kode_lokasi_payroll'])) return [$company, $input['kode_lokasi_payroll']];

		return [$company, $company === $candidate?->kode_perusahaan ? $candidate?->kode_lokasi_payroll : null];
	}

	/** The active job levels for the header: [{kode, nama}]. */
	public static function jobLevels(): array
	{
		return DB::table(resolve('db_prefix') . resolve('db_hr_master') . 'mst_tingkat_jabatan')->where('aktif', 1)->orderBy('kode')
			->get(['kode', 'nama'])->map(fn($row) => ['kode' => $row->kode, 'nama' => $row->nama])->all();
	}

	/**
	 * What the PTK fixes for the sheet, read only: the slot's position, department and physical location (structure detail ->
	 * trn_posisi -> trn_department) and the employee type. Each {kode, nama}, or null when not found.
	 */
	public static function ptkInfo(TrnCandidateModel $candidate): array
	{
		$prefix = resolve('db_prefix');
		$hrMaster = $prefix . resolve('db_hr_master');
		$hrTrn = $prefix . resolve('db_hr_transaksi');
		$ptk = $candidate->kode_talent_request
			? DB::table(TalentRequest::table())->where('kode', $candidate->kode_talent_request)->first(['id_struktur_organisasi_detail', 'kode_tipe_karyawan'])
			: null;
		$slot = $ptk?->id_struktur_organisasi_detail ? DB::table($hrMaster . 'mst_struktur_organisasi_detail as d')
			->join($hrTrn . 'trn_posisi as p', 'p.id', '=', 'd.id_trn_posisi')
			->join($hrTrn . 'trn_department as dep', 'dep.id', '=', 'p.id_trn_department')
			->leftJoin($hrMaster . 'mst_posisi as mp', 'mp.kode', '=', 'p.kode_posisi')
			->leftJoin($hrMaster . 'mst_department as md', 'md.kode', '=', 'dep.kode_department')
			->leftJoin($hrMaster . 'mst_lokasi as ml', 'ml.kode', '=', 'dep.kode_lokasi')
			->where('d.id', $ptk->id_struktur_organisasi_detail)
			->first(['p.kode_posisi', DB::raw("COALESCE(NULLIF(TRIM(d.alias), ''), mp.nama) as posisi"), 'dep.kode_department', 'md.nama as department', 'dep.kode_lokasi', 'ml.nama as lokasi']) : null;
		$tipe = $ptk?->kode_tipe_karyawan;
		$pair = fn(?string $kode, ?string $nama): ?array => $kode ? ['kode' => $kode, 'nama' => $nama] : null;

		return [
			'posisi' => $pair($slot?->kode_posisi, $slot?->posisi),
			'department' => $pair($slot?->kode_department, $slot?->department),
			'lokasi_fisik' => $pair($slot?->kode_lokasi, $slot?->lokasi),
			'tipe_karyawan' => $pair($tipe, $tipe ? DB::table($hrMaster . 'mst_tipe_karyawan')->where('kode', $tipe)->value('nama') : null),
		];
	}

	/**
	 * The header of the C&B Calculation Overview (UAT 2026-11-24, as the business Excel): name, position, job level, tax status,
	 * date of birth, business unit, last company, location type, point of hire and join date. Each value is null when unknown.
	 * Business unit = the company's business group's unit; location type = the type of the PTK's work location; the tax status and
	 * the last company come from the candidate's C&B form.
	 */
	public static function overview(TrnCandidateModel $candidate): array
	{
		$hrMaster = resolve('db_prefix') . resolve('db_hr_master');
		$ptk = self::ptkInfo($candidate);
		$form = $candidate->cnb;
		$name = fn(string $table, ?string $kode): ?string => $kode ? DB::table($hrMaster . $table)->where('kode', $kode)->value('nama') : null;
		$lokasi = fn(?string $kode) => $kode ? DB::table($hrMaster . 'mst_lokasi')->where('kode', $kode)->first(['kode', 'nama', 'kode_tipe_lokasi']) : null;
		$unit = $candidate->kode_perusahaan ? DB::table($hrMaster . 'mst_perusahaan as p')
			->join($hrMaster . 'mst_grup_bisnis as g', 'g.kode', '=', 'p.kode_grup_bisnis')
			->join($hrMaster . 'mst_unit_bisnis as u', 'u.kode', '=', 'g.kode_unit_bisnis')
			->where('p.kode', $candidate->kode_perusahaan)->value('u.nama') : null;
		$work = $lokasi($ptk['lokasi_fisik']['kode'] ?? null);
		$poh = $name('mst_provinsi', $candidate->kode_poh);
		$ptkp = self::header($candidate->kode)['kode_tipe_ptkp'] ?? $form?->kode_tipe_ptkp;

		return [
			'nama' => $candidate->fullName(),
			'posisi' => $ptk['posisi']['nama'] ?? null,
			'kode_tingkat_jabatan' => $candidate->kode_tingkat_jabatan,
			'tingkat_jabatan' => $name('mst_tingkat_jabatan', $candidate->kode_tingkat_jabatan),
			'status_pajak' => $ptkp,
			'tanggal_lahir' => $candidate->detail?->tanggal_lahir?->format('Y-m-d'),
			'unit_bisnis' => $unit,
			'perusahaan_terakhir' => $form?->perusahaan_saat_ini,
			'posisi_terakhir' => $form?->posisi_saat_ini,
			'tipe_lokasi' => $name('mst_tipe_lokasi', $work?->kode_tipe_lokasi),
			'lokasi_kerja' => $work?->nama,
			'point_of_hire' => $poh,
			'tanggal_bergabung' => $candidate->tanggal_bergabung?->format('Y-m-d'),
		];
	}

	/**
	 * The candidate's memberships (UAT 2026-12-02 "Detail membership"): the BPJS TK (Jamsostek) and BPJS Kesehatan types the header
	 * maps to, the company's NPP for each (by payroll location and job level), the PPh template and the KPP. Each is {kode, nama} or null when
	 * payroll has not mapped it.
	 */
	public static function membership(TrnCandidateModel $candidate, ?array $header = null): array
	{
		$header ??= self::header($candidate->kode);
		$payroll = fn(string $table, ?string $kode, string $column = 'nama') => $kode
			? ['kode' => $kode, 'nama' => DB::table(resolve('db_prefix') . resolve('db_payroll') . $table)->where('kode', $kode)->value($column)]
			: null;
		$criteria = self::taxCriteria($candidate->kode);
		$date = $header['tanggal_berlaku'] ?? now(resolve('app_timezone'))->format('Y-m-d');
		$pph = PayrollRates::pphTemplate($criteria['kode_perusahaan'], $criteria['kode_lokasi'], $criteria['kode_tipe_karyawan'], $date);

		return [
			'jamsostek_template' => $payroll('mst_bpjs_tk', $header['kode_bpjs_tk'] ?? null, 'formula'),
			'jamsostek_npp' => PayrollRates::nppTk($candidate->kode_perusahaan, $candidate->kode_lokasi_payroll, $candidate->kode_tingkat_jabatan),
			'bpjs_template' => $payroll('mst_bpjs_kes', $header['kode_bpjs_kes'] ?? null),
			'bpjs_npp' => PayrollRates::nppKes($candidate->kode_perusahaan, $candidate->kode_tingkat_jabatan),
			'pph_template' => $pph ? ['kode' => (string) $pph->id, 'nama' => $pph->nama] : null,
			'kpp' => PayrollRates::kpp($candidate->kode_perusahaan, $candidate->kode_lokasi_payroll, $candidate->kode_tingkat_jabatan),
		];
	}

	/** A save writes the company and payroll location it was given to the candidate (the offer letter, MCU and HRIS read them there). */
	private static function saveCompanyAndLocation(string $kodeCandidate, array $input, ?string $nik): void
	{
		if (!array_key_exists('kode_perusahaan', $input) && !array_key_exists('kode_lokasi_payroll', $input)) return;
		$candidate = TrnCandidateModel::query()->whereKey($kodeCandidate)->first();
		if (!$candidate) return;
		[$company, $location] = self::companyAndLocation($candidate, $input);
		if ($candidate->kode_perusahaan === $company && $candidate->kode_lokasi_payroll === $location) return;

		$candidate->update(['kode_perusahaan' => $company, 'kode_lokasi_payroll' => $location, 'updated_by' => $nik]);
	}

	/**
	 * Save a new version (the next number of the candidate) with its lines, benefits and the calculation. The inputs are kept even when
	 * the calculation is incomplete (dihitung_at stays null). $sourceId is the version it was duplicated from.
	 */
	public static function store(string $kodeCandidate, array $input, ?string $nik, ?int $sourceId = null): TrnCnbProposalModel
	{
		$input = self::withFormulas(self::withHeader($input, $kodeCandidate));
		// the payroll reads come first: the candidate row stays locked only for the writes
		$computed = self::compute($input, $kodeCandidate);

		return DB::transaction(function () use ($kodeCandidate, $input, $nik, $sourceId, $computed): TrnCnbProposalModel {
			/** @var TrnCnbProposalModel $proposal */
			$proposal = TrnCnbProposalModel::create([
				'kode_candidate' => $kodeCandidate,
				'versi' => TrnCnbProposalModel::nextVersion($kodeCandidate),
				'id_sumber' => $sourceId,
				'created_by' => $nik,
				'updated_by' => $nik,
				...self::columns([...$input, 'kode_tingkat_jabatan' => $input['kode_tingkat_jabatan'] ?? TrnCandidateModel::query()->whereKey($kodeCandidate)->value('kode_tingkat_jabatan')], $computed),
			]);
			self::writeRows($proposal, $input, $nik);
			self::saveCompanyAndLocation($kodeCandidate, $input, $nik);

			return $proposal;
		});
	}

	/** Re-save an unlocked version: the input replaces its lines and benefits, and the calculation is made again. The caller checks the lock. */
	public static function update(TrnCnbProposalModel $proposal, array $input, ?string $nik): TrnCnbProposalModel
	{
		$input = self::withFormulas(self::withHeader($input, $proposal->kode_candidate));
		$computed = self::compute($input, $proposal->kode_candidate);

		DB::transaction(function () use ($proposal, $input, $nik, $computed): void {
			$proposal->update([...self::columns($input, $computed), 'updated_by' => $nik]);
			$proposal->items()->delete();
			$proposal->benefits()->delete();
			self::writeRows($proposal, $input, $nik);
			self::saveCompanyAndLocation($proposal->kode_candidate, $input, $nik);
		});

		return $proposal->refresh();
	}

	/** The input a stored version was made from (lines and benefits as rows). */
	public static function inputOf(TrnCnbProposalModel $proposal): array
	{
		return [
			'tanggal_berlaku' => $proposal->tanggal_berlaku?->format('Y-m-d'),
			...$proposal->only(TrnCnbProposalModel::CHOICES),
			'kode_tingkat_jabatan' => $proposal->kode_tingkat_jabatan,
			'current_rumus' => $proposal->current_rumus ? explode(',', $proposal->current_rumus) : [],
			'lines' => $proposal->items()->orderBy('id')->get()->map(fn(TrnCnbProposalItemModel $item): array => [
				'kode_komponen_gaji' => $item->kode_komponen_gaji, 'sisi' => $item->sisi, 'periode' => $item->periode,
				'peran' => $item->peran, 'basis' => $item->basis, 'jumlah' => $item->jumlah,
			])->all(),
			'benefits' => $proposal->benefits()->orderBy('id')->get()->map(fn(TrnCnbProposalBenefitModel $row): array => $row->only([
				'kode_field', 'urutan', 'nama', 'cnb_isian', 'nilai_current', 'nilai_expected', 'nilai_proposal', 'keterangan',
			]))->all(),
		];
	}

	/** The next version, copied from this one (any version, locked or not) and calculated again for its own date. */
	public static function duplicate(TrnCnbProposalModel $from, ?string $nik): TrnCnbProposalModel
	{
		return self::store($from->kode_candidate, self::inputOf($from), $nik, $from->id);
	}

	/** A stored version as the screen reads it: the saved lines, the stored result and sheet. No payroll query, no calculation. */
	public static function present(TrnCnbProposalModel $proposal): array
	{
		$hasil = $proposal->hasil ?? [];
		$names = $hasil['names'] ?? [];
		$items = $proposal->items()->orderBy('id')->get();
		// a line of a deduction component (iod Deduction), as the calculation reads it: the letter leaves it out of the salary lines
		$deductions = array_flip(PayrollRates::deductionComponents($items->pluck('kode_komponen_gaji')->filter()->unique()->values()->all()));
		$side = fn(string $sisi): array => $items->where('sisi', $sisi)->map(fn(TrnCnbProposalItemModel $item): array => [
			'kode_komponen_gaji' => $item->kode_komponen_gaji, 'nama' => $names[$item->kode_komponen_gaji] ?? null, 'jumlah' => $item->jumlah,
			'basis' => $item->basis, 'periode' => $item->periode, 'peran' => $item->peran,
			'potongan' => isset($deductions[$item->kode_komponen_gaji ?? '']),
		])->values()->all();
		$using = $proposal->offeringProposals()->orderBy('id')->get(['id', 'versi', 'status']);

		return [
			'id' => $proposal->id,
			'kode_candidate' => $proposal->kode_candidate,
			'versi' => $proposal->versi,
			'id_sumber' => $proposal->id_sumber,
			'versi_sumber' => $proposal->id_sumber ? TrnCnbProposalModel::query()->whereKey($proposal->id_sumber)->value('versi') : null,
			'locked' => $using->isNotEmpty() || in_array($proposal->status, [TrnCnbProposalModel::STATUS_SUBMITTED, TrnCnbProposalModel::STATUS_APPROVED], true),
			...self::approval($proposal),
			'digunakan_oleh' => $using->map(fn($row): array => ['id_offering_proposal' => $row->id, 'versi' => $row->versi, 'status' => $row->status->value])->all(),
			'tanggal_berlaku' => $proposal->tanggal_berlaku?->format('Y-m-d'),
			...$proposal->only(TrnCnbProposalModel::CHOICES),
			'kode_tingkat_jabatan' => $proposal->kode_tingkat_jabatan,
			// the candidate's, as they are now (one company and payroll location per candidate, not per version)
			'kode_perusahaan' => $proposal->candidate?->kode_perusahaan,
			'kode_lokasi_payroll' => $proposal->candidate?->kode_lokasi_payroll,
			'current' => $side('current'),
			'proposal' => $side('proposal'),
			'benefits' => $hasil['benefits'] ?? [],
			'hasil' => Arr::except($hasil, ['sheet', 'names', 'benefits', 'missing']),
			'sheet' => isset($hasil['sheet']) ? [...$hasil['sheet'], 'deductions_monthly' => self::categorised(ProposalSheetView::withNames($hasil['sheet']['deductions_monthly'] ?? null, $names))] : null,
			'dihitung_at' => $proposal->dihitung_at?->format('Y-m-d H:i:s'),
			// out of date when the inputs on the offering page changed after it was calculated (edit or duplicate it)
			...self::validity($proposal),
			'missing' => $proposal->missing(),
			'blocked_by' => $hasil['missing'] ?? [],
			'blocked_by_messages' => self::messagesFor($hasil['missing'] ?? []),
			'created_at' => $proposal->created_at?->format('Y-m-d H:i:s'),
			'created_by' => $proposal->created_by,
		];
	}

	/**
	 * One line of the history list: who and when, locked or not, which letter versions use it, and the stored totals.
	 *
	 * @param  array<int, int>  $versionById  version number by row id of the candidate's versions, to name the source version
	 */
	public static function summary(TrnCnbProposalModel $proposal, array $versionById = []): array
	{
		$hasil = $proposal->hasil ?? [];
		$using = $proposal->offeringProposals()->orderBy('id')->get(['id', 'versi', 'status']);

		return [
			'id' => $proposal->id,
			'versi' => $proposal->versi,
			'id_sumber' => $proposal->id_sumber,
			'versi_sumber' => $proposal->id_sumber ? ($versionById[$proposal->id_sumber] ?? null) : null,
			'locked' => $using->isNotEmpty() || in_array($proposal->status, [TrnCnbProposalModel::STATUS_SUBMITTED, TrnCnbProposalModel::STATUS_APPROVED], true),
			...self::approval($proposal),
			'digunakan_oleh' => $using->map(fn($row): array => ['id_offering_proposal' => $row->id, 'versi' => $row->versi, 'status' => $row->status->value])->all(),
			'tanggal_berlaku' => $proposal->tanggal_berlaku?->format('Y-m-d'),
			'dihitung_at' => $proposal->dihitung_at?->format('Y-m-d H:i:s'),
			// out of date when the inputs on the offering page changed after it was calculated (edit or duplicate it)
			...self::validity($proposal),
			'total' => ['current' => $hasil['current']['total'] ?? null, 'proposal' => $hasil['proposal']['total'] ?? null],
			'created_at' => $proposal->created_at?->format('Y-m-d H:i:s'),
			'created_by' => $proposal->created_by,
		];
	}

	/**
	 * What the candidate wrote in the C&B form, read only, for payroll to type the first version from. There is no mapping from the form's
	 * lines to payroll components, so no component lines are made here.
	 */
	public static function prefill(TrnCandidateModel $candidate): array
	{
		$form = $candidate->cnb;
		$letter = $candidate->offerings()->orderByDesc('id')->first()?->latestProposal();

		return [
			'tanggal_berlaku' => $letter?->tanggal_bergabung?->format('Y-m-d'),
			'kode_tipe_ptkp' => $form?->kode_tipe_ptkp,
			'form' => $form ? [
				'posisi_saat_ini' => $form->posisi_saat_ini,
				'perusahaan_saat_ini' => $form->perusahaan_saat_ini,
				'thp_saat_ini' => $form->thp_saat_ini === null ? null : (float) $form->thp_saat_ini,
				'thp_diharapkan' => $form->thp_diharapkan === null ? null : (float) $form->thp_diharapkan,
				'items' => $form->items->map(fn($item): array => [
					'kode_komponen' => $item->kode_field, 'kode_field' => $item->kode_field, 'kode_komponen_gaji' => $item->kode_komponen_gaji,
					'nama_komponen' => $item->nama_komponen, 'urutan' => $item->urutan, 'sisi' => $item->sisi, 'basis' => $item->basis,
					'jumlah' => $item->jumlah === null ? null : (float) $item->jumlah, 'ya_tidak' => $item->ya_tidak, 'keterangan' => $item->keterangan, 'nama' => $item->kode_field === 'benefit_lainnya' ? $item->nama_komponen : null,
				])->all(),
			] : null,
		];
	}
}
