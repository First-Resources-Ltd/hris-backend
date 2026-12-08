<?php

namespace App\Recruitment\Support;

/**
 * The maths of the C&B proposal sheet (spec 2026-11-12-cnb-proposal-calculation-design.md, tax method changed 2026-11-18 to the
 * business Excel "C&B Proposal Upah", sheet New Hire - FR). Pure: lines and payroll rates go in, numbers come out, nothing is read
 * from or written to a database. PayrollRates collects the rates; the controller stores the result as the sheet's snapshot.
 *
 * A line:  ['kode' => 'I01', 'jumlah' => 12000000, 'basis' => 'gross'|'nett', 'periode' => 'bulanan'|'tahunan', 'peran' => null|'thr'|'bpc',
 *           'potongan' => true for a deduction payroll typed (D01 loan, D99 ...): it is no income and no tax base, and its amount (typed
 *           positive) is taken off the nett income per month (2026-11-24)]
 *
 * Rates:   'tk_komponen' / 'kes_komponen'  payroll codes of the BPJS base formula, e.g. ['I01', 'I07']
 *          'tk'  => ['jht_tk' => 2.0, 'jp_tk' => 1.0, 'jkk' => 0.54, 'jkm' => 0.3, 'min_gaji' => 0, 'maks_gaji_jp' => 0]
 *                   (percent; maks_gaji_jp 0 = no cap; jkk / jkm are the company's share)
 *          'kes' => ['karyawan' => 1.0, 'perusahaan' => 4.0, 'premi_maks' => 12000000, 'min_gaji' => 0]
 *          'pph' => ['ptkp' => 54000000, 'biaya_jabatan' => ['persen' => 5.0, 'maks_bulanan' => 500000],
 *                    'lapisan' => [['akhir' => 60000000, 'persen' => 5.0], ..., ['akhir' => null, 'persen' => 35.0]]]
 *
 * Tax, as the Excel's PPH21 Details: the yearly progressive tax (Pasal 17) on
 *   gross per year = taxed gross monthly lines x 12 + the company's JKK, JKM and BPJS Kes premiums x 12 (+ the annual lines, see below)
 *   minus PTKP, biaya jabatan (5% of that gross, at most 500,000 a month) and the employee's JHT and JP per year.
 * What is taxed comes from the candidate's PPh template ('pph' => 'kena_pajak' codes, 'premi' and 'pengurang' flags; see
 * PayrollRates::pphComponents): a line whose code is not in it (e.g. transport, BPC) adds nothing to the tax base.
 * The monthly tax is that yearly tax / 12. An annual line is taxed by what it adds: the yearly tax with it minus the yearly tax
 * without it, in the Excel's order (THR, then BPC, then the other annual lines), each on top of the ones before. Nett monthly lines
 * (allowances paid nett, e.g. driver, phone) stay out of the tax base, like the Excel's PROPOSAL column.
 *
 * Deductions (BPJS, tax) come out negative, like the Excel. Every BPJS amount and tax row is rounded to whole Rupiah.
 *
 * The CURRENT column is the candidate's C&B form as filled, nothing worked out (the user's call, UAT 2026-12-03): its BPJS and tax rows
 * are the candidate's lines of those payroll codes (rates 'kode_potongan', e.g. an other line payroll moved into D04), 0 when the form
 * has none, and no company premium. The formulas above are the PROPOSAL column's.
 */
class CnbProposalCalculator
{
	/**
	 * The CURRENT column's deductions payroll may have worked out by the formulas instead of taking the candidate's figures (the user,
	 * 2026-12-04): toggle => the parts it covers. Off (the default) = the candidate's lines, as filled.
	 */
	public const CURRENT_RUMUS = ['pajak', 'jamsostek', 'bpjs_kes'];

	private const RUMUS_PARTS = ['pajak' => ['tax'], 'jamsostek' => ['jht', 'jp'], 'bpjs_kes' => ['kes']];

	/**
	 * Both columns, the variance per line and per total.
	 *
	 * @return array{current: array, proposal: array, lines: array, selisih: array}
	 */
	public static function calculate(array $current, array $proposal, array $rates, array $currentRumus = []): array
	{
		$parts = [];
		foreach ($currentRumus as $toggle) $parts = [...$parts, ...(self::RUMUS_PARTS[$toggle] ?? [])];
		$sideCurrent = self::side($current, $rates, true, $parts);
		$sideProposal = self::side($proposal, $rates);

		return [
			'current' => $sideCurrent,
			'proposal' => $sideProposal,
			'lines' => self::lines($current, $proposal),
			'selisih' => self::selisih($sideCurrent, $sideProposal),
		];
	}

