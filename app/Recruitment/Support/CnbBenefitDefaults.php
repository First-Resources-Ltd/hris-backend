<?php

namespace App\Recruitment\Support;

use App\Recruitment\Models\TrnCandidateModel;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * The benefits of a C&B proposal that come from settings, not typed by payroll (spec 2026-11-18-cnb-proposal-sheet-redesign-design.md):
 * the medical plafon from the ESS medical template that fits the candidate (as api-hris TemplateMedicalModel matches an employee: physical
 * location, gender, marital status, job level group, employee type; '*' = every value), and the leave days from the company's
 * trn_batas_plafon_cuti on the join date (job level group, 0 years of service). The C&B form lines they fill are fixed below.
 */
class CnbBenefitDefaults
{
	/** C&B form benefit line => where its value comes from: [medical, kode_medical, plafon|kamar] or [cuti]. */
	public const LINES = [
		'medical_rawat_jalan' => ['medical', 'MT001', 'plafon'],
		'rawat_inap_tarif_kamar' => ['medical', 'MT002', 'kamar'],
		'rawat_inap_batas_klaim' => ['medical', 'MT002', 'plafon'],
		'hari_cuti' => ['cuti'],
	];

	private const FIELDS = ['lokasi', 'jenis_kelamin', 'status_pernikahan', 'grup_tingkat_jabatan', 'tipe_karyawan'];

	/**
	 * [kode_field => {nilai: {jumlah|hari}|null, sumber: text}] for the lines above. $header is CnbProposalSheet::header(); $gajiPokok
	 * the Proposal basic salary (for a {gaji_pokok} formula).
	 */
	public static function for(TrnCandidateModel $candidate, array $header, ?float $gajiPokok): array
	{
		$date = $header['tanggal_berlaku'] ?? now(resolve('app_timezone'))->format('Y-m-d');
		$group = $header['kode_tingkat_jabatan']
			? DB::table(resolve('db_prefix') . resolve('db_hr_master') . 'mst_tingkat_jabatan')->where('kode', $header['kode_tingkat_jabatan'])->value('kode_grup_tingkat_jabatan')
			: null;

		$medical = self::medical($candidate, $group, $date);
		$cuti = self::leaveDays($header['kode_perusahaan'] ?? null, $group, $date);

		$out = [];
		foreach (self::LINES as $field => $source) {
			if ($source[0] === 'cuti') {
				$out[$field] = $cuti['hari'] === null
					? ['nilai' => null, 'sumber' => $cuti['alasan']]
					: ['nilai' => ['hari' => $cuti['hari']], 'sumber' => $cuti['sumber']];
				continue;
			}
			[, $kode, $what] = $source;
			$detail = $medical['detail'][$kode] ?? null;
			if (!$detail) {
				$out[$field] = ['nilai' => null, 'sumber' => $medical['alasan'] ?? "The medical template {$medical['kode']} has no $kode."];
				continue;
			}
			$amount = $what === 'kamar'
				? ($detail->batas_biaya_kamar === null ? null : (float) $detail->batas_biaya_kamar)
				: self::formula((string) $detail->formula, $gajiPokok);
			$out[$field] = $amount === null
				? ['nilai' => null, 'sumber' => "Medical template {$medical['kode']} ($kode) has no value for this line" . (str_contains((string) $detail->formula, '{gaji_pokok}') && $gajiPokok === null ? ' until the Proposal basic salary is typed.' : '.')]
				: ['nilai' => ['jumlah' => $amount], 'sumber' => "Medical template {$medical['kode']} · $kode"];
		}

		return $out;
	}

