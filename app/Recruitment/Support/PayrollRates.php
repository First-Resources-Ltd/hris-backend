<?php

namespace App\Recruitment\Support;

use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Read-only access to the payroll database (payroll_2026) for the C&B proposal sheet: the components, the company's template
 * options, the BPJS formulas and rates, and the TER brackets. Nothing here writes. CnbProposalCalculator gets the array
 * forCalc() returns.
 */
class PayrollRates
{
	private static function table(string $name): string
	{
		return resolve('db_prefix') . resolve('db_payroll') . $name;
	}

	/** Every component payroll has, for the line picker. GET .../calc/options?search= */
	public static function components(?string $search = null): array
	{
		return DB::table(self::table('mst_komponen_gaji'))
			->select('kode', 'nama', 'iod')
			->where('aktif', 1)
			->when($search, fn($q) => $q->where(fn($q) => $q->where('kode', 'like', "%$search%")->orWhere('nama', 'like', "%$search%")))
			->orderBy('kode')
			->get()
			->map(fn($row) => (array) $row)
			->all();
	}

	/**
	 * The components payroll may add to a C&B form (UAT 2026-12-03): every active component, income and deduction (the user, 2026-12-04:
	 * the candidate's current pay as payroll components, e.g. PPh-21 or Jamsostek, instead of an Other line moved on the proposal). One
	 * the C&B proposal does not show (is_cnb_proposal 0, or not on the salary template) becomes an Other line there. kode => [nama,
	 * kategori (null when payroll left kategori_cnb empty)] in code order; $codes limits it to those codes.
	 *
	 * @return array<string, array{nama: string, kategori: ?string}>
	 */
	public static function cnbFormComponents(?array $codes = null): array
	{
		if ($codes === []) return [];

		return DB::table(self::table('mst_komponen_gaji'))
			->where('aktif', 1)
			->when($codes !== null, fn($q) => $q->whereIn('kode', $codes))
			->orderBy('kode')
			->get(['kode', 'nama', 'kategori_cnb'])
			->mapWithKeys(fn($row) => [$row->kode => ['nama' => $row->nama, 'kategori' => $row->kategori_cnb]])
			->all();
	}

	/** kode => name for the codes given (components that no longer exist are left out). */
	public static function componentNames(array $codes): array
	{
		if (!$codes) return [];

		return DB::table(self::table('mst_komponen_gaji'))->whereIn('kode', $codes)->pluck('nama', 'kode')->all();
	}

	/**
	 * kode => kategori_cnb (gross / net / annual, null when payroll left it empty) for the codes given: the section of the C&B proposal
	 * sheet payroll puts the component in.
	 *
	 * @return array<string, ?string>
	 */
	public static function componentCategories(array $codes): array
	{
		if (!$codes) return [];

		return DB::table(self::table('mst_komponen_gaji'))->whereIn('kode', $codes)->pluck('kategori_cnb', 'kode')->all();
	}

	/**
	 * The codes among $codes that are deduction components (mst_komponen_gaji.iod = Deduction).
	 *
	 * @return array<int, string>
	 */
	public static function deductionComponents(array $codes): array
	{
		if (!$codes) return [];

		return DB::table(self::table('mst_komponen_gaji'))->whereIn('kode', $codes)->where('iod', 'Deduction')->pluck('kode')->all();
	}

	/** Whether payroll has this code in one of the masters a C&B proposal points at (its foreign keys): templates and BPJS types. */
	public static function knows(string $master, string $kode): bool
	{
		if (!in_array($master, ['mst_template_gaji', 'mst_bpjs_tk', 'mst_bpjs_kes'], true)) return false;

		return DB::table(self::table($master))->where('kode', $kode)->exists();
	}