	/**
	 * One column; $asFilled = the CURRENT column: the BPJS and tax rows are the candidate's lines, not worked out, except the parts in
	 * $rumus (jht, jp, kes, tax), worked out from the column's own salary like the PROPOSAL column.
	 */
	public static function side(array $lines, array $rates, bool $asFilled = false, array $rumus = []): array
	{
		// the candidate's lines of the JHT / JP / Kes / tax codes: those rows of the CURRENT column (left out of the typed deductions)
		$filled = ['jht' => 0.0, 'jp' => 0.0, 'kes' => 0.0, 'tax' => 0.0];
		if ($asFilled) {
			$partOf = array_flip(array_filter($rates['kode_potongan'] ?? []));
			foreach ($lines as $i => $l) {
				$part = $partOf[$l['kode']] ?? null;
				if ($part === null) continue;
				$filled[$part] -= abs((float) $l['jumlah']);
				unset($lines[$i]);
			}
			$lines = array_values($lines);
		}
		// the typed deductions: out of every income sum and the tax, taken off the nett income (negative, like BPJS and tax)
		$potongan = -abs(array_sum(array_map(fn(array $l): float => (float) $l['jumlah'], array_filter($lines, fn(array $l): bool => !empty($l['potongan'])))));
		$lines = array_values(array_filter($lines, fn(array $l): bool => empty($l['potongan'])));
		$sum = fn(callable $keep): float => array_sum(array_map(fn(array $l): float => (float) $l['jumlah'], array_filter($lines, $keep)));

		$bulananGross = $sum(fn(array $l): bool => $l['periode'] === 'bulanan' && $l['basis'] === 'gross');
		$bulananNett = $sum(fn(array $l): bool => $l['periode'] === 'bulanan' && $l['basis'] === 'nett');
		$tahunan = $sum(fn(array $l): bool => $l['periode'] === 'tahunan');
		$annual = [
			'thr' => $sum(fn(array $l): bool => ($l['peran'] ?? null) === 'thr'),
			'bpc' => $sum(fn(array $l): bool => ($l['peran'] ?? null) === 'bpc'),
			'lain' => $sum(fn(array $l): bool => $l['periode'] === 'tahunan' && empty($l['peran'])),
		];
		$bulanan = $bulananGross + $bulananNett;

		$bpjs = $asFilled ? self::filledBpjs($filled) : self::bpjs($lines, $rates);
		// the tax sees the company premiums; worked out ones come from the salary (on the CURRENT column only when the tax is)
		$bpjsForTax = $bpjs;
		if ($asFilled && $rumus) {
			$worked = self::bpjs($lines, $rates);
			foreach (['jht', 'jp', 'kes'] as $part) if (in_array($part, $rumus, true)) $bpjs[$part] = $worked[$part];
			$bpjsForTax = [...$bpjs, 'perusahaan' => in_array('tax', $rumus, true) ? $worked['perusahaan'] : $bpjs['perusahaan']];
		}
		$bpjsBulanan = $bpjs['jht']['jumlah'] + $bpjs['jp']['jumlah'] + $bpjs['kes']['jumlah'];

		// only the components of the PPh template are taxed (no list = every component, as before the template was read)
		$kenaPajak = $rates['pph']['kena_pajak'] ?? null;
		$taxed = fn(array $l): bool => $kenaPajak === null || in_array($l['kode'], $kenaPajak, true);
		$annualTaxed = [
			'thr' => $sum(fn(array $l): bool => ($l['peran'] ?? null) === 'thr' && $taxed($l)),
			'bpc' => $sum(fn(array $l): bool => ($l['peran'] ?? null) === 'bpc' && $taxed($l)),
			'lain' => $sum(fn(array $l): bool => $l['periode'] === 'tahunan' && empty($l['peran']) && $taxed($l)),
		];
		// the other annual lines per payroll code, in code order: each is taxed by what it adds after the ones before (the Excel's
		// Annual Cash 4, 5, ... blocks); 'lain' is their sum
		$lainPerKode = [];
		foreach ($lines as $l) {
			if ($l['periode'] !== 'tahunan' || !empty($l['peran'])) continue;
			$lainPerKode[$l['kode']] = ($lainPerKode[$l['kode']] ?? 0) + ($taxed($l) ? (float) $l['jumlah'] : 0);
		}
		uksort($lainPerKode, 'strnatcasecmp');
		$bulananTaxed = $sum(fn(array $l): bool => $l['periode'] === 'bulanan' && $l['basis'] === 'gross' && $taxed($l));

		$pajak = $asFilled && !in_array('tax', $rumus, true)
			? self::filledTaxes($filled['tax'])
			: self::taxes($bulananTaxed, $annualTaxed, $bpjsForTax, $rates['pph'], $lainPerKode);

		// Excel "Total Nett Income (pm)": gross cash + BPJS + tax; "(after tax)" adds the nett allowances
		$nettBulananSetelahPajak = $bulananGross + $bpjsBulanan + $pajak['bulanan']['jumlah'] + $potongan;
		$pajakTahunan = $pajak['bulanan']['jumlah'] * 12 + $pajak['thr']['jumlah'] + $pajak['bpc']['jumlah'] + $pajak['lain']['jumlah'];
		$bpjsTahunan = $bpjsBulanan * 12;
		$grossTahunan = $bulanan * 12 + $tahunan;

		return [
			'bulanan_gross' => $bulananGross,
			'bulanan_nett' => $bulananNett,
			'bulanan' => $bulanan,
			'tahunan' => $tahunan,
			'thr' => $annual['thr'],
			'bpc' => $annual['bpc'],
			'tahunan_lain' => $annual['lain'],
			'bpjs' => $bpjs,
			'pajak' => $pajak,
			'potongan' => $potongan,
			'total' => [
				'nett_bulanan' => $nettBulananSetelahPajak,
				'nett_bulanan_setelah_tunjangan_nett' => $nettBulananSetelahPajak + $bulananNett,
				'thr_nett' => $annual['thr'] + $pajak['thr']['jumlah'],
				'bpc_nett' => $annual['bpc'] + $pajak['bpc']['jumlah'],
				'gross_tahunan' => $grossTahunan,
				'pajak_tahunan' => $pajakTahunan,
				'bpjs_tahunan' => $bpjsTahunan,
				'potongan_tahunan' => $potongan * 12,
				'nett_tahunan' => $grossTahunan + $pajakTahunan + $bpjsTahunan + $potongan * 12,
			],
		];
	}