	/**
	 * The other medical types of the candidate's medical template (those no C&B form line above takes, e.g. Frame, Lens, Persalinan),
	 * as locked benefit rows: [{kode_field: "#<kode_medical>", nama, cnb_isian: amount, nilai_proposal: {jumlah, keterangan}, sumber}].
	 * keterangan says how often it can be claimed ("1x per 36 bulan"). Empty when no template fits.
	 */
	public static function medicalExtras(TrnCandidateModel $candidate, array $header, ?float $gajiPokok): array
	{
		$date = $header['tanggal_berlaku'] ?? now(resolve('app_timezone'))->format('Y-m-d');
		$group = $header['kode_tingkat_jabatan']
			? DB::table(resolve('db_prefix') . resolve('db_hr_master') . 'mst_tingkat_jabatan')->where('kode', $header['kode_tingkat_jabatan'])->value('kode_grup_tingkat_jabatan')
			: null;
		$medical = self::medical($candidate, $group, $date);
		if (!$medical['detail']) return [];

		$taken = array_column(array_filter(self::LINES, fn($s) => $s[0] === 'medical'), 1);
		$em = resolve('db_prefix') . env('DB_ESS_MASTER_DATABASE', 'ess_master') . '.';
		$names = DB::table($em . 'mst_medical_type')->whereIn('kode', array_keys($medical['detail']))->pluck('medical_type', 'kode');
		$rows = [];
		foreach ($medical['detail'] as $kode => $detail) {
			if (in_array($kode, $taken, true)) continue;
			$often = $detail->max_klaim && $detail->interval_bulan ? "{$detail->max_klaim}x per {$detail->interval_bulan} bulan" : null;
			$rows[] = [
				'kode_field' => '#' . $kode,
				'nama' => $names[$kode] ?? $kode,
				'cnb_isian' => 'amount',
				'nilai_proposal' => array_filter(['jumlah' => self::formula((string) $detail->formula, $gajiPokok), 'keterangan' => $often], fn($v) => $v !== null),
				'sumber' => "Medical template {$medical['kode']} · $kode",
			];
		}

		return $rows;
	}

	/**
	 * The medical template version in force for the join date's year (per kode the latest with tanggal_efektif <= 1 Jan, active) whose
	 * assignment fits the candidate, with its details by kode_medical. {kode, detail, alasan}: alasan when none or several fit.
	 */
	private static function medical(TrnCandidateModel $candidate, ?string $group, string $date): array
	{
		$em = resolve('db_prefix') . env('DB_ESS_MASTER_DATABASE', 'ess_master') . '.';
		$detail = $candidate->detail;
		$atribut = [
			'lokasi' => CnbProposalSheet::ptkInfo($candidate)['lokasi_fisik']['kode'] ?? null,
			'jenis_kelamin' => $detail?->jenis_kelamin?->value ?? $detail?->jenis_kelamin,
			'status_pernikahan' => $detail?->kode_status_pernikahan,
			'grup_tingkat_jabatan' => $group,
			'tipe_karyawan' => CnbProposalSheet::ptkInfo($candidate)['tipe_karyawan']['kode'] ?? null,
		];
		$versions = DB::table($em . 'mst_template_medical')->where('tanggal_efektif', '<=', substr($date, 0, 4) . '-01-01')
			->orderByDesc('tanggal_efektif')->get()->unique('kode')->where('aktif', 1)->values();
		$match = [];
		foreach ($versions as $version) {
			$field = array_fill_keys(self::FIELDS, []);
			foreach (DB::table($em . 'mst_template_medical_assignment')->where('id_template_medical', $version->id)->get(['field', 'nilai']) as $a) {
				$field[$a->field][$a->nilai] = true;
			}
			$fits = true;
			foreach (self::FIELDS as $key) {
				if (isset($field[$key]['*'])) continue;
				if (!isset($atribut[$key]) || !isset($field[$key][(string) $atribut[$key]])) $fits = false;
			}
			if ($fits) $match[] = $version;
		}
		if (count($match) !== 1) {
			$label = implode(', ', array_map(fn($k) => $k . ' ' . ($atribut[$k] ?? '-'), self::FIELDS));

			return ['kode' => null, 'detail' => [], 'alasan' => (count($match) ? 'Several medical templates fit the candidate: ' . implode(', ', array_column($match, 'kode')) : 'No medical template fits the candidate') . " ($label)."];
		}

		return [
			'kode' => $match[0]->kode,
			'detail' => DB::table($em . 'mst_template_medical_detail')->where('id_template_medical', $match[0]->id)->get()->keyBy('kode_medical')->all(),
			'alasan' => null,
		];
	}