	/**
	 * The salary template options of a company (trn_template_gaji_perusahaan). A company with no template listed there (payroll has
	 * not set it up, the table does not exist yet, or the candidate has no company) gets every active template, like
	 * templateOfferedTo(): nothing is listed, so nothing is ruled out.
	 */
	public static function companyTemplates(?string $kodePerusahaan): array
	{
		$mapped = [];
		if ($kodePerusahaan) {
			try {
				$mapped = DB::table(self::table('trn_template_gaji_perusahaan') . ' as o')
					->join(self::table('mst_template_gaji') . ' as t', 't.kode', '=', 'o.kode_template_gaji')
					->where('o.kode_perusahaan', $kodePerusahaan)
					->select('t.kode', 't.nama', 'o.is_default')
					->orderByDesc('o.is_default')->orderBy('t.nama')
					->get()
					->map(fn($row) => ['kode' => $row->kode, 'nama' => $row->nama, 'is_default' => (bool) $row->is_default])
					->all();
			} catch (QueryException) {
				$mapped = [];
			}
		}
		if ($mapped) return $mapped;

		return DB::table(self::table('mst_template_gaji'))->where('aktif', 1)->orderBy('nama')->get(['kode', 'nama'])
			->map(fn($row) => ['kode' => $row->kode, 'nama' => $row->nama, 'is_default' => false])
			->all();
	}

	/**
	 * Whether the company offers the salary template (a template can be offered to several companies). True when the company has
	 * no template listed at all (payroll has not set it up, so there is nothing to compare with), or the table does not exist yet.
	 */
	public static function templateOfferedTo(string $kodeTemplate, string $kodePerusahaan): bool
	{
		try {
			$offered = DB::table(self::table('trn_template_gaji_perusahaan'))->where('kode_perusahaan', $kodePerusahaan);
			if (!(clone $offered)->exists()) return true;

			return $offered->where('kode_template_gaji', $kodeTemplate)->exists();
		} catch (QueryException) {
			return true;
		}
	}

	/** The BPJS TK types that have a formula for the template, with the kind of base each uses. */
	public static function bpjsTkTypes(string $kodeTemplate): array
	{
		return DB::table(self::table('mst_bpjs_tk_formula') . ' as f')
			->join(self::table('mst_bpjs_tk') . ' as b', 'b.kode', '=', 'f.kode_bpjs_tk')
			->where('f.kode_template_gaji', $kodeTemplate)->where('b.aktif', 1)
			->select('b.kode', 'b.formula as jenis')->orderBy('b.kode')
			->get()->map(fn($row) => (array) $row)->all();
	}

	/** The BPJS Kesehatan types that have a formula for the template. */
	public static function bpjsKesTypes(string $kodeTemplate): array
	{
		return DB::table(self::table('mst_bpjs_kes_formula') . ' as f')
			->join(self::table('mst_bpjs_kes') . ' as b', 'b.kode', '=', 'f.kode_bpjs_kes')
			->where('f.kode_template_gaji', $kodeTemplate)->where('b.aktif', 1)
			->select('b.kode', 'b.nama')->orderBy('b.kode')
			->get()->map(fn($row) => (array) $row)->all();
	}

	public static function templateBelongsToCompany(?string $kodePerusahaan, string $kodeTemplate): bool
	{
		return collect(self::companyTemplates($kodePerusahaan))->contains('kode', $kodeTemplate);
	}

	/** "I01+I07+I66" => ['I01', 'I07', 'I66']; null when the formula has a minus (not supported: the sheet only adds). */
	private static function codes(?string $formula): ?array
	{
		if ($formula === null || str_contains($formula, '-')) return null;
		$codes = array_values(array_filter(array_map('trim', explode('+', $formula))));

		return $codes ?: null;
	}

	/**
	 * mst_komponen_gaji.formula_cnb_proposal as its codes: "I01+I31" => ['I01', 'I31'] (case and spaces ignored). Only codes joined by
	 * "+" (the user, 2026-12-03); null when empty or anything else is written (api-hris refuses that on save).
	 */
	public static function cnbFormula(?string $formula): ?array
	{
		$formula = strtoupper(preg_replace('/\s+/', '', (string) $formula));
		if ($formula === '' || !preg_match('/^[A-Z0-9]+(\+[A-Z0-9]+)*$/', $formula)) return null;

		return array_values(array_unique(explode('+', $formula)));
	}

