<?php

namespace App\Recruitment\Support;

use App\Recruitment\Models\TrnCandidateModel;
use App\Recruitment\Models\TrnCnbProposalKoreksiModel;
use Carbon\Carbon;

/**
 * Generate of the C&B proposal sheet (spec 2026-11-18-cnb-proposal-sheet-redesign-design.md): lays out the components of the chosen
 * salary template that payroll marked for the C&B proposal (mst_komponen_gaji.is_cnb_proposal = 1, section by kategori_cnb; 2026-12-02,
 * before: take home pay and the THR section of the C&B form) plus the candidate's other lines, with Current / Expected read from the candidate's C&B form through the payroll
 * codes of its template, the Proposal payroll already typed kept, and the "Items by Criteria" components filled from Salary by
 * Criteria and locked. Nothing is saved: the screen saves a version as before.
 *
 * build() is pure (unit tested); generate() collects what it needs from payroll, the C&B form and the PTK.
 */
class CnbProposalGenerator
{
	/** The component type that is filled from Salary by Criteria and locked (other types are typed even when they have criteria). */
	public const CRITERIA_TYPE = 'Items by Criteria';

	/** Component types the system works out (BPJS company premiums, the PPh-21 allowance): shown read only, not typed. */
	public const SYSTEM_TYPES = ['BPJS Ketenagakerjaan', 'BPJS Kesehatan by Company', 'BPJS Kesehatan Addition by Company', 'Tunjangan PPh-21'];

	/** Component types paid by events or schedules, not offered: left off unless the candidate filled them (then read only). */
	public const EVENT_TYPES = ['Items by Schedule', 'Medical Claim', 'Overtime Allowance'];

	/**
	 * Deduction types worked out by payroll's formulas (BPJS, PPh-21, Formula, attendance): shown read only in the nett section
	 * (mode potongan_rumus). Any other deduction type (loans, Editable, Items by Schedule) is typed by payroll (mode potongan) and
	 * taken off the nett income. The user's call, 2026-11-24.
	 */
	public const FORMULA_DEDUCTION_TYPES = [
		'BPJS Ketenagakerjaan', 'PPh-21', 'Formula', 'BPJS Kesehatan by Employee', 'BPJS Kesehatan by Company',
		'BPJS Kesehatan Addition by Employee', 'BPJS Kesehatan Addition by Company', 'Attendance Penalty',
	];

	/** The C&B form line keys that name the THR and BPC components. */
	private const ROLE_LINES = ['thr' => 'thr', 'bantuan_perjalanan_cuti' => 'bpc'];

	/** Labels of the Salary by Criteria inputs, for the note under a locked row. */
	private const CRITERIA_LABELS = [
		'kode_perusahaan' => 'Perusahaan', 'kode_lokasi_payroll' => 'Lokasi payroll', 'kode_lokasi_fisik' => 'Lokasi fisik',
		'kode_posisi' => 'Posisi', 'kode_department' => 'Department', 'kode_tipe_karyawan' => 'Tipe karyawan',
		'kode_tingkat_jabatan' => 'Tingkat jabatan', 'kode_lokasi_grup' => 'Grup lokasi', 'kode_tipe_lokasi' => 'Tipe lokasi',
		'kode_unit_bisnis' => 'Unit bisnis', 'kode_provinsi' => 'Provinsi POH',
	];