	/** The company's leave days on the join date for the job level group and 0 years of service. {hari, sumber, alasan}. */
	private static function leaveDays(?string $company, ?string $group, string $date): array
	{
		if (!$company || !$group) return ['hari' => null, 'sumber' => null, 'alasan' => 'The company and job level are needed for the leave days.'];
		$et = resolve('db_prefix') . env('DB_ESS_TRANSACTION_DATABASE', 'ess_transaction') . '.';
		$on = Carbon::parse($date);
		$header = DB::table($et . 'trn_batas_plafon_cuti')->where('kode_perusahaan', $company)->where('tanggal_awal', '<=', $on->format('Y-m-d 23:59:59'))
			->orderByDesc('tanggal_awal')->get()
			->first(fn($h) => $on->lt(Carbon::parse($h->tanggal_awal)->addMonths((int) $h->durasi_berlaku)));
		if (!$header) return ['hari' => null, 'sumber' => null, 'alasan' => "No leave quota (trn_batas_plafon_cuti) of company $company in force on $date."];
		$row = DB::table($et . 'trn_batas_plafon_cuti_detail')->where('id_batas_plafon_cuti', $header->id)
			->where('kode_grup_tingkat_jabatan', $group)->where('length_of_service', '<=', 0)->orderByDesc('length_of_service')->first();
		if (!$row) return ['hari' => null, 'sumber' => null, 'alasan' => "The leave quota of company $company has no row for job level group $group."];

		return ['hari' => (int) $row->batas_plafon, 'sumber' => "Batas plafon cuti $company · grup $group", 'alasan' => null];
	}

	/**
	 * A medical formula: numbers, + - * /, brackets and {gaji_pokok} (as api-hris hitung_formula allows), parsed here, never eval'd.
	 * Null when it cannot be worked out (a syntax error, or {gaji_pokok} without a basic salary).
	 */
	public static function formula(string $formula, ?float $gajiPokok): ?float
	{
		if (str_contains($formula, '{gaji_pokok}')) {
			if ($gajiPokok === null) return null;
			$formula = str_replace('{gaji_pokok}', (string) $gajiPokok, $formula);
		}
		if (!preg_match_all('/\d+(?:\.\d+)?|[-+*\/()]/', $formula, $m) || preg_replace('/[\d.\s+\-*\/()]/', '', $formula) !== '') return null;
		$tokens = $m[0];
		$pos = 0;
		$value = self::expression($tokens, $pos);

		return $value === null || $pos !== count($tokens) ? null : round($value, 2);
	}

	private static function expression(array $t, int &$pos): ?float
	{
		$value = self::term($t, $pos);
		while ($value !== null && isset($t[$pos]) && in_array($t[$pos], ['+', '-'], true)) {
			$op = $t[$pos++];
			$right = self::term($t, $pos);
			if ($right === null) return null;
			$value = $op === '+' ? $value + $right : $value - $right;
		}

		return $value;
	}

	private static function term(array $t, int &$pos): ?float
	{
		$value = self::factor($t, $pos);
		while ($value !== null && isset($t[$pos]) && in_array($t[$pos], ['*', '/'], true)) {
			$op = $t[$pos++];
			$right = self::factor($t, $pos);
			if ($right === null || ($op === '/' && $right == 0)) return null;
			$value = $op === '*' ? $value * $right : $value / $right;
		}

		return $value;
	}

	private static function factor(array $t, int &$pos): ?float
	{
		$token = $t[$pos] ?? null;
		if ($token === '-') {
			$pos++;
			$v = self::factor($t, $pos);

			return $v === null ? null : -$v;
		}
		if ($token === '(') {
			$pos++;
			$v = self::expression($t, $pos);
			if (($t[$pos] ?? null) !== ')') return null;
			$pos++;

			return $v;
		}
		if ($token !== null && is_numeric($token)) {
			$pos++;

			return (float) $token;
		}

		return null;
	}
}
