<?php

namespace App\Recruitment\Support;

use Illuminate\Support\Str;

/**
 * The C&B proposal sheet laid out like the Excel (cash_monthly gross / nett, deductions, totals, annual cash, yearly totals), built from the
 * sheet's lines and the stored snapshot (`hasil`). Pure: no database. Every row has current, proposal, variance and pct; a component row
 * carries its payroll id `kode`. A row built from components carries `formula`, the plain code expression the front end can parse (e.g.
 * `I01+I07+I66+I68+I69+I19`, codes joined by `+`); a derived row also carries an `explanation` (the rule, and the rule with each column's numbers).
 * Without a snapshot only the typed lines are shown and the derived blocks are null.
 */
class ProposalSheetView
{
	/**
	 * @param array $current   CURRENT lines: [['kode', 'jumlah', 'basis', 'periode', 'peran']]
	 * @param array $proposal  PROPOSAL lines, the same shape
	 * @param ?array $hasil    the snapshot of CnbProposalCalculator::calculate() (+ 'sumber'), or null/empty when not calculated
	 * @param array $names     payroll code => component name
	 * @param array $meta      benefits (rows of kode_field, urutan, nama, cnb_isian, nilai_current / nilai_expected / nilai_proposal, keterangan), unmapped_lines, warnings
	 */
	public static function build(array $current, array $proposal, ?array $hasil, array $names, array $meta = []): array
	{
		$hasil = $hasil ?: null;
		// typed deductions (loans and the like) are no income: they are listed in the nett section only
		$sumber = $hasil['sumber'] ?? [];
		$codes = $sumber['kode_potongan'] ?? [];
		// a candidate's line of the JHT / JP / Kes / tax code is that row of the CURRENT column, not a typed deduction
		$formulaCodes = array_values(array_filter($codes));
		$deductionsOf = fn(array $lines): array => array_values(array_filter($lines, fn($l) => !empty($l['potongan']) && !in_array($l['kode'], $formulaCodes, true)));
		$typedDeductions = self::group($deductionsOf($current), $deductionsOf($proposal), $names);
		$current = array_values(array_filter($current, fn($l) => empty($l['potongan'])));
		$proposal = array_values(array_filter($proposal, fn($l) => empty($l['potongan'])));

		$monthly = fn(array $lines, string $basis): array => array_values(array_filter($lines, fn($l) => $l['periode'] === 'bulanan' && $l['basis'] === $basis && empty($l['peran'])));
		$gross = self::group($monthly($current, 'gross'), $monthly($proposal, 'gross'), $names);
		$nett = self::group($monthly($current, 'nett'), $monthly($proposal, 'nett'), $names);
		$otherAnnual = self::group(
			array_values(array_filter($current, fn($l) => $l['periode'] === 'tahunan' && empty($l['peran']))),
			array_values(array_filter($proposal, fn($l) => $l['periode'] === 'tahunan' && empty($l['peran']))),
			$names,
		);

		// the taxed gross monthly lines: the base of the monthly tax (nett allowances and codes outside the PPh template stay out)
		$kenaPajak = $sumber['kena_pajak'] ?? null;
		$taxed = fn($l) => $kenaPajak === null || in_array($l['kode'], $kenaPajak, true);
		$monthlyCodes = implode('+', self::codesOf([...$current, ...$proposal], fn($l) => $l['periode'] === 'bulanan' && $l['basis'] === 'gross' && $taxed($l)));

		$sheet = [
			'calculated' => $hasil !== null,
			'cash_monthly' => [
				'gross' => self::withTotal($gross, 'Sum of the gross monthly lines above'),
				'nett' => self::withTotal($nett, 'Sum of the nett monthly lines above (allowances the company pays the tax on)'),
			],
			'deductions_monthly' => null,
			'deductions_typed' => $typedDeductions,
			'total_monthly' => null,
			'annual_cash' => [
				'thr' => self::peran('thr', $current, $proposal, $names, $hasil, $monthlyCodes),
				'bpc' => self::peran('bpc', $current, $proposal, $names, $hasil, $monthlyCodes),
				'other' => $otherAnnual['rows'],
			],
			'total_yearly' => null,
			'benefits' => $meta['benefits'] ?? [],
			'info' => [
				'kode_template_gaji' => $sumber['kode_template_gaji'] ?? null,
				'kode_bpjs_tk' => $sumber['kode_bpjs_tk'] ?? null,
				'kode_bpjs_kes' => $sumber['kode_bpjs_kes'] ?? null,
				'rumus_bpjs_tk' => $sumber['rumus_bpjs_tk'] ?? null,
				'rumus_bpjs_kes' => $sumber['rumus_bpjs_kes'] ?? null,
				'kode_tipe_ptkp' => $sumber['kode_tipe_ptkp'] ?? null,
				'ptkp' => $sumber['ptkp'] ?? null,
				'pph_template' => $sumber['pph_template'] ?? null,
				'kena_pajak' => $kenaPajak,
				'tanggal_tarif' => $sumber['tanggal'] ?? null,
				'bpjs_tk_efektif' => $sumber['bpjs_tk_efektif'] ?? null,
				'bpjs_kes_efektif' => $sumber['bpjs_kes_efektif'] ?? null,
				'unmapped_lines' => $meta['unmapped_lines'] ?? [],
				'warnings' => $meta['warnings'] ?? [],
			],
		];
		if (!$hasil) return $sheet;

		$c = $hasil['current'];
		$p = $hasil['proposal'];
		// the BPJS and tax rows carry the name of their payroll component (D03 Jamsostek 2%, ...), as the sheet lists components
		$sheet['deductions_monthly'] = [
			'bpjs_jht' => self::bpjs('jht', 'JHT', 'JHT = jht_tk % x the BPJS TK base. Base = the monthly lines named in the BPJS TK formula (' . ($sumber['rumus_bpjs_tk'] ?? '?') . ', template ' . ($sumber['kode_template_gaji'] ?? '?') . ', type ' . ($sumber['kode_bpjs_tk'] ?? '?') . '), raised to min_gaji when lower. Rounded to whole Rupiah.', $c, $p, $codes['jht'] ?? null, $sumber['rumus_bpjs_tk'] ?? null),
			'bpjs_jp' => self::bpjs('jp', 'JP', 'JP = jp_tk % x the same base, held at maks_gaji_jp when that is above 0. Rounded to whole Rupiah.', $c, $p, $codes['jp'] ?? null, $sumber['rumus_bpjs_tk'] ?? null),
			'bpjs_kes' => self::bpjs('kes', 'Kes', 'BPJS Kesehatan = karyawan % x the Kes base. Base = the monthly lines named in the BPJS Kes formula (' . ($sumber['rumus_bpjs_kes'] ?? '?') . ', type ' . ($sumber['kode_bpjs_kes'] ?? '?') . '), raised to min_gaji, then held at premi_maks. Rounded to whole Rupiah.', $c, $p, $codes['kes'] ?? null, $sumber['rumus_bpjs_kes'] ?? null),
			// the deductions payroll typed, added up (each line is in deductions_typed); taken off the nett income
			'potongan_lain' => self::derived($c['potongan'] ?? 0, $p['potongan'] ?? 0, 'Deductions payroll typed (loans, Editable and the like): taken off the nett income per month, no tax effect', 'Sum of the typed deductions', 'Sum of the typed deductions'),
			'tax' => self::tax('bulanan', 'Tax per month = the yearly tax (Pasal 17) / 12. Yearly gross = the gross monthly lines the PPh template ' . (($sumber['pph_template']['nama'] ?? null) ?: '') . ' taxes x 12 + the company JKK, JKM and BPJS Kes premiums x 12; taxable = that gross - PTKP (' . ($sumber['kode_tipe_ptkp'] ?? '?') . ') - biaya jabatan (5%, at most 6,000,000 a year) - JHT and JP per year; the tax is taken per layer of the Pasal 17 rates. Nett allowances stay out. Rounded to whole Rupiah.', $c, $p, $codes['tax'] ?? null, $monthlyCodes),
		];
		$sheet['total_monthly'] = [
			'nett_income' => self::derived($c['total']['nett_bulanan'], $p['total']['nett_bulanan'],
				'Nett income per month = gross monthly cash + BPJS (JHT, JP, Kes) + tax + the deductions payroll typed (loans and the like)',
				self::signed([$c['bulanan_gross'], $c['bpjs']['jht']['jumlah'], $c['bpjs']['jp']['jumlah'], $c['bpjs']['kes']['jumlah'], $c['pajak']['bulanan']['jumlah'], $c['potongan'] ?? 0], $c['total']['nett_bulanan']),
				self::signed([$p['bulanan_gross'], $p['bpjs']['jht']['jumlah'], $p['bpjs']['jp']['jumlah'], $p['bpjs']['kes']['jumlah'], $p['pajak']['bulanan']['jumlah'], $p['potongan'] ?? 0], $p['total']['nett_bulanan'])),
			'nett_income_after_nett_allowances' => self::derived($c['total']['nett_bulanan_setelah_tunjangan_nett'], $p['total']['nett_bulanan_setelah_tunjangan_nett'],
				'Nett income after the nett allowances = nett income per month + the nett monthly lines',
				self::signed([$c['total']['nett_bulanan'], $c['bulanan_nett']], $c['total']['nett_bulanan_setelah_tunjangan_nett']),
				self::signed([$p['total']['nett_bulanan'], $p['bulanan_nett']], $p['total']['nett_bulanan_setelah_tunjangan_nett'])),
		];
		// the other annual lines (bonus and the like) are taxed by what they add after THR and BPC
		$otherCodes = implode('+', $otherAnnual['codes']);
		$sheet['deductions_monthly'] = self::withNames($sheet['deductions_monthly'], $names);
		$sheet['annual_cash']['other_tax'] = $otherAnnual['codes'] ? self::tax('lain', 'Tax on the other annual lines = the yearly tax (Pasal 17) with them - the yearly tax with THR and BPC only.', $c, $p, $codes['tax'] ?? null, $otherCodes) : null;
		// each other annual line with its own tax (by what it adds after the lines before, in code order) and its nett, as the Excel's
		// Annual Cash rows ("Tax", "Total ... Nett (pa)")
		foreach ($sheet['annual_cash']['other'] as $key => $row) {
			$kode = $row['kode'];
			$tc = (float) ($c['pajak']['lain_per_kode'][$kode]['jumlah'] ?? 0);
			$tp = (float) ($p['pajak']['lain_per_kode'][$kode]['jumlah'] ?? 0);
			$sheet['annual_cash']['other'][$key]['tax'] = self::derived($tc, $tp, "Tax on $kode = the yearly tax (Pasal 17) with it - the yearly tax with THR, BPC and the annual lines before it (code order).",
				self::money($tc), self::money($tp), ['kode' => $codes['tax'] ?? null]);
			$sheet['annual_cash']['other'][$key]['total_nett'] = self::derived($row['current'] + $tc, $row['proposal'] + $tp, "$kode nett = the amount + the tax on it",
				self::signed([$row['current'], $tc], $row['current'] + $tc), self::signed([$row['proposal'], $tp], $row['proposal'] + $tp));
		}
		$sheet['total_yearly'] = [
			'gross_income' => self::derived($c['total']['gross_tahunan'], $p['total']['gross_tahunan'],
				'Gross income per year = (gross + nett monthly lines) x 12 + the annual lines',
				'(' . self::money($c['bulanan']) . ') x 12 + ' . self::money($c['tahunan']) . ' = ' . self::money($c['total']['gross_tahunan']),
				'(' . self::money($p['bulanan']) . ') x 12 + ' . self::money($p['tahunan']) . ' = ' . self::money($p['total']['gross_tahunan'])),
			'tax' => self::derived($c['total']['pajak_tahunan'], $p['total']['pajak_tahunan'],
				'Tax per year = monthly tax x 12 + the tax on THR + the tax on BPC + the tax on the other annual lines',
				self::money($c['pajak']['bulanan']['jumlah']) . ' x 12 + ' . self::money($c['pajak']['thr']['jumlah']) . ' + ' . self::money($c['pajak']['bpc']['jumlah']) . ' + ' . self::money($c['pajak']['lain']['jumlah']) . ' = ' . self::money($c['total']['pajak_tahunan']),
				self::money($p['pajak']['bulanan']['jumlah']) . ' x 12 + ' . self::money($p['pajak']['thr']['jumlah']) . ' + ' . self::money($p['pajak']['bpc']['jumlah']) . ' + ' . self::money($p['pajak']['lain']['jumlah']) . ' = ' . self::money($p['total']['pajak_tahunan'])),
			'bpjs' => self::derived($c['total']['bpjs_tahunan'], $p['total']['bpjs_tahunan'],
				'BPJS per year = (JHT + JP + Kes) per month x 12',
				'(' . self::money($c['bpjs']['jht']['jumlah'] + $c['bpjs']['jp']['jumlah'] + $c['bpjs']['kes']['jumlah']) . ') x 12 = ' . self::money($c['total']['bpjs_tahunan']),
				'(' . self::money($p['bpjs']['jht']['jumlah'] + $p['bpjs']['jp']['jumlah'] + $p['bpjs']['kes']['jumlah']) . ') x 12 = ' . self::money($p['total']['bpjs_tahunan'])),
			// the Excel's rows 129-132: BPJS per part per year and Total Pot Income (tax + BPJS + typed deductions per year)
			'bpjs_jht' => self::perYear('JHT', $c['bpjs']['jht']['jumlah'], $p['bpjs']['jht']['jumlah'], $codes['jht'] ?? null),
			'bpjs_jp' => self::perYear('JP', $c['bpjs']['jp']['jumlah'], $p['bpjs']['jp']['jumlah'], $codes['jp'] ?? null),
			'bpjs_kes' => self::perYear('BPJS Kes', $c['bpjs']['kes']['jumlah'], $p['bpjs']['kes']['jumlah'], $codes['kes'] ?? null),
			'potongan_lain' => self::perYear('Typed deductions', $c['potongan'] ?? 0, $p['potongan'] ?? 0, null),
			'total_potongan' => self::derived($c['total']['pajak_tahunan'] + $c['total']['bpjs_tahunan'] + ($c['potongan'] ?? 0) * 12,
				$p['total']['pajak_tahunan'] + $p['total']['bpjs_tahunan'] + ($p['potongan'] ?? 0) * 12,
				'Total Pot Income = tax + BPJS (JHT, JP, Kes) + the typed deductions, per year',
				self::signed([$c['total']['pajak_tahunan'], $c['total']['bpjs_tahunan'], ($c['potongan'] ?? 0) * 12], $c['total']['pajak_tahunan'] + $c['total']['bpjs_tahunan'] + ($c['potongan'] ?? 0) * 12),
				self::signed([$p['total']['pajak_tahunan'], $p['total']['bpjs_tahunan'], ($p['potongan'] ?? 0) * 12], $p['total']['pajak_tahunan'] + $p['total']['bpjs_tahunan'] + ($p['potongan'] ?? 0) * 12)),
			'nett_income' => self::derived($c['total']['nett_tahunan'], $p['total']['nett_tahunan'],
				'Nett income per year = gross income + tax + BPJS (tax and BPJS are negative)',
				self::signed([$c['total']['gross_tahunan'], $c['total']['pajak_tahunan'], $c['total']['bpjs_tahunan']], $c['total']['nett_tahunan']),
				self::signed([$p['total']['gross_tahunan'], $p['total']['pajak_tahunan'], $p['total']['bpjs_tahunan']], $p['total']['nett_tahunan'])),
		];

		return $sheet;
	}