	/**
	 * Reads payroll, the C&B form and the PTK, then build(). $input: tanggal_berlaku, kode_template_gaji, kode_perusahaan?,
	 * kode_lokasi_payroll?, kode_tingkat_jabatan?, proposal? [{kode_komponen_gaji, jumlah}].
	 */
	public static function generate(TrnCandidateModel $candidate, array $input): array
	{
		$date = Carbon::parse($input['tanggal_berlaku'] ?? now(resolve('app_timezone')))->format('Y-m-d');
		[$company, $location] = CnbProposalSheet::companyAndLocation($candidate, $input);
		$ptk = CnbProposalSheet::ptkInfo($candidate);
		$criteriaInput = [
			'kode_perusahaan' => $company,
			'kode_lokasi_payroll' => $location,
			'kode_lokasi_fisik' => $ptk['lokasi_fisik']['kode'] ?? null,
			'kode_posisi' => $ptk['posisi']['kode'] ?? null,
			'kode_department' => $ptk['department']['kode'] ?? null,
			'kode_tipe_karyawan' => $ptk['tipe_karyawan']['kode'] ?? null,
			'kode_tingkat_jabatan' => $input['kode_tingkat_jabatan'] ?? null,
			// the point of hire (a province), for conditions such as kode_provinsi!=kode_lokasi_fisik
			'kode_provinsi' => $candidate->kode_poh,
		];

		$template = PayrollRates::templateComponents($input['kode_template_gaji']);
		$criteriaCodes = array_column(array_filter($template, fn(array $c): bool => $c['type'] === self::CRITERIA_TYPE), 'kode');
		$criteria = PayrollRates::criteriaValues($criteriaCodes, $criteriaInput, $date);
		$criteriaMissing = PayrollRates::criteriaMissing($criteriaCodes, $date);
		$criteriaNotNew = PayrollRates::criteriaNotForNewHire($criteriaCodes, $date);

		$items = $candidate->cnb?->items()->orderBy('kode_field')->orderBy('sisi')->orderBy('urutan')->get()
			->map(fn($item): array => [
				'kode_field' => $item->kode_field, 'kode_komponen_gaji' => $item->kode_komponen_gaji, 'nama_komponen' => $item->nama_komponen,
				'sisi' => $item->sisi, 'urutan' => (int) $item->urutan, 'basis' => $item->basis,
				'jumlah' => $item->jumlah === null ? null : (float) $item->jumlah, 'ya_tidak' => $item->ya_tidak, 'hari' => $item->hari,
				'tenor_tahun' => $item->tenor_tahun, 'keterangan' => $item->keterangan,
			])->all() ?? [];
		$typed = [];
		foreach ($input['proposal'] ?? [] as $row) $typed[$row['kode_komponen_gaji']] = (float) $row['jumlah'];

		return [
			'header' => [
				'tanggal_berlaku' => $date, 'kode_template_gaji' => $input['kode_template_gaji'], 'kode_perusahaan' => $company,
				'kode_lokasi_payroll' => $location, 'kode_tingkat_jabatan' => $input['kode_tingkat_jabatan'] ?? null, 'ptk' => $ptk,
			],
			...self::build($template, CnbFormDefinition::forForm($candidate, array_column($items, 'kode_field')), $items, $criteria, $typed,
				TrnCnbProposalKoreksiModel::query()->where('kode_candidate', $candidate->kode)->orderBy('id')->get()->map->present()->all(),
				// medical plafon and leave days from their settings (a {gaji_pokok} formula takes the typed basic salary)
				CnbBenefitDefaults::for($candidate, $header = CnbProposalSheet::header($candidate->kode), $gajiPokok = $typed[CnbFormDefinition::BASIC_SALARY_CODE] ?? null),
				// the other medical types of the template (Frame, Lens, Persalinan, ...) as locked rows of their own
				CnbBenefitDefaults::medicalExtras($candidate, $header, $gajiPokok), $criteriaMissing, $criteriaNotNew),
		];
	}