	/**
	 * JHT, JP and Kes of the employee, plus the company's JKK, JKM and Kes premiums the tax counts as income. The base is the sum of
	 * the lines named in the formula, then the floor and the cap. Each part also says how it was reached: 'komponen' (payroll code =>
	 * amount, the lines that made the base) and 'batas' (the floor or cap that changed the base, or null). The company premiums
	 * ('perusahaan') are positive: they are income for the tax, not a deduction.
	 */
	private static function bpjs(array $lines, array $rates): array
	{
		$used = function (array $codes) use ($lines): array {
			$out = [];
			foreach ($lines as $l) {
				if ($l['periode'] === 'bulanan' && in_array($l['kode'], $codes, true)) $out[$l['kode']] = ($out[$l['kode']] ?? 0) + (float) $l['jumlah'];
			}

			return $out;
		};
		// raise a base to the floor, then hold it at the cap (a cap of 0 = none); no salary yet (base 0) = no BPJS, the floor is not
		// applied to nothing (the user, 2026-12-03)
		$limit = function (float $raw, float $min, float $max): array {
			if ($raw <= 0) return [0.0, null];
			$base = max($raw, $min);
			$batas = $raw < $min ? ['jenis' => 'min_gaji', 'nilai' => $min] : null;
			if ($max > 0 && $base > $max) {
				$base = $max;
				$batas = ['jenis' => 'maks', 'nilai' => $max];
			}

			return [$base, $batas];
		};
		$part = fn(float $dasar, float $persen, array $komponen, ?array $batas): array => [
			'dasar' => $dasar, 'persen' => $persen, 'jumlah' => -round($dasar * $persen / 100) + 0.0, 'komponen' => $komponen, 'batas' => $batas,
		];
		$premium = fn(float $dasar, float $persen): array => ['dasar' => $dasar, 'persen' => $persen, 'jumlah' => round($dasar * $persen / 100)];

		$tk = $rates['tk'];
		$tkUsed = $used($rates['tk_komponen']);
		[$tkBase, $tkBatas] = $limit(array_sum($tkUsed), (float) ($tk['min_gaji'] ?? 0), 0);
		[$jpBase, $jpBatas] = $limit(array_sum($tkUsed), (float) ($tk['min_gaji'] ?? 0), (float) ($tk['maks_gaji_jp'] ?? 0));

		$kes = $rates['kes'];
		$kesUsed = $used($rates['kes_komponen']);
		[$kesBase, $kesBatas] = $limit(array_sum($kesUsed), (float) ($kes['min_gaji'] ?? 0), (float) ($kes['premi_maks'] ?? 0));

		return [
			'jht' => $part($tkBase, (float) $tk['jht_tk'], $tkUsed, $tkBatas),
			'jp' => $part($jpBase, (float) $tk['jp_tk'], $tkUsed, $jpBatas),
			'kes' => $part($kesBase, (float) $kes['karyawan'], $kesUsed, $kesBatas),
			'perusahaan' => [
				'jkk' => $premium($tkBase, (float) ($tk['jkk'] ?? 0)),
				'jkm' => $premium($tkBase, (float) ($tk['jkm'] ?? 0)),
				'kes' => $premium($kesBase, (float) ($kes['perusahaan'] ?? 0)),
			],
		];
	}

