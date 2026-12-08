<?php

namespace App\Recruitment\Support;

use Illuminate\Support\Facades\DB;

/**
 * Salary by Criteria of a candidate, as api-hris KriteriaGajiModel::upah_by_kriteria matches it for a new employee (flag
 * is_new_employee, nothing before the change): only active headers marked is_new_employee and in force on the date; a header of type
 * before, or with a key ending in _before, is skipped (a new employee has no before); a condition part (a!=b, a=b, joined by && and ||,
 * a location compared by its province) only has to be true and is not part of the nilai; the nilai is the header's other keys in order
 * (`;` joined), each part either the candidate's value or the wildcard (NULL), and per header only the matches with the fewest (NULL)
 * parts count. jumlah_penerima_bpc needs the family of an NIK, which a candidate has not, so such a header does not apply.
 *
 * The attributes come from the candidate and the PTK (CnbProposalGenerator::generate); kode_lokasi_grup and kode_tipe_lokasi are read
 * from the physical location and kode_unit_bisnis from the company, as api-hris does.
 */
class SalaryCriteria
{
	public const NILAI_NULL = '(NULL)';

	/** Employee type of an acting employee: every header reads the attributes after the change (api-hris TIPE_ACTING). */
	private const TIPE_ACTING = 'ACT';

	private static function table(string $db, string $name): string
	{
		return resolve('db_prefix') . resolve($db) . $name;
	}

	/**
	 * [kode => {jumlah (the matches added up), kriteria: [{input, nilai}] (the parts of the match that are not (NULL)), prorate}] for the
	 * components in $codes that matched; a component without a match is left out.
	 *
	 * @param array<string, ?string> $input  kode_perusahaan, kode_lokasi_payroll, kode_lokasi_fisik, kode_posisi, kode_department,
	 *                                       kode_tipe_karyawan, kode_tingkat_jabatan, kode_provinsi (the point of hire)
	 */
	public static function values(array $codes, array $input, string $date): array
	{
		if (!$codes) return [];
		$input = self::withLocationAndUnit($input);

		$headers = DB::table(self::table('db_payroll', 'mst_kriteria_gaji'))
			->whereIn('kode_komponen_gaji', $codes)->where('aktif', 1)->where('is_new_employee', 1)
			->where('tanggal_awal', '<=', $date)
			->where(fn($q) => $q->whereNull('tanggal_akhir')->orWhere('tanggal_akhir', '>=', $date))
			->orderBy('id')->get()
			->map(fn($h): array => [
				'id' => $h->id, 'kode' => $h->kode_komponen_gaji, 'tabel_referensi' => $h->tabel_referensi,
				'input_referensi' => $h->input_referensi, 'type' => $h->type ?? 'after', 'prorate' => (bool) $h->prorate,
			])->all();

		$plans = [];
		foreach ($headers as $header) {
			$plan = self::plan($header, $input, fn(string $kode): ?string => self::provinceOf($kode));
			if ($plan !== null) $plans[$header['id']] = [...$plan, 'header' => $header];
		}
		if (!$plans) return [];

		$details = DB::table(self::table('db_payroll', 'mst_kriteria_gaji_detail'))->where('aktif', 1)
			->where(function ($q) use ($plans) {
				foreach ($plans as $id => $plan) {
					$q->orWhere(fn($q) => $q->where('id_kriteria_gaji', $id)->whereIn('nilai', array_keys($plan['candidates'])));
				}
			})
			->orderBy('id_kriteria_gaji')->orderBy('id')->get(['id_kriteria_gaji', 'nilai', 'upah'])
			->map(fn($d): array => ['id_kriteria_gaji' => $d->id_kriteria_gaji, 'nilai' => $d->nilai, 'upah' => (float) $d->upah])->all();

		return self::pick($plans, $details);
	}