	// ------------------------------------------------------------------------------------------------------------

	private static function money(float|int $n): string
	{
		return number_format($n, 0, '.', ',');
	}

	/** current / proposal / variance / pct (0 when CURRENT is 0). */
	private static function pair(float $current, float $proposal): array
	{
		return ['current' => $current, 'proposal' => $proposal, 'variance' => $proposal - $current, 'pct' => $current != 0 ? ($proposal - $current) / $current : 0];
	}

	/** A derived row: the pair, its `formula` (payroll codes joined by +, or null when it is not built from components) and its `explanation`. */
	private static function derived(float $current, float $proposal, string $rule, string $currentText, string $proposalText, array $extra = [], ?string $formula = null): array
	{
		// the payroll id first, then the numbers, the formula and any detail
		return [
			...array_intersect_key($extra, ['kode' => 1]),
			...self::pair($current, $proposal),
			'formula' => $formula,
			'explanation' => ['rule' => $rule, 'current' => $currentText, 'proposal' => $proposalText],
			...array_diff_key($extra, ['kode' => 1]),
		];
	}

	/** A monthly amount per year (x 12), as the Excel's "BPJS (JHT 2%) (pa)" rows. */
	private static function perYear(string $label, float $current, float $proposal, ?string $kode): array
	{
		return self::derived($current * 12, $proposal * 12, "$label per year = the monthly amount x 12",
			self::money($current) . ' x 12 = ' . self::money($current * 12), self::money($proposal) . ' x 12 = ' . self::money($proposal * 12), ['kode' => $kode]);
	}