	/**
	 * The "Items by Criteria" components among $codes that have no Salary by Criteria at all on $date: no active mst_kriteria_gaji
	 * header in force. The proposal cannot be saved with one (the user, 2026-12-03): payroll fixes the master first. A component
	 * that has criteria which only do not match the candidate is not listed (its proposal is 0).
	 */
	public static function criteriaMissing(array $codes, string $date): array
	{
		if (!$codes) return [];
		$has = DB::table(self::table('mst_kriteria_gaji'))
			->whereIn('kode_komponen_gaji', $codes)->where('aktif', 1)
			->where('tanggal_awal', '<=', $date)
			->where(fn($q) => $q->whereNull('tanggal_akhir')->orWhere('tanggal_akhir', '>=', $date))
			->distinct()->pluck('kode_komponen_gaji')->all();

		return array_values(array_diff($codes, $has));
	}

	/** The row of a *_detail_date table that is in force on $date (the latest tanggal_efektif not after it). */
	private static function inForce(string $table, string $keyColumn, string $key, string $date): ?object
	{
		return DB::table(self::table($table))
			->where($keyColumn, $key)
			->where('tanggal_efektif', '<=', $date)
			->where(fn($q) => $q->whereNull('tanggal_akhir')->orWhere('tanggal_akhir', '>=', $date))
			->orderByDesc('tanggal_efektif')
			->first();
	}

	/**
	 * The PPh template of a candidate: the active template valid on $date whose criteria row (mst_template_pph_detail_kriteria) has the
	 * company, location and employee type. Null when one of them is unknown or no row matches.
	 */
	public static function pphTemplate(?string $kodePerusahaan, ?string $kodeLokasi, ?string $kodeTipeKaryawan, string $date): ?object
	{
		if (!$kodePerusahaan || !$kodeLokasi || !$kodeTipeKaryawan) return null;

		return DB::table(self::table('mst_template_pph_detail_kriteria') . ' as k')
			->join(self::table('mst_template_pph') . ' as t', 't.id', '=', 'k.id_template_pph')
			->where('k.kode_perusahaan', $kodePerusahaan)->where('k.kode_lokasi', $kodeLokasi)->where('k.kode_tipe_karyawan', $kodeTipeKaryawan)
			->where('t.aktif', 1)->where('t.tanggal_awal', '<=', $date)
			->where(fn($q) => $q->whereNull('t.tanggal_akhir')->orWhere('t.tanggal_akhir', '>=', $date))
			->orderBy('t.id')->first(['t.id', 't.nama']);
	}

	/**
	 * The company's BPJS Ketenagakerjaan NPP for a payroll location and job level (mst_npp_bpjs_tk + _detail, active), as {kode, nama},
	 * or null when payroll has not mapped it.
	 */
	public static function nppTk(?string $company, ?string $location, ?string $jobLevel): ?array
	{
		if (!$company || !$location || !$jobLevel) return null;
		$row = DB::table(self::table('mst_npp_bpjs_tk') . ' as n')
			->join(self::table('mst_npp_bpjs_tk_detail') . ' as d', 'd.kode_npp_bpjs_tk', '=', 'n.kode')
			->where('n.kode_perusahaan', $company)->where('n.aktif', 1)
			->where('d.kode_lokasi', $location)->where('d.kode_tingkat_jabatan', $jobLevel)
			->orderBy('n.kode')->first(['n.kode', 'n.nama']);

		return $row ? ['kode' => $row->kode, 'nama' => $row->nama ?: null] : null;
	}