	/** The CURRENT column's BPJS: the candidate's amounts as filled ('isian'), no base, rate or company premium. */
	private static function filledBpjs(array $filled): array
	{
		$part = fn(float $jumlah): array => ['dasar' => 0.0, 'persen' => 0.0, 'jumlah' => $jumlah, 'komponen' => [], 'batas' => null, 'isian' => true];
		$premium = ['dasar' => 0.0, 'persen' => 0.0, 'jumlah' => 0.0];

		return [
			'jht' => $part($filled['jht']), 'jp' => $part($filled['jp']), 'kes' => $part($filled['kes']),
			'perusahaan' => ['jkk' => $premium, 'jkm' => $premium, 'kes' => $premium],
		];
	}

	/** The CURRENT column's tax: the candidate's monthly amount as filled ('isian'); no tax on the annual lines. */
	private static function filledTaxes(float $monthly): array
	{
		$row = fn(float $jumlah): array => ['jumlah' => $jumlah, 'setahun' => null, 'sebelum' => null, 'isian' => true];

		return ['bulanan' => $row($monthly), 'thr' => $row(0.0), 'bpc' => $row(0.0), 'lain' => $row(0.0), 'lain_per_kode' => []];
	}

	/**
	 * The monthly tax and the tax each annual group adds (THR, BPC, the other annual lines), as the Excel's PPH21 Details blocks.
	 * Each row: jumlah (negative, whole Rupiah) and the yearly calculation it comes from ('setahun'; an annual row also has
	 * 'sebelum', the yearly calculation without it).
	 */
	private static function taxes(float $bulananGross, array $annual, array $bpjs, array $pph, array $lainPerKode = []): array
	{
		// the premiums are income and JHT / JP are deducted only when the PPh template has their components (no template = all)
		$premi = $pph['premi'] ?? ['jkk_jkm' => true, 'kes' => true];
		$pengurang = $pph['pengurang'] ?? ['jht' => true, 'jp' => true];
		$premiumsMonthly = ($premi['jkk_jkm'] ? $bpjs['perusahaan']['jkk']['jumlah'] + $bpjs['perusahaan']['jkm']['jumlah'] : 0)
			+ ($premi['kes'] ? $bpjs['perusahaan']['kes']['jumlah'] : 0);
		$pengurangBpjs = [
			'jht' => $pengurang['jht'] ? -$bpjs['jht']['jumlah'] * 12 : 0,
			'jp' => $pengurang['jp'] ? -$bpjs['jp']['jumlah'] * 12 : 0,
		];
		$premi = $premiumsMonthly * 12;
		$gaji = $bulananGross * 12;

		$base = self::yearly($gaji, 0, $premi, $pengurangBpjs, $pph);
		$rows = ['bulanan' => ['jumlah' => self::deduction($base['pajak'] / 12), 'setahun' => $base]];

		$before = $base;
		$tambahan = 0.0;
		foreach (['thr', 'bpc'] as $key) {
			$tambahan += $annual[$key];
			$with = self::yearly($gaji, $tambahan, $premi, $pengurangBpjs, $pph);
			$rows[$key] = ['jumlah' => self::deduction($with['pajak'] - $before['pajak']), 'setahun' => $with, 'sebelum' => $before];
			$before = $with;
		}
		// the other annual lines one after another (each on top of the ones before), then 'lain' = all of them together
		$afterRoles = $before;
		$rows['lain_per_kode'] = [];
		foreach ($lainPerKode as $kode => $amount) {
			$tambahan += $amount;
			$with = self::yearly($gaji, $tambahan, $premi, $pengurangBpjs, $pph);
			$rows['lain_per_kode'][$kode] = ['jumlah' => self::deduction($with['pajak'] - $before['pajak']), 'setahun' => $with, 'sebelum' => $before];
			$before = $with;
		}
		$with = self::yearly($gaji, $annual['thr'] + $annual['bpc'] + $annual['lain'], $premi, $pengurangBpjs, $pph);
		$rows['lain'] = [
			// the sum of the rows (each rounded), so the per-line rows add up to it
			'jumlah' => (float) array_sum(array_column($rows['lain_per_kode'], 'jumlah')),
			'setahun' => $with, 'sebelum' => $afterRoles,
		];

		return $rows;
	}