	/**
	 * Pure: what a header needs to be matched, or null when it does not apply to the candidate: {parts: the value keys in order,
	 * candidates: [nilai => number of (NULL) parts]}. $province gives the province of a location code (conditions on kode_lokasi*).
	 */
	public static function plan(array $header, array $input, callable $province): ?array
	{
		$tables = self::split($header['tabel_referensi'] ?? null);
		$inputs = self::split($header['input_referensi'] ?? null);
		if (count($tables) !== count($inputs)) return null;

		// a new employee has nothing before: a header of type before (unless the candidate is acting) or a _before key does not apply
		$acting = strtoupper(trim((string) ($input['kode_tipe_karyawan'] ?? ''))) === self::TIPE_ACTING;
		if (!$acting && ($header['type'] ?? 'after') === 'before') return null;
		foreach ($inputs as $key) {
			foreach (preg_split('/!=|=|&&|\|\|/', $key) as $side) {
				if (str_ends_with(trim($side), '_before')) return null;
			}
		}
		$attributes = $input;
		foreach ($input as $key => $value) $attributes[$key . '_after'] = $value;

		$parts = [];
		foreach ($inputs as $key) {
			if (self::isCondition($key)) {
				if (!self::conditionMet($key, $attributes, $province)) return null;
				continue;
			}
			// the people a Bantuan Perjalanan Cuti covers come from the family of an NIK: a candidate has none (0 = not eligible)
			if ($key === 'jumlah_penerima_bpc') return null;
			$parts[] = $key;
		}

		return ['parts' => $parts, 'candidates' => self::nilaiCandidates($parts, $attributes)];
	}

	/**
	 * Pure: every nilai the attributes can match for $parts in order, each part the value or (NULL): [nilai => number of (NULL) parts].
	 * A part the candidate has no value for can only be (NULL).
	 */
	public static function nilaiCandidates(array $parts, array $attributes): array
	{
		$candidates = ['' => 0];
		foreach ($parts as $i => $key) {
			$value = isset($attributes[$key]) && is_scalar($attributes[$key]) ? trim((string) $attributes[$key]) : '';
			$next = [];
			foreach ($candidates as $nilai => $wildcards) {
				$prefix = $i === 0 ? '' : $nilai . ';';
				if ($value !== '') $next[$prefix . $value] = $wildcards;
				$next[$prefix . self::NILAI_NULL] = $wildcards + 1;
			}
			$candidates = $next;
		}

		return $candidates;
	}

	/**
	 * Pure: the matches per component from the plans (by header id) and the details found ({id_kriteria_gaji, nilai, upah}): per header
	 * only the details with the fewest (NULL) parts (nilai compared without letter case, as the database does), added up per component.
	 */
	public static function pick(array $plans, array $details): array
	{
		$wildcards = [];
		foreach ($plans as $id => $plan) {
			foreach ($plan['candidates'] as $nilai => $n) {
				$key = mb_strtolower((string) $nilai);
				$wildcards[$id][$key] = min($wildcards[$id][$key] ?? $n, $n);
			}
		}
		$fewest = [];
		foreach ($details as $d) {
			$n = $wildcards[$d['id_kriteria_gaji']][mb_strtolower((string) $d['nilai'])] ?? null;
			if ($n !== null) $fewest[$d['id_kriteria_gaji']] = min($fewest[$d['id_kriteria_gaji']] ?? $n, $n);
		}

		$out = [];
		foreach ($details as $d) {
			$id = $d['id_kriteria_gaji'];
			$n = $wildcards[$id][mb_strtolower((string) $d['nilai'])] ?? null;
			if ($n === null || $n !== $fewest[$id]) continue;
			$header = $plans[$id]['header'];
			$kode = $header['kode'];
			$out[$kode] ??= ['jumlah' => 0.0, 'kriteria' => [], 'prorate' => (bool) ($header['prorate'] ?? false)];
			$out[$kode]['jumlah'] += (float) $d['upah'];
			foreach (explode(';', (string) $d['nilai']) as $i => $value) {
				$key = $plans[$id]['parts'][$i] ?? null;
				if ($key === null || strcasecmp(trim($value), self::NILAI_NULL) === 0) continue;
				$part = ['input' => preg_replace('/_after$/', '', $key), 'nilai' => trim($value)];
				if (!in_array($part, $out[$kode]['kriteria'], true)) $out[$kode]['kriteria'][] = $part;
			}
		}

		return $out;
	}

