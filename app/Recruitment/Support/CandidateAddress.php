<?php

namespace App\Recruitment\Support;

use App\Recruitment\Models\TrnCandidateDetailModel;
use Illuminate\Support\Facades\DB;

/**
 * The candidate's current (saat_ini) and KTP (ktp) addresses in parts (2026-12-01): alamat_<x> is the street line ("Alamat"),
 * next to it kode_kecamatan_<x> / kecamatan_<x>_lainnya, kode_kota_<x> / kota_<x>_lainnya, kode_provinsi_<x> /
 * provinsi_<x>_lainnya, kode_pos_<x> and kode_negara_<x>.
 * Indonesia: the kecamatan, kota and provinsi come from hr_master (kecamatan in the kota, kota in the provinsi); only the street
 * and the kode pos are typed. Another country: everything is typed.
 * Required to submit the form: in Indonesia everything but the kode pos; abroad only the street (and the negara, which says abroad).
 * HRIS, the contract letter and the screens get one line: full().
 */
final class CandidateAddress
{
	public const INDONESIA = 'INA';

	public const KINDS = ['saat_ini', 'ktp'];

	/** Master code field => the text typed instead for another country (one address kind). */
	public static function pairs(string $kind): array
	{
		return [
			"kode_kecamatan_$kind" => "kecamatan_{$kind}_lainnya",
			"kode_kota_$kind" => "kota_{$kind}_lainnya",
			"kode_provinsi_$kind" => "provinsi_{$kind}_lainnya",
		];
	}

	/** table => kode => nama, read in this request. */
	private static array $names = [];

	/** The part fields of one address, street line first. */
	public static function fields(string $kind): array
	{
		$pairs = self::pairs($kind);
		return ["alamat_$kind", ...array_merge(...array_map(fn($code) => [$code, $pairs[$code]], array_keys($pairs))),
			"kode_pos_$kind", "kode_negara_$kind"];
	}

	/** Every part field of both addresses except the street lines (those were there before). */
	public static function partFields(): array
	{
		return array_values(array_filter(array_merge(...array_map(self::fields(...), self::KINDS)), fn($f) => !str_starts_with($f, 'alamat_')));
	}

	/** The fields a submitted form still lacks for this address (empty = complete). */
	public static function missing(array $v, string $kind): array
	{
		$missing = [];
		if (blank($v["alamat_$kind"] ?? null)) $missing[] = "alamat_$kind";
		if (blank($v["kode_negara_$kind"] ?? null)) $missing[] = "kode_negara_$kind";
		elseif ($v["kode_negara_$kind"] === self::INDONESIA) {
			foreach (["kode_provinsi_$kind", "kode_kota_$kind", "kode_kecamatan_$kind"] as $field) {
				if (blank($v[$field] ?? null)) $missing[] = $field;
			}
		}
		return $missing;
	}

	/** Indonesia: the master codes are kept and the typed names dropped; another country: the reverse. */
	public static function normalize(array $v, string $kind): array
	{
		$negara = $v["kode_negara_$kind"] ?? null;
		if (blank($negara)) return $v;
		foreach (self::pairs($kind) as $code => $text) {
			if ($negara === self::INDONESIA) $v[$text] = null;
			else $v[$code] = null;
		}
		return $v;
	}

	/** Hierarchy errors of one address (field => message): the kecamatan in the kota, the kota in the provinsi, the provinsi in the negara. */
	public static function errors(array $v, string $kind): array
	{
		$master = resolve('db_prefix') . resolve('db_hr_master');
		$parent = fn(string $table, string $column, ?string $kode) => DB::table($master . $table)->where('kode', $kode)->value($column);
		$negara = $v["kode_negara_$kind"] ?? null;
		$provinsi = $v["kode_provinsi_$kind"] ?? null;
		$kota = $v["kode_kota_$kind"] ?? null;
		$kecamatan = $v["kode_kecamatan_$kind"] ?? null;

		$errors = [];
		if (filled($provinsi) && filled($negara) && $parent('mst_provinsi', 'kode_negara', $provinsi) !== $negara) {
			$errors["kode_provinsi_$kind"] = 'The province is not in the chosen country.';
		}
		if (filled($kota)) {
			if (blank($provinsi)) $errors["kode_provinsi_$kind"] = 'Pick the province of the city.';
			elseif ($parent('mst_kota', 'kode_provinsi', $kota) !== $provinsi) $errors["kode_kota_$kind"] = 'The city is not in the chosen province.';
		}
		if (filled($kecamatan)) {
			if (blank($kota)) $errors["kode_kota_$kind"] = 'Pick the city of the kecamatan.';
			elseif ($parent('mst_kecamatan', 'kode_kota', $kecamatan) !== $kota) $errors["kode_kecamatan_$kind"] = 'The kecamatan is not in the chosen city.';
		}
		return $errors;
	}

	/**
	 * One line: "Jl. X, Kec. Y, Kota, Provinsi 12345, Negara". Old rows have only the street line, which then is the whole address.
	 * The KTP address of a candidate whose KTP is the current address is the current one.
	 */
	public static function full(?TrnCandidateDetailModel $detail, string $kind): ?string
	{
		if (!$detail) return null;
		if ($kind === 'ktp' && $detail->alamat_ktp_sama === true) $kind = 'saat_ini';
		$names = self::names($detail, $kind);
		$region = trim(implode(' ', array_filter([$names['provinsi'], $detail->{"kode_pos_$kind"}], 'filled')));
		$parts = array_filter([
			trim((string) $detail->{"alamat_$kind"}),
			// "Kec." only for an Indonesian kecamatan; abroad the typed text as is
			filled($detail->{"kode_kecamatan_$kind"}) ? 'Kec. ' . $names['kecamatan'] : $names['kecamatan'],
			$names['kota'],
			$region,
			$names['negara'],
		], 'filled');
		return $parts ? implode(', ', $parts) : null;
	}

	/** The names of the kecamatan, kota, provinsi and negara of one address (the typed text abroad). */
	public static function names(TrnCandidateDetailModel $detail, string $kind): array
	{
		$master = resolve('db_prefix') . resolve('db_hr_master');
		// lists (Candidate Database) join many addresses: each master name is read once per request
		$name = fn(string $table, ?string $kode) => filled($kode)
			? (self::$names[$table][$kode] ??= DB::table($master . $table)->where('kode', $kode)->value('nama'))
			: null;
		return [
			'kecamatan' => $name('mst_kecamatan', $detail->{"kode_kecamatan_$kind"}) ?? $detail->{"kecamatan_{$kind}_lainnya"},
			'kota' => $name('mst_kota', $detail->{"kode_kota_$kind"}) ?? $detail->{"kota_{$kind}_lainnya"},
			'provinsi' => $name('mst_provinsi', $detail->{"kode_provinsi_$kind"}) ?? $detail->{"provinsi_{$kind}_lainnya"},
			'negara' => $name('mst_negara', $detail->{"kode_negara_$kind"}),
		];
	}
}