	/** A tax amount as a deduction: negative, whole Rupiah, and a plain 0 (not -0) when there is none. */
	private static function deduction(float $amount): float
	{
		$rounded = round($amount);

		return $rounded == 0 ? 0.0 : -$rounded;
	}

	/** One yearly Pasal 17 calculation: bruto, the non-taxable parts, PKP and the tax per layer (unrounded, like the Excel). */
	private static function yearly(float $gaji, float $tahunan, float $premi, array $pengurangBpjs, array $pph): array
	{
		$bruto = $gaji + $tahunan + $premi;
		$bj = $pph['biaya_jabatan'];
		$biayaJabatan = min($bruto * (float) $bj['persen'] / 100, (float) $bj['maks_bulanan'] * 12);
		$ptkp = (float) $pph['ptkp'];
		$pkp = $bruto - $ptkp - $biayaJabatan - $pengurangBpjs['jht'] - $pengurangBpjs['jp'];

		$lapisan = [];
		$pajak = 0.0;
		$bawah = 0.0;
		foreach ($pph['lapisan'] as $layer) {
			if ($pkp <= $bawah) break;
			$atas = $layer['akhir'] === null ? $pkp : min($pkp, (float) $layer['akhir']);
			$dasar = $atas - $bawah;
			$amount = $dasar * (float) $layer['persen'] / 100;
			$lapisan[] = ['dari' => $bawah, 'sampai' => $layer['akhir'], 'persen' => (float) $layer['persen'], 'dasar' => $dasar, 'pajak' => $amount];
			$pajak += $amount;
			if ($layer['akhir'] === null) break;
			$bawah = (float) $layer['akhir'];
		}

		return [
			'gaji' => $gaji, 'tahunan' => $tahunan, 'premi_perusahaan' => $premi, 'bruto' => $bruto,
			'ptkp' => $ptkp, 'biaya_jabatan' => $biayaJabatan, 'jht' => $pengurangBpjs['jht'], 'jp' => $pengurangBpjs['jp'],
			'pkp' => $pkp, 'lapisan' => $lapisan, 'pajak' => max($pajak, 0.0),
		];
	}

	/** Per payroll code: both amounts, the variance and the % increase (0 when CURRENT is 0). */
	private static function lines(array $current, array $proposal): array
	{
		$codes = array_values(array_unique(array_merge(array_column($current, 'kode'), array_column($proposal, 'kode'))));
		$amount = fn(array $lines, string $kode): float => array_sum(array_map(
			fn(array $l): float => (float) $l['jumlah'], array_filter($lines, fn(array $l): bool => $l['kode'] === $kode),
		));

		return array_map(function (string $kode) use ($current, $proposal, $amount): array {
			[$c, $p] = [$amount($current, $kode), $amount($proposal, $kode)];

			return ['kode' => $kode, 'current' => $c, 'proposal' => $p, 'selisih' => $p - $c, 'persen' => $c != 0 ? ($p - $c) / $c : 0];
		}, $codes);
	}

	/** Variance (PROPOSAL - CURRENT) and % increase of the totals worth comparing. */
	private static function selisih(array $current, array $proposal): array
	{
		$pair = fn(float $c, float $p): array => ['selisih' => $p - $c, 'persen' => $c != 0 ? ($p - $c) / $c : 0];
		$out = [];
		foreach (['bulanan_gross', 'bulanan_nett', 'tahunan'] as $key) $out[$key] = $pair($current[$key], $proposal[$key]);
		foreach ($current['total'] as $key => $value) $out[$key] = $pair($value, $proposal['total'][$key]);

		return $out;
	}
}