	/** "100 - 20 - 5 = 75": the parts with their signs, then the result. */
	private static function signed(array $parts, float $result): string
	{
		$text = '';
		foreach ($parts as $i => $part) {
			$text .= $i === 0 ? self::money($part) : ($part < 0 ? ' - ' . self::money(-$part) : ' + ' . self::money($part));
		}

		return $text . ' = ' . self::money($result);
	}

	/** The distinct payroll codes of the lines that pass $keep, in order. */
	private static function codesOf(array $lines, ?callable $keep = null): array
	{
		return array_values(array_unique(array_column($keep ? array_filter($lines, $keep) : $lines, 'kode')));
	}

	private static function amountsByCode(array $lines): array
	{
		$out = [];
		foreach ($lines as $l) $out[$l['kode']] = ($out[$l['kode']] ?? 0) + (float) $l['jumlah'];

		return $out;
	}

	/** One row per payroll component of a group, keyed by the slug of its name (the code is appended when two names collide). */
	private static function group(array $current, array $proposal, array $names): array
	{
		$c = self::amountsByCode($current);
		$p = self::amountsByCode($proposal);
		$rows = [];
		foreach (array_values(array_unique([...array_keys($c), ...array_keys($p)])) as $kode) {
			$name = $names[$kode] ?? $kode;
			$key = Str::slug($name, '_') ?: strtolower($kode);
			if (isset($rows[$key])) $key .= '_' . strtolower($kode);
			$rows[$key] = ['kode' => $kode, 'nama' => $name, ...self::pair($c[$kode] ?? 0, $p[$kode] ?? 0)];
		}

		return ['rows' => $rows, 'codes' => array_values(array_unique([...array_keys($c), ...array_keys($p)])), 'current' => array_sum($c), 'proposal' => array_sum($p), 'text' => ['current' => self::sumText($c, $names), 'proposal' => self::sumText($p, $names)]];
	}