	/**
	 * The candidate's KPP (tax office): the active mst_kpp_detail row of the company, payroll location and job level, as the employee's
	 * KPP mapping in api-hris (PayrollTransactionController::mapping_kpp), as {kode, nama}, or null when payroll has not mapped it.
	 */
	public static function kpp(?string $company, ?string $location, ?string $jobLevel): ?array
	{
		if (!$company || !$location || !$jobLevel) return null;
		$row = DB::table(self::table('mst_kpp_detail') . ' as d')
			->join(self::table('mst_kpp') . ' as k', 'k.kode', '=', 'd.kode_kpp')
			->where('d.aktif', 1)->where('k.aktif', 1)
			->where('d.kode_perusahaan', $company)->where('d.kode_lokasi', $location)->where('d.kode_tingkat_jabatan', $jobLevel)
			->orderBy('d.id')->first(['k.kode', 'k.nama']);

		return $row ? ['kode' => $row->kode, 'nama' => $row->nama ?: null] : null;
	}

	/** The company's BPJS Kesehatan NPP for a job level (mst_npp_bpjs_kes + _detail, active), as {kode, nama}, or null. */
	public static function nppKes(?string $company, ?string $jobLevel): ?array
	{
		if (!$company || !$jobLevel) return null;
		$row = DB::table(self::table('mst_npp_bpjs_kes') . ' as n')
			->join(self::table('mst_npp_bpjs_kes_detail') . ' as d', 'd.kode_npp_bpjs_kes', '=', 'n.kode')
			->where('n.kode_perusahaan', $company)->where('n.aktif', 1)->where('d.kode_tingkat_jabatan', $jobLevel)
			->orderBy('n.kode')->first(['n.kode', 'n.nama']);

		return $row ? ['kode' => $row->kode, 'nama' => $row->nama ?: null] : null;
	}

	/**
	 * What a PPh template taxes (mst_template_pph_detail_gaji, active rows): 'kena_pajak' = the payroll codes counted as income
	 * (every PPh component except 10, iuran pensiun); 'premi' = whether the company's JKK/JKM (a BPJS Ketenagakerjaan component)
	 * and BPJS Kes (a BPJS Kesehatan by Company component) premiums are income; 'pengurang' = whether the employee's JHT and JP
	 * (their payroll codes under PPh component 10) are deducted.
	 */
	public static function pphComponents(int $idTemplate): array
	{
		$rows = DB::table(self::table('mst_template_pph_detail_gaji') . ' as d')
			->leftJoin(self::table('mst_komponen_gaji') . ' as k', 'k.kode', '=', 'd.kode_komponen_gaji')
			->where('d.id_pph_template', $idTemplate)->where('d.aktif', 1)
			->get(['d.kode_komponen_gaji', 'd.kode_komponen_pph', 'k.type']);
		$income = $rows->where('kode_komponen_pph', '!=', '10');
		$pensiun = $rows->where('kode_komponen_pph', '10')->pluck('kode_komponen_gaji')->all();
		$bpjs = DB::table(self::table('mst_bpjs_komponen_gaji'))->whereIn('formula', ['jht_tk', 'jp_tk'])->pluck('kode_komponen_gaji', 'formula');

		return [
			'kena_pajak' => $income->pluck('kode_komponen_gaji')->unique()->values()->all(),
			'premi' => [
				'jkk_jkm' => $income->where('kode_komponen_pph', '05')->contains('type', 'BPJS Ketenagakerjaan'),
				'kes' => $income->where('kode_komponen_pph', '05')->contains('type', 'BPJS Kesehatan by Company'),
			],
			'pengurang' => [
				'jht' => isset($bpjs['jht_tk']) && in_array($bpjs['jht_tk'], $pensiun, true),
				'jp' => isset($bpjs['jp_tk']) && in_array($bpjs['jp_tk'], $pensiun, true),
			],
		];
	}

