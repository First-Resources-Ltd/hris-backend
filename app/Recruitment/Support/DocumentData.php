<?php

namespace App\Recruitment\Support;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/**
 * The data a candidate keeps with an uploaded document (trn_document_administration_item.data). Portal 2 reads the file in the
 * browser (OCR) and fills these fields; the candidate checks and corrects them. Kept apart from the profile: for the HRIS new
 * employee draft the document data wins (HrisTransfer). A document not listed here (Akta Lahir, Ijazah, Paklaring) is file only.
 */
class DocumentData
{
	/**
	 * Per kode_dokumen: field => [type, required]. Types: text, date, digits:<min>-<max>, gender (L/P), gpa (0-4), citizenship (WNI/WNA), and
	 * master:<table> (a kode of that hr_master table). required may be 'profile:<column>': required only when that column of
	 * the candidate's profile (trn_candidate_detail) is empty. The transcript's GPA is typed, never read (transcripts have no
	 * standard layout), and only when the profile has none. The Akta Nikah and the bank book are typed too (their layout varies).
	 */
	public const FIELDS = [
		'KTP' => [
			'nik' => ['digits:16-16', true],
			'nama' => ['text', true],
			'tempat_lahir' => ['master:mst_kota', false],
			'tanggal_lahir' => ['date', true],
			'jenis_kelamin' => ['gender', true],
			'alamat' => ['text', true],
			'kode_agama' => ['master:mst_agama', false],
			'kode_status_pernikahan' => ['master:mst_status_pernikahan', false],
			'kewarganegaraan' => ['master:mst_negara', false],
		],
		'KK' => [
			'no_kk' => ['digits:16-16', true],
		],
		// only the marriage date goes to HRIS (the spouse's name is the family row of the profile); typed, never read
		'AKTA_NIKAH' => [
			'tanggal_nikah' => ['date', true],
		],
		// WNI: the file is the KTP and the NPWP is the NIK (16 digits, NIK as NPWP since 2024); WNA: the NPWP card
		'NPWP' => [
			'warga_negara' => ['citizenship', true],
			'no_npwp' => ['digits:15-16', true],
		],
		'REKENING' => [
			'kode_bank' => ['master:mst_bank', true],
			'nomor_rekening' => ['digits:5-20', true],
			'atas_nama' => ['text', true],
		],
		'BPJS_KES' => [
			'nomor_kartu' => ['digits:13-13', true],
		],
		'BPJS_TK' => [
			'nomor_kpj' => ['digits:11-11', true],
		],
		'TRANSKRIP' => [
			'ipk' => ['gpa', 'profile:ipk'],
		],
	];

	public static function has(string $kodeDokumen): bool
	{
		return isset(self::FIELDS[$kodeDokumen]);
	}

	/**
	 * Checks $data for the document and returns it cleaned (only known fields, digits stripped of spaces and dots, empty optional
	 * fields as null), or the validation errors keyed by field.
	 *
	 * @return array{0: ?array, 1: array<string, string[]>}
	 */
	public static function validate(string $kodeDokumen, mixed $data, ?\App\Recruitment\Models\TrnCandidateModel $candidate = null): array
	{
		$fields = self::FIELDS[$kodeDokumen] ?? [];
		if (!$fields) return [null, []];
		// 'profile:<column>' = required only while the profile has no value for it
		$fields = array_map(fn($spec) => is_string($spec[1])
			? [$spec[0], blank($candidate?->detail?->{substr($spec[1], 8)})]
			: $spec, $fields);
		if ($data === null && !array_filter(array_column($fields, 1))) return [null, []];
		if (!is_array($data)) return [null, ['data' => ['The data of this document is required.']]];

		$hrMaster = resolve('db_prefix') . resolve('db_hr_master');
		$clean = [];
		$rules = [];
		foreach ($fields as $key => [$type, $required]) {
			$value = $data[$key] ?? null;
			if (is_string($value)) $value = trim($value);
			if (str_starts_with($type, 'digits:') && is_string($value)) $value = preg_replace('/[\s.\-]/', '', $value);
			if ($value === '') $value = null;
			$clean[$key] = $value;

			$rule = [$required ? 'required' : 'nullable'];
			if (str_starts_with($type, 'digits:')) {
				[$min, $max] = explode('-', substr($type, 7));
				$rule[] = 'regex:/^\d{' . $min . ',' . $max . '}$/';
			} elseif (str_starts_with($type, 'master:')) {
				$table = $hrMaster . substr($type, 7);
				$rule[] = 'string';
				$rule[] = function (string $attribute, mixed $value, \Closure $fail) use ($table) {
					if (!DB::table($table)->where('kode', $value)->exists()) $fail('Pick a value from the list.');
				};
			} else {
				$rule = [...$rule, ...match ($type) {
					'date' => ['date_format:Y-m-d', 'before_or_equal:today'],
					'gender' => [Rule::in(['L', 'P'])],
					'citizenship' => [Rule::in(['WNI', 'WNA'])],
					'gpa' => ['numeric', 'between:0,4'],
					default => ['string', 'max:255'],
				}];
			}
			$rules[$key] = $rule;
		}

		$validator = Validator::make($clean, $rules);
		// a WNI's NPWP is the NIK on the uploaded KTP
		$validator->after(function ($validator) use ($clean) {
			if (($clean['warga_negara'] ?? null) === 'WNI' && isset($clean['no_npwp']) && strlen((string) $clean['no_npwp']) !== 16) {
				$validator->errors()->add('no_npwp', 'For a WNI the NPWP is the 16-digit NIK on the KTP.');
			}
		});
		if ($validator->fails()) return [null, $validator->errors()->toArray()];
		if (isset($clean['ipk'])) $clean['ipk'] = round((float) $clean['ipk'], 2);

		return [array_filter($clean, fn($value) => $value !== null) ? $clean : null, []];
	}

	/** JSON `data` from a multipart request (Portal 2 and HRIS send it as a string), or null when absent or not JSON. */
	public static function fromRequest(mixed $raw): mixed
	{
		if (is_array($raw)) return $raw;
		if (!is_string($raw) || trim($raw) === '') return null;
		$decoded = json_decode($raw, true);

		return is_array($decoded) ? $decoded : $raw;
	}
}