	private static function sumText(array $amounts, array $names): string
	{
		$parts = [];
		foreach ($amounts as $kode => $amount) {
			if ($amount != 0) $parts[] = $kode . ' ' . self::money($amount);
		}

		return $parts ? implode(' + ', $parts) : '0';
	}

	/** The rows of a group plus its `total` row. */
	private static function withTotal(array $group, string $rule): array
	{
		return [...$group['rows'], 'total' => self::derived($group['current'], $group['proposal'], $rule,
			$group['text']['current'] . ' = ' . self::money($group['current']), $group['text']['proposal'] . ' = ' . self::money($group['proposal']), [], implode('+', $group['codes']))];
	}

	/** The THR / BPC block: the amount line(s) of that role, the tax on it, and the nett of both. */
	private static function peran(string $peran, array $current, array $proposal, array $names, ?array $hasil, string $monthlyCodes): array
	{
		$of = fn(array $lines): array => array_values(array_filter($lines, fn($l) => ($l['peran'] ?? null) === $peran));
		$c = $of($current);
		$p = $of($proposal);
		$kode = ($p[0] ?? $c[0] ?? [])['kode'] ?? null;
		$amount = [...self::pair(array_sum(array_map(fn($l) => (float) $l['jumlah'], $c)), array_sum(array_map(fn($l) => (float) $l['jumlah'], $p))), 'formula' => implode('+', self::codesOf([...$c, ...$p]))];
		$block = ['kode' => $kode, 'nama' => $kode ? ($names[$kode] ?? $kode) : null, 'amount' => $amount, 'tax' => null, 'total_nett' => null];
		if (!$hasil) return $block;

		$label = strtoupper($peran);
		$hc = $hasil['current'];
		$hp = $hasil['proposal'];
		$baseRule = $peran === 'thr'
			? 'Tax on THR = the yearly tax (Pasal 17) with THR - the yearly tax without it.'
			: 'Tax on BPC = the yearly tax (Pasal 17) with THR and BPC - the yearly tax with THR only.';
		$sumber = $hasil['sumber'] ?? [];
		// THR row base = monthly + THR; BPC row base = monthly + THR + BPC
		$roles = $peran === 'thr' ? ['thr'] : ['thr', 'bpc'];
		$baseCodes = array_values(array_unique([...explode('+', $monthlyCodes), ...self::codesOf([...$current, ...$proposal], fn($l) => in_array($l['peran'] ?? null, $roles, true) && (!isset($sumber['kena_pajak']) || in_array($l['kode'], $sumber['kena_pajak'], true)))]));
		$block['tax'] = self::tax($peran, $baseRule, $hc, $hp, ($sumber['kode_potongan'] ?? [])['tax'] ?? null, implode('+', array_filter($baseCodes)));
		$block['total_nett'] = self::derived($hc['total'][$peran . '_nett'], $hp['total'][$peran . '_nett'], "$label nett = $label amount + the tax on it",
			self::signed([$hc[$peran], $hc['pajak'][$peran]['jumlah']], $hc['total'][$peran . '_nett']),
			self::signed([$hp[$peran], $hp['pajak'][$peran]['jumlah']], $hp['total'][$peran . '_nett']));

		return $block;
	}