	/**
	 * The components of a salary template in its order: [{kode, nama, type, iod, cnb, kategori, formula}] (inactive components left
	 * out). cnb = mst_komponen_gaji.is_cnb_proposal (a row of the C&B proposal), kategori = kategori_cnb (gross / net / annual), set by
	 * payroll on the Komponen Gaji master (api-hris docs/sql/2026-12-02-mst-komponen-gaji-cnb-proposal.sql); formula =
	 * formula_cnb_proposal as codes (cnbFormula(), null when none: api-hris docs/sql/2026-12-03-mst-komponen-gaji-formula-cnb-proposal.sql);
	 * init = init_show_cnb_proposal (shown at Generate even when empty: api-hris docs/sql/2026-12-04-mst-komponen-gaji-init-show-cnb-proposal.sql).
	 */
	public static function templateComponents(string $kodeTemplate): array
	{
		return DB::table(self::table('mst_template_gaji_detail') . ' as d')
			->join(self::table('mst_komponen_gaji') . ' as k', 'k.kode', '=', 'd.kode_komponen_gaji')
			->where('d.kode_template_gaji', $kodeTemplate)->where('k.aktif', 1)
			->orderBy('d.id')
			->get(['k.kode', 'k.nama', 'k.type', 'k.iod', 'k.is_cnb_proposal', 'k.kategori_cnb', 'k.formula_cnb_proposal', 'k.init_show_cnb_proposal'])
			->map(fn($row) => [
				'kode' => $row->kode, 'nama' => $row->nama, 'type' => $row->type, 'iod' => $row->iod,
				'cnb' => (bool) $row->is_cnb_proposal, 'kategori' => $row->kategori_cnb, 'formula' => self::cnbFormula($row->formula_cnb_proposal),
				'init' => (bool) $row->init_show_cnb_proposal,
			])
			->all();
	}

	/**
	 * Salary by Criteria for the given components, matched for a new employee as api-hris does (SalaryCriteria::values(): headers marked
	 * is_new_employee, conditions, location group / type, (NULL) wildcards). [kode => {jumlah, kriteria: [{input, nilai}], prorate}] for
	 * the components that matched; a component without a match is left out.
	 *
	 * @param array<string, ?string> $input  kode_perusahaan, kode_lokasi_payroll, kode_lokasi_fisik, kode_posisi, kode_department,
	 *                                       kode_tipe_karyawan, kode_tingkat_jabatan, kode_provinsi (point of hire)
	 */
	public static function criteriaValues(array $codes, array $input, string $date): array
	{
		return SalaryCriteria::values($codes, $input, $date);
	}

	/**
	 * The "Items by Criteria" components among $codes that have Salary by Criteria in force on $date, but none of it for a new employee
	 * (is_new_employee = 0 on every header, e.g. a PCN-only allowance): 0 for a candidate, said so on the sheet, not a gap to fix.
	 */
	public static function criteriaNotForNewHire(array $codes, string $date): array
	{
		if (!$codes) return [];
		$rows = DB::table(self::table('mst_kriteria_gaji'))
			->whereIn('kode_komponen_gaji', $codes)->where('aktif', 1)
			->where('tanggal_awal', '<=', $date)
			->where(fn($q) => $q->whereNull('tanggal_akhir')->orWhere('tanggal_akhir', '>=', $date))
			->selectRaw('kode_komponen_gaji, max(is_new_employee) as baru')->groupBy('kode_komponen_gaji')->get();

		return $rows->filter(fn($r) => !(int) $r->baru)->pluck('kode_komponen_gaji')->values()->all();
	}

	/**
	 * The BPJS TK type of a placement, from mst_bpjs_tk_detail: the rows of the company's detail perusahaan (company + payroll location,
	 * hr_transaksi.trn_detail_perusahaan) and the employee type, keeping an active type valid on $date that has a rate in force and a
	 * formula for the salary template (the first one, by code). Null when none.
	 */
	public static function bpjsTkFor(?string $company, ?string $location, ?string $employeeType, ?string $template, string $date): ?string
	{
		if (!$company || !$location || !$employeeType) return null;
		$detail = DB::table(resolve('db_prefix') . resolve('db_hr_transaksi') . 'trn_detail_perusahaan')
			->where('kode_perusahaan', $company)->where('kode_lokasi', $location)->value('id');
		if (!$detail) return null;
		$codes = DB::table(self::table('mst_bpjs_tk_detail') . ' as d')
			->join(self::table('mst_bpjs_tk') . ' as b', 'b.kode', '=', 'd.kode_bpjs_tk')
			->where('d.id_detail_perusahaan', $detail)->where('d.kode_tipe_karyawan', $employeeType)
			->where('b.aktif', 1)->where('b.tanggal_awal', '<=', $date)
			->where(fn($q) => $q->whereNull('b.tanggal_akhir')->orWhere('b.tanggal_akhir', '>=', $date))
			->orderBy('b.kode')->distinct()->pluck('b.kode')->all();

		return self::firstUsable($codes, 'mst_bpjs_tk_detail_date', 'kode_bpjs_tk', 'mst_bpjs_tk_formula', 'kode_bpjs_tk', $template, $date);
	}