	/**
	 * The sheet rows. $template [{kode, nama, type}] in order; $lines CnbFormDefinition::lines(); $items the candidate's C&B form items;
	 * $criteria PayrollRates::criteriaValues() of the criteria components; $typed [kode => Proposal payroll already typed]; $koreksi
	 * payroll's corrections (TrnCnbProposalKoreksiModel::present()), applied in this order: ubah (on the form's amounts), pindah (an
	 * other line into a component), abaikan (the line left off). A corrected row or line carries `koreksi`: what was changed and the
	 * candidate's original; `diabaikan` lists the lines left off. $criteriaMissing: the criteria components with no Salary by Criteria at
	 * all (PayrollRates::criteriaMissing(), flagged `kriteria.missing`: the proposal cannot be saved); $criteriaNotNew: those whose
	 * criteria are only for PCN, not a new employee (flagged `kriteria.not_new_hire`, 0). An income component with a
	 * formula_cnb_proposal (mode formula, e.g. THR = I01+I31) is locked: its Proposal is the sum of the Proposal of those codes.
	 *
	 * @return array{rows: array, others: array, benefits: array, dropped: array, diabaikan: array}
	 */
	public static function build(array $template, array $lines, array $items, array $criteria, array $typed, array $koreksi = [], array $defaults = [], array $extraBenefits = [], array $criteriaMissing = [], array $criteriaNotNew = []): array
	{
		// ubah: the corrected amount replaces the candidate's on that side ("#I71" = a component the candidate did not fill)
		$notes = [];
		foreach (array_filter($koreksi, fn(array $k): bool => $k['aksi'] === 'ubah') as $k) {
			$k['jumlah'] = $k['jumlah'] === null ? null : (float) $k['jumlah'];
			$at = fn(array $i): bool => $i['kode_field'] === $k['kode_field'] && $i['urutan'] === $k['urutan'] && $i['sisi'] === $k['sisi'];
			$found = array_keys(array_filter($items, $at));
			$original = $found ? ['jumlah' => $items[$found[0]]['jumlah'], 'basis' => $items[$found[0]]['basis']] : null;
			if ($found) {
				$items[$found[0]]['jumlah'] = $k['jumlah'];
				$items[$found[0]]['basis'] = $k['basis'] ?? $items[$found[0]]['basis'];
			} else {
				$code = str_starts_with($k['kode_field'], '#') ? substr($k['kode_field'], 1) : ($lines[$k['kode_field']]['kode_komponen_gaji'] ?? null);
				$items[] = ['kode_field' => $k['kode_field'], 'kode_komponen_gaji' => $code, 'nama_komponen' => null, 'sisi' => $k['sisi'], 'urutan' => $k['urutan'],
					'basis' => $k['basis'] ?? 'gross', 'jumlah' => $k['jumlah'], 'ya_tidak' => null, 'hari' => null, 'tenor_tahun' => null, 'keterangan' => null];
			}
			$notes[$k['kode_field'] . '#' . $k['urutan']][] = ['id' => $k['id'] ?? null, 'aksi' => 'ubah', 'sisi' => $k['sisi'], 'asli' => $original, 'alasan' => $k['alasan'] ?? null];
		}
		$structural = [];
		// rumus (the user, 2026-12-04): the CURRENT column's tax / Jamsostek / BPJS Kesehatan worked out instead of the candidate's
		$rumus = [];
		foreach ($koreksi as $k) {
			if ($k['aksi'] === 'rumus') {
				if (in_array($k['kode_field'], CnbProposalCalculator::CURRENT_RUMUS, true)) $rumus[$k['kode_field']] = $k['id'] ?? null;
			} elseif ($k['aksi'] !== 'ubah') {
				$structural[$k['kode_field'] . '#' . $k['urutan']] = $k;
			}
		}

		// the C&B form section that holds the THR line: the period of the candidate's other lines (not of the components)
		$annualSection = $lines['thr']['seksi'] ?? null;
		$byCode = [];
		foreach ($lines as $key => $line) {
			if ($line['kode_komponen_gaji']) $byCode[$line['kode_komponen_gaji']][] = $key;
		}
		// the components on the C&B proposal (is_cnb_proposal); the candidate's lines of any other code go to the other lines
		$proposal = array_values(array_filter($template, fn(array $c): bool => $c['cnb'] ?? true));
		$proposalCodes = array_column($proposal, 'kode');
		$templateCodes = array_column($template, 'kode');

		$rows = [];
		foreach ($proposal as $component) {
			$kode = $component['kode'];
			$fields = $byCode[$kode] ?? [];
			// the section is the component's kategori_cnb: a deduction is always Nett (the tax counts deductions by iod), and the THR /
			// BPC component is always annual whatever its kategori (else it would count x 12 and again as THR in the tax)
			$deduction = ($component['iod'] ?? 'Income') === 'Deduction';
			$peran = null;
			foreach ($fields as $f) $peran ??= self::ROLE_LINES[$f] ?? null;
			$annual = !$deduction && (($component['kategori'] ?? null) === 'annual' || $peran !== null);
			$mode = match (true) {
				$deduction && in_array($component['type'], self::FORMULA_DEDUCTION_TYPES, true) => 'potongan_rumus',
				$deduction => 'potongan',
				!empty($component['formula']) => 'formula',
				$component['type'] === self::CRITERIA_TYPE => 'kriteria',
				in_array($component['type'], self::SYSTEM_TYPES, true) => 'sistem',
				in_array($component['type'], self::EVENT_TYPES, true) => 'kejadian',
				default => 'input',
			};
			$current = self::amountOf($items, fn(array $i): bool => $i['kode_komponen_gaji'] === $kode && !self::movedOrLeft($i, $structural), 'current');
			$expected = self::amountOf($items, fn(array $i): bool => $i['kode_komponen_gaji'] === $kode && !self::movedOrLeft($i, $structural), 'expected');
			if ($mode === 'kejadian' && $current === null && $expected === null) continue;
			$locked = !in_array($mode, ['input', 'potongan'], true);
			$match = $criteria[$kode] ?? null;

			$rows[] = [
				'kode' => $kode,
				'nama' => $component['nama'],
				'type' => $component['type'],
				'periode' => $deduction ? 'bulanan' : ($annual ? 'tahunan' : 'bulanan'),
				// the sheet section: gross / nett (a monthly income paid nett, kategori_cnb net) / tahunan / potongan
				'bagian' => $deduction ? 'potongan' : ($annual ? 'tahunan' : (($component['kategori'] ?? null) === 'net' ? 'nett' : 'gross')),
				'peran' => $deduction ? null : $peran,
				// input: payroll types it; kriteria: Salary by Criteria; sistem: worked out by the system; kejadian: what the candidate had;
				// potongan: a deduction payroll types (taken off the nett income); potongan_rumus: a deduction the formulas work out
				'iod' => $deduction ? 'Deduction' : 'Income',
				'mode' => $mode,
				'locked' => $locked,
				'kriteria' => $mode === 'kriteria' ? [
					'matched' => $match !== null, 'label' => $match ? self::criteriaLabel($match['kriteria']) : null,
					'missing' => in_array($kode, $criteriaMissing, true),
					'not_new_hire' => in_array($kode, $criteriaNotNew, true),
				] : null,
				'formula' => $mode === 'formula' ? $component['formula'] : null,
				// init_show_cnb_proposal (the user, 2026-12-04): shown on the sheet even when empty; any other row of A, B and C shows
				// once it holds a number (C&B form, criteria, proposal, correction) or payroll adds it
				'tampil_awal' => (bool) ($component['init'] ?? false),
				'kode_field' => $fields,
				'current' => $current,
				'expected' => $expected,
				// a criteria component takes its value from Salary by Criteria (0 when nothing matches); typed ones keep what was typed
				'proposal' => match ($mode) {
					'kriteria' => (float) ($match['jumlah'] ?? 0),
					'input', 'potongan' => (float) ($typed[$kode] ?? 0),
					default => 0.0,
				},
				'koreksi' => [...array_merge(...array_map(fn(string $f) => $notes[$f . '#1'] ?? [], $fields)), ...($notes['#' . $kode . '#1'] ?? [])],
			];
		}
		// ordered by payroll code (natural order: I2 before I10), as payroll reads its components
		usort($rows, fn(array $a, array $b): int => strnatcasecmp($a['kode'], $b['kode']));
		$rows = self::withFormulas($rows);
		$rowIndex = array_flip(array_column($rows, 'kode'));
		$diabaikan = [];

		// the candidate's amount lines that are not a C&B proposal component: the other lines, and lines mapped to a code the template
		// lacks or payroll left off the proposal
		$others = [];
		$benefits = [];
		foreach ($lines as $key => $line) {
			$isAmount = $line['cnb_isian'] === 'amount';
			$code = $line['kode_komponen_gaji'];
			$cash = $isAmount && ($code ? !in_array($code, $proposalCodes, true) : $line['berulang']);
			if ($code && !$cash) continue;
			$own = array_values(array_filter($items, fn(array $i): bool => $i['kode_field'] === $key));
			$urutan = array_values(array_unique(array_column($own, 'urutan'))) ?: ($line['berulang'] ? [] : [1]);
			foreach ($urutan as $n) {
				$at = fn(array $i): bool => $i['kode_field'] === $key && $i['urutan'] === $n;
				$name = array_values(array_filter(array_column(array_filter($own, $at), 'nama_komponen')))[0] ?? $line['label'];
				if ($cash) {
					$other = [
						'kode_field' => $key, 'urutan' => $n, 'nama' => $name, 'kode_komponen_gaji' => $code,
						// why a component line is an other line: off the C&B proposal (is_cnb_proposal 0) or not on the salary template
						'alasan' => $code === null ? null : (in_array($code, $templateCodes, true) ? 'bukan_cnb_proposal' : 'bukan_template'),
						'periode' => $line['seksi'] === $annualSection ? 'tahunan' : 'bulanan',
						// B lines (take home pay, nett) go to Cash Monthly Nett
						'bagian' => $line['seksi'] === $annualSection ? 'tahunan' : (($line['bulanan_nett'] ?? false) ? 'nett' : 'gross'),
						'current' => self::amountOf($own, $at, 'current'), 'expected' => self::amountOf($own, $at, 'expected'),
						'koreksi' => $notes[$key . '#' . $n] ?? [],
					];
					$k = $structural[$key . '#' . $n] ?? null;
					if ($k && $k['aksi'] === 'abaikan') {
						$diabaikan[] = [...$other, 'id_koreksi' => $k['id'] ?? null];
					} elseif ($k && $k['aksi'] === 'pindah' && isset($rowIndex[$k['kode_komponen_gaji']])) {
						// into the component: added to what it has (jumlahkan) or in its place (ganti); the other line leaves the list
						$row = &$rows[$rowIndex[$k['kode_komponen_gaji']]];
						$before = ['current' => $row['current'], 'expected' => $row['expected']];
						foreach (['current', 'expected'] as $sisi) {
							if ($other[$sisi] === null) continue;
							$row[$sisi] = $k['mode'] === 'ganti' || $row[$sisi] === null
								? $other[$sisi]
								: ['jumlah' => $row[$sisi]['jumlah'] + $other[$sisi]['jumlah'], 'basis' => $row[$sisi]['basis']];
						}
						$row['koreksi'][] = ['id' => $k['id'] ?? null, 'aksi' => 'pindah', 'mode' => $k['mode'], 'dari' => ['kode_field' => $key, 'urutan' => $n, 'nama' => $name, 'current' => $other['current'], 'expected' => $other['expected']], 'sebelum' => $before];
						unset($row);
					} else {
						// nol: kept on the sheet with proposal 0 (UAT 2026-12-02); its id lets payroll take it back
						$others[] = [...$other, 'nol' => ($k['aksi'] ?? null) === 'nol', 'id_koreksi' => ($k['aksi'] ?? null) === 'nol' ? ($k['id'] ?? null) : null];
					}
				} else {
					// a benefit line payroll left off is listed with the ignored lines (it can be brought back)
					$k = $structural[$key . '#' . $n] ?? null;
					if ($k && $k['aksi'] === 'abaikan' && !isset($defaults[$key])) {
						$diabaikan[] = ['kode_field' => $key, 'urutan' => $n, 'nama' => $name, 'kode_komponen_gaji' => null, 'periode' => null,
							'current' => null, 'expected' => null, 'koreksi' => [], 'id_koreksi' => $k['id'] ?? null];
						continue;
					}
					$default = $defaults[$key] ?? null;
					$benefits[] = [
						'kode_field' => $key, 'urutan' => $n, 'nama' => $name, 'cnb_isian' => $line['cnb_isian'],
						'current' => self::answerOf($own, $at, 'current'), 'expected' => self::answerOf($own, $at, 'expected'),
						// a line filled from its settings (medical plafon, leave days) is locked: payroll does not type it
						'locked' => $default !== null,
						'nilai_proposal' => $default['nilai'] ?? null,
						'sumber' => $default['sumber'] ?? null,
					];
				}
			}
		}

		foreach ($extraBenefits as $extra) {
			$benefits[] = [...$extra, 'urutan' => 1, 'current' => null, 'expected' => null, 'locked' => true];
		}

		$dropped = [];
		foreach ($typed as $kode => $jumlah) {
			if (!in_array($kode, $proposalCodes, true)) $dropped[] = ['kode' => $kode, 'jumlah' => (float) $jumlah];
		}

		// current_rumus: [toggle => koreksi id] of the CURRENT deductions worked out by the formulas (CnbProposalCalculator::CURRENT_RUMUS)
		return ['rows' => $rows, 'others' => $others, 'benefits' => $benefits, 'dropped' => $dropped, 'diabaikan' => $diabaikan, 'current_rumus' => $rumus];
	}