	/**
	 * Adds `nama` (the payroll component name of its `kode`) to the BPJS and tax rows that have a code and no name. Also used on a
	 * stored sheet (CnbProposalSheet::present), so versions saved before 2026-12-02 show the names too.
	 */
	public static function withNames(?array $rows, array $names): ?array
	{
		if (!$rows) return $rows;
		foreach ($rows as $key => $row) {
			if (is_array($row) && !empty($row['kode']) && empty($row['nama']) && isset($names[$row['kode']])) $rows[$key]['nama'] = $names[$row['kode']];
		}

		return $rows;
	}

	/**
	 * Adds `kategori` to the monthly deduction rows: `gross` when their payroll component's kategori_cnb is gross (the sheet shows them
	 * last in Cash Monthly Gross, as payroll's Excel does with BPJS and tax), else `net`. Only where they show: the nett and the tax do not
	 * change. Read from the master each time, so a stored sheet follows a category payroll changed later.
	 *
	 * @param array<string, ?string> $categories kode => kategori_cnb (PayrollRates::componentCategories)
	 */
	public static function withCategories(?array $rows, array $categories): ?array
	{
		if (!$rows) return $rows;
		foreach ($rows as $key => $row) {
			if (!is_array($row)) continue;
			$rows[$key]['kategori'] = ($categories[$row['kode'] ?? ''] ?? null) === 'gross' ? 'gross' : 'net';
		}

		return $rows;
	}