	/**
	 * The BPJS Kesehatan type of a job level, from mst_bpjs_kes_detail: an active type that has a rate in force on $date and a formula
	 * for the salary template (the first one, by code). Null when none.
	 */
	public static function bpjsKesFor(?string $jobLevel, ?string $template, string $date): ?string
	{
		if (!$jobLevel) return null;
		$codes = DB::table(self::table('mst_bpjs_kes_detail') . ' as d')
			->join(self::table('mst_bpjs_kes') . ' as b', 'b.kode', '=', 'd.kode_bpjs_kes')
			->where('d.kode_tingkat_jabatan', $jobLevel)->where('b.aktif', 1)
			->orderBy('b.kode')->distinct()->pluck('b.kode')->all();

		return self::firstUsable($codes, 'mst_bpjs_kes_detail_date', 'kode_bpjs', 'mst_bpjs_kes_formula', 'kode_bpjs_kes', $template, $date);
	}

	/** The first code with a rate in force on $date and (when a template is given) a formula for it. */
	private static function firstUsable(array $codes, string $rates, string $rateKey, string $formulas, string $formulaKey, ?string $template, string $date): ?string
	{
		foreach ($codes as $code) {
			if (!self::inForce($rates, $rateKey, $code, $date)) continue;
			if ($template && !DB::table(self::table($formulas))->where('kode_template_gaji', $template)->where($formulaKey, $code)->exists()) continue;

			return $code;
		}

		return null;
	}

	/**
	 * The payroll locations of a company: its rows in hr_transaksi.trn_detail_perusahaan, with the location name. [{kode, nama}].
	 */
	public static function payrollLocations(?string $kodePerusahaan): array
	{
		if (!$kodePerusahaan) return [];
		$prefix = resolve('db_prefix');

		return DB::table($prefix . resolve('db_hr_transaksi') . 'trn_detail_perusahaan as d')
			->leftJoin($prefix . resolve('db_hr_master') . 'mst_lokasi as l', 'l.kode', '=', 'd.kode_lokasi')
			->where('d.kode_perusahaan', $kodePerusahaan)
			->orderBy('d.kode_lokasi')
			->get(['d.kode_lokasi as kode', 'l.nama'])
			->map(fn($row) => ['kode' => $row->kode, 'nama' => $row->nama])
			->all();
	}

	/** The rows of a payroll master with a period (tanggal_awal, tanggal_akhir null = no end) that cover $date. */
	private static function validOn(string $table, string $date): \Illuminate\Database\Query\Builder
	{
		return DB::table(self::table($table))
			->where('tanggal_awal', '<=', $date)
			->where(fn($q) => $q->whereNull('tanggal_akhir')->orWhere('tanggal_akhir', '>=', $date));
	}