	/** Whether a form item belongs to a line payroll moved or left off (its amount is then counted where it went, or not at all). */
	/**
	 * The Proposal of the formula rows: the sum of the Proposal of their codes on the sheet (a code not on it counts 0, another formula
	 * row counts 0: formulas are not nested).
	 */
	public static function withFormulas(array $rows): array
	{
		$proposal = [];
		foreach ($rows as $row) if ($row['mode'] !== 'formula') $proposal[$row['kode']] = (float) $row['proposal'];
		foreach ($rows as $i => $row) {
			if ($row['mode'] === 'formula') $rows[$i]['proposal'] = (float) array_sum(array_map(fn(string $c) => $proposal[$c] ?? 0.0, $row['formula'] ?? []));
		}

		return $rows;
	}

	private static function movedOrLeft(array $item, array $structural): bool
	{
		return isset($structural[$item['kode_field'] . '#' . $item['urutan']]);
	}

	/** The amount of one side of the matching items ({jumlah, basis}, the basis of the first), or null when none was filled. */
	private static function amountOf(array $items, callable $keep, string $sisi): ?array
	{
		$own = array_values(array_filter($items, fn(array $i): bool => $keep($i) && $i['sisi'] === $sisi && $i['jumlah'] !== null));
		if (!$own) return null;

		return ['jumlah' => array_sum(array_column($own, 'jumlah')), 'basis' => $own[0]['basis'] ?? null];
	}

	/** One side's answer of a benefit line as filled: {jumlah, ya_tidak, hari, tenor_tahun, keterangan, basis}, or null when empty. */
	private static function answerOf(array $items, callable $keep, string $sisi): ?array
	{
		$own = array_values(array_filter($items, fn(array $i): bool => $keep($i) && $i['sisi'] === $sisi));
		if (!$own) return null;
		$i = $own[0];

		return ['jumlah' => $i['jumlah'], 'ya_tidak' => $i['ya_tidak'], 'hari' => $i['hari'], 'tenor_tahun' => $i['tenor_tahun'], 'keterangan' => $i['keterangan'], 'basis' => $i['basis']];
	}

	/** "Perusahaan J21" / "Lokasi fisik OF01-01, Posisi JD006520": the criteria a value was matched on. */
	private static function criteriaLabel(array $kriteria): string
	{
		$parts = [];
		foreach ($kriteria as $k) $parts[] = (self::CRITERIA_LABELS[$k['input']] ?? $k['input']) . ' ' . $k['nilai'];

		return implode(', ', array_values(array_unique($parts)));
	}
}