	/** The CURRENT column's BPJS / tax row: what the candidate filled in, nothing worked out. */
	private static function filledText(string $label, float $jumlah): string
	{
		return $jumlah != 0 ? "$label: from the candidate's C&B form = " . self::money($jumlah) : "$label: not on the candidate's C&B form";
	}

	/** A BPJS deduction row with its detail (base, rate, the lines in the base, the floor or cap used). */
	private static function bpjs(string $part, string $label, string $rule, array $c, array $p, ?string $kode, ?string $formula = null): array
	{
		$text = function (array $side) use ($part, $label): string {
			$row = $side['bpjs'][$part];
			if (!empty($row['isian'])) return self::filledText($label, $row['jumlah']);
			$komponen = $row['komponen'] ?? [];
			$batas = $row['batas'] ?? null;
			$lines = $komponen ? implode(' + ', array_map(fn($k, $v) => $k . ' ' . self::money($v), array_keys($komponen), $komponen)) : 'no line of the formula is on the sheet';
			$limit = $batas ? '; ' . ($batas['jenis'] === 'min_gaji' ? 'raised to the floor ' : 'held at the cap ') . self::money($batas['nilai']) : '';

			return sprintf('%s: %s%% x %s = %s (base: %s%s)', $label, rtrim(rtrim(number_format($row['persen'], 4, '.', ''), '0'), '.'), self::money($row['dasar']), self::money($row['jumlah']), $lines, $limit);
		};

		return self::derived($c['bpjs'][$part]['jumlah'], $p['bpjs'][$part]['jumlah'], $rule, $text($c), $text($p), [
			'kode' => $kode,
			'detail' => [
				'current' => ['base' => $c['bpjs'][$part]['dasar'], 'rate_pct' => $c['bpjs'][$part]['persen'], 'components' => $c['bpjs'][$part]['komponen'] ?? [], 'limit' => $c['bpjs'][$part]['batas'] ?? null],
				'proposal' => ['base' => $p['bpjs'][$part]['dasar'], 'rate_pct' => $p['bpjs'][$part]['persen'], 'components' => $p['bpjs'][$part]['komponen'] ?? [], 'limit' => $p['bpjs'][$part]['batas'] ?? null],
			],
		], $formula);
	}