	/**
	 * The yearly PTKP of a tax status on $date, from mst_ptkp: "Wajib Pajak Sendiri", plus "Wajib Pajak Menikah" for K, plus "Jumlah
	 * Pajak per Tanggungan" per dependant (TK/2 = sendiri + 2 tanggungan; K/1 = sendiri + menikah + 1; K/I/1 also adds a second
	 * sendiri for the spouse's income). Null when the status cannot be read or a part is missing.
	 */
	public static function ptkp(string $kodePtkp, string $date): ?float
	{
		if (!preg_match('#^(TK|K(/I)?)/([0-9])$#i', strtoupper(trim($kodePtkp)), $m)) return null;
		$parts = self::validOn('mst_ptkp', $date)->where('aktif', 1)->pluck('ptkp', 'jenis_ptkp');
		$sendiri = $parts['Wajib Pajak Sendiri'] ?? null;
		$menikah = $parts['Wajib Pajak Menikah'] ?? null;
		$tanggungan = $parts['Jumlah Pajak per Tanggungan'] ?? null;
		if ($sendiri === null || $menikah === null || $tanggungan === null) return null;

		$kawin = $m[1] !== 'TK';
		$gabung = !empty($m[2]);

		return (float) $sendiri + ($kawin ? (float) $menikah : 0) + ($gabung ? (float) $sendiri : 0) + (int) $m[3] * (float) $tanggungan;
	}

	/**
	 * The payroll component codes of the sheet's deduction rows for a template: JHT and JP from mst_bpjs_komponen_gaji (the employee
	 * share), Kes and PPh-21 as the template's component of that type. A row payroll has no component for is null.
	 *
	 * @return array{jht: ?string, jp: ?string, kes: ?string, tax: ?string}
	 */
	public static function deductionCodes(string $kodeTemplate): array
	{
		$bpjs = DB::table(self::table('mst_bpjs_komponen_gaji'))->whereIn('formula', ['jht_tk', 'jp_tk'])->pluck('kode_komponen_gaji', 'formula');
		$ofType = fn(string $type): ?string => DB::table(self::table('mst_template_gaji_detail') . ' as d')
			->join(self::table('mst_komponen_gaji') . ' as k', 'k.kode', '=', 'd.kode_komponen_gaji')
			->where('d.kode_template_gaji', $kodeTemplate)->where('k.type', $type)->where('k.aktif', 1)
			->orderBy('k.kode')->value('k.kode');

		return ['jht' => $bpjs['jht_tk'] ?? null, 'jp' => $bpjs['jp_tk'] ?? null, 'kes' => $ofType('BPJS Kesehatan by Employee'), 'tax' => $ofType('PPh-21')];
	}