	/** Pure: a part of input_referensi that is a condition (a!=b, a=b, with && / ||), not a value. */
	public static function isCondition(string $part): bool
	{
		return str_contains($part, '=') || str_contains($part, '&&') || str_contains($part, '||');
	}

	/**
	 * Pure: whether a condition holds: OR groups (||) of AND atoms (&&), && binding tighter, no parentheses; an atom is left != right or
	 * left = right, compared without letter case, false when either side is missing; a kode_lokasi* side is its province. Not valid = false.
	 */
	public static function conditionMet(string $condition, array $attributes, callable $province): bool
	{
		foreach (explode('||', $condition) as $group) {
			$all = true;
			foreach (explode('&&', $group) as $atom) {
				if (!preg_match('/^\s*(\w+)\s*(!=|=)\s*(\w+)\s*$/', $atom, $m)) return false;
				if (!self::atomMet($m[1], $m[2], $m[3], $attributes, $province)) $all = false;
			}
			if ($all) return true;
		}

		return false;
	}

	private static function atomMet(string $left, string $operator, string $right, array $attributes, callable $province): bool
	{
		$value = function (string $key) use ($attributes, $province): string {
			$v = isset($attributes[$key]) && is_scalar($attributes[$key]) ? trim((string) $attributes[$key]) : '';
			if ($v === '' || !str_starts_with($key, 'kode_lokasi')) return $v;

			return (string) ($province($v) ?? '');
		};
		$l = $value($left);
		$r = $value($right);
		if ($l === '' || $r === '') return false;
		$same = strtolower($l) === strtolower($r);

		return $operator === '=' ? $same : !$same;
	}

	/** Pure: the ; separated parts of a value, trimmed, empty ones left out. */
	public static function split(?string $value): array
	{
		return array_values(array_filter(array_map('trim', explode(';', $value ?? '')), fn($part) => $part !== ''));
	}

	/** The province of a location (mst_lokasi.kode_kota > mst_kota.kode_provinsi), null when not found. */
	private static function provinceOf(string $kodeLokasi): ?string
	{
		static $cache = [];
		if (array_key_exists($kodeLokasi, $cache)) return $cache[$kodeLokasi];

		return $cache[$kodeLokasi] = DB::table(self::table('db_hr_master', 'mst_lokasi') . ' as l')
			->join(self::table('db_hr_master', 'mst_kota') . ' as k', 'k.kode', '=', 'l.kode_kota')
			->where('l.kode', $kodeLokasi)->value('k.kode_provinsi');
	}

	/** kode_lokasi_grup and kode_tipe_lokasi of the physical location and kode_unit_bisnis of the company, unless already given. */
	private static function withLocationAndUnit(array $input): array
	{
		$fisik = trim((string) ($input['kode_lokasi_fisik'] ?? ''));
		if ($fisik !== '' && (!filled($input['kode_lokasi_grup'] ?? null) || !filled($input['kode_tipe_lokasi'] ?? null))) {
			$lokasi = DB::table(self::table('db_hr_master', 'mst_lokasi'))->where('kode', $fisik)->first(['kode_lokasi_grup', 'kode_tipe_lokasi']);
			$input['kode_lokasi_grup'] = filled($input['kode_lokasi_grup'] ?? null) ? $input['kode_lokasi_grup'] : $lokasi?->kode_lokasi_grup;
			$input['kode_tipe_lokasi'] = filled($input['kode_tipe_lokasi'] ?? null) ? $input['kode_tipe_lokasi'] : $lokasi?->kode_tipe_lokasi;
		}
		$company = trim((string) ($input['kode_perusahaan'] ?? ''));
		if ($company !== '' && !filled($input['kode_unit_bisnis'] ?? null)) {
			$input['kode_unit_bisnis'] = DB::table(self::table('db_hr_master', 'mst_perusahaan') . ' as p')
				->join(self::table('db_hr_master', 'mst_grup_bisnis') . ' as g', 'g.kode', '=', 'p.kode_grup_bisnis')
				->where('p.kode', $company)->value('g.kode_unit_bisnis');
		}

		return $input;
	}
}