	/** "gross 198,000,000 + premiums 6,969,600 - PTKP 54,000,000 - ... = PKP 140,759,244; 5% x 60,000,000 + 15% x 80,759,244 = 15,113,887" */
	private static function yearlyText(array $y): string
	{
		$layers = $y['lapisan'] ? implode(' + ', array_map(fn($l) => rtrim(rtrim(number_format($l['persen'], 2, '.', ''), '0'), '.') . '% x ' . self::money($l['dasar']), $y['lapisan'])) : 'no tax';

		return 'gross ' . self::money($y['gaji']) . ($y['tahunan'] ? ' + annual ' . self::money($y['tahunan']) : '') . ' + company premiums ' . self::money($y['premi_perusahaan'])
			. ' - PTKP ' . self::money($y['ptkp']) . ' - biaya jabatan ' . self::money($y['biaya_jabatan']) . ' - JHT ' . self::money($y['jht']) . ' - JP ' . self::money($y['jp'])
			. ' = PKP ' . self::money($y['pkp']) . '; ' . $layers . ' = ' . self::money($y['pajak']);
	}

	/** A tax row ('bulanan', 'thr' or 'bpc') with the yearly calculation(s) behind it. */
	private static function tax(string $which, string $rule, array $c, array $p, ?string $kode, ?string $formula = null): array
	{
		$text = function (array $side) use ($which): string {
			$row = $side['pajak'][$which];
			if (!empty($row['isian'])) return self::filledText('Tax', $row['jumlah']);
			if ($which === 'bulanan') return 'yearly tax: ' . self::yearlyText($row['setahun']) . '; / 12 = ' . self::money($row['jumlah']);

			return 'with: ' . self::yearlyText($row['setahun']) . '; without: ' . self::yearlyText($row['sebelum']) . '; difference = ' . self::money($row['jumlah']);
		};
		$detail = fn(array $side) => ['yearly' => $side['pajak'][$which]['setahun'], 'yearly_before' => $side['pajak'][$which]['sebelum'] ?? null];

		return self::derived($c['pajak'][$which]['jumlah'], $p['pajak'][$which]['jumlah'], $rule, $text($c), $text($p), [
			'kode' => $kode,
			'detail' => ['current' => $detail($c), 'proposal' => $detail($p)],
		], $formula);
	}
}