	/**
	 * Everything CnbProposalCalculator needs for the choices made, valid on $date (the join date).
	 *
	 * @return array{rates: ?array, info: array, missing: array}  missing lists what stopped it (rates null then)
	 */
	public static function forCalc(string $kodeTemplate, string $kodeBpjsTk, string $kodeBpjsKes, string $kodePtkp, string $date, array $kriteria = []): array
	{
		$missing = [];

		// the PPh template of the candidate's company, payroll location and employee type decides what is taxed. Until payroll has
		// picked the payroll location (the HRIS sheet that asks for it comes later) every component is taxed, as before the template
		// was read, and info.pph_template is null; once it is picked, no mapping blocks the calculation (the version stays a draft)
		$pphTemplate = null;
		$pphComponents = null;
		if (filled($kriteria['kode_lokasi'] ?? null)) {
			$pphTemplate = self::pphTemplate($kriteria['kode_perusahaan'] ?? null, $kriteria['kode_lokasi'], $kriteria['kode_tipe_karyawan'] ?? null, $date);
			if (!$pphTemplate) $missing[] = 'pph_template';
			$pphComponents = $pphTemplate ? self::pphComponents((int) $pphTemplate->id) : null;
		}

		$tk = DB::table(self::table('mst_bpjs_tk'))->where('kode', $kodeBpjsTk)->first();
		$tkFormula = DB::table(self::table('mst_bpjs_tk_formula'))->where('kode_template_gaji', $kodeTemplate)->where('kode_bpjs_tk', $kodeBpjsTk)->value('formula');
		$tkRate = self::inForce('mst_bpjs_tk_detail_date', 'kode_bpjs_tk', $kodeBpjsTk, $date);
		$tkCodes = self::codes($tkFormula);
		if (!$tk || $tkCodes === null) $missing[] = 'bpjs_tk_formula';
		elseif ($tk->formula !== 'Salary Template') $missing[] = 'unsupported_bpjs_formula'; // Job Level / Highest UMP: a later spec
		if (!$tkRate) $missing[] = 'bpjs_tk_rate';

		$kesFormula = DB::table(self::table('mst_bpjs_kes_formula'))->where('kode_template_gaji', $kodeTemplate)->where('kode_bpjs_kes', $kodeBpjsKes)->value('formula');
		$kesRate = self::inForce('mst_bpjs_kes_detail_date', 'kode_bpjs', $kodeBpjsKes, $date);
		$kesCodes = self::codes($kesFormula);
		if ($kesCodes === null) $missing[] = 'bpjs_kes_formula';
		if (!$kesRate) $missing[] = 'bpjs_kes_rate';

		$ptkp = self::ptkp($kodePtkp, $date);
		if ($ptkp === null) $missing[] = 'ptkp';
		$lapisan = self::validOn('mst_pph_pajak', $date)->orderBy('pendapatan_mulai')->get();
		if ($lapisan->isEmpty()) $missing[] = 'pph_tarif';
		$biayaJabatan = self::validOn('mst_biaya_jabatan', $date)->where('aktif', 1)->orderByDesc('tanggal_awal')->first();
		if (!$biayaJabatan) $missing[] = 'biaya_jabatan';

		if ($missing) return ['rates' => null, 'info' => [], 'missing' => array_values(array_unique($missing))];

		$kodePotongan = self::deductionCodes($kodeTemplate);
		$info = [
			'tanggal' => $date,
			'kode_template_gaji' => $kodeTemplate,
			'kode_bpjs_tk' => $kodeBpjsTk,
			'kode_bpjs_kes' => $kodeBpjsKes,
			'rumus_bpjs_tk' => implode('+', $tkCodes),
			'rumus_bpjs_kes' => implode('+', $kesCodes),
			'kode_potongan' => $kodePotongan,
			'kode_tipe_ptkp' => $kodePtkp,
			'ptkp' => $ptkp,
			'pph_template' => $pphTemplate ? ['id' => (int) $pphTemplate->id, 'nama' => $pphTemplate->nama, ...$kriteria] : null,
			'kena_pajak' => $pphComponents['kena_pajak'] ?? null,
			'bpjs_tk_efektif' => $tkRate->tanggal_efektif,
			'bpjs_kes_efektif' => $kesRate->tanggal_efektif,
			'maks_gaji_jp' => (float) $tkRate->maks_gaji_jp,
			'premi_maks' => (float) $kesRate->premi_maks,
		];

		return [
			'rates' => [
				// the payroll codes of JHT, JP, Kes and the tax: a candidate's line of one of them is that row of the CURRENT column
				'kode_potongan' => $kodePotongan,
				'tk_komponen' => $tkCodes,
				'kes_komponen' => $kesCodes,
				'tk' => [
					'jht_tk' => (float) $tkRate->jht_tk, 'jp_tk' => (float) $tkRate->jp_tk, 'jkk' => (float) $tkRate->jkk, 'jkm' => (float) $tkRate->jk,
					'min_gaji' => (float) $tkRate->min_gaji, 'maks_gaji_jp' => (float) $tkRate->maks_gaji_jp,
				],
				'kes' => ['karyawan' => (float) $kesRate->karyawan, 'perusahaan' => (float) $kesRate->perusahaan, 'premi_maks' => (float) $kesRate->premi_maks, 'min_gaji' => (float) $kesRate->min_gaji],
				'pph' => [
					...($pphComponents ?? []),
					'ptkp' => $ptkp,
					'biaya_jabatan' => ['persen' => (float) $biayaJabatan->persentase, 'maks_bulanan' => (float) $biayaJabatan->maximum_biaya],
					'lapisan' => $lapisan->map(fn($row) => ['akhir' => $row->pendapatan_akhir === null ? null : (float) $row->pendapatan_akhir, 'persen' => (float) $row->persentase])->all(),
				],
			],
			'info' => $info,
			'missing' => [],
		];
	}
}
