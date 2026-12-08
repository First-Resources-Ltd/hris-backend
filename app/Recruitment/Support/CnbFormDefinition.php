<?php

namespace App\Recruitment\Support;

use App\Recruitment\Enums\CandidateForm;
use App\Recruitment\Models\TrnCandidateModel;
use Illuminate\Support\Facades\DB;

/**
 * The lines of a candidate's C&B form, read from their C&B form template (the template fields bound to cnb_item.<key>). Portal 2
 * draws the form from it, HR's card groups the answers by it, and a save is checked against it (spec
 * docs/superpowers/specs/2026-11-18-cnb-form-from-template-design.md). The template is the only place the lines change.
 */
class CnbFormDefinition
{
	/** The trn_candidate_cnb_item columns each input type fills (the name of a repeatable line is nama_komponen, not a column here). */
	public const COLUMNS = [
		'amount' => ['basis', 'jumlah'],
		'ya_tidak' => ['ya_tidak'],
		'hari' => ['hari'],
		'teks' => ['keterangan'],
		'ya_tidak_teks' => ['ya_tidak', 'keterangan'],
		'ya_tidak_amount_tenor' => ['ya_tidak', 'jumlah', 'tenor_tahun'],
	];

	/** How many lines a repeatable line may have per side. */
	public const MAX_REPEAT = 7;

	/** The line the form cannot do without: completeness and the offer letter's suggested basic salary read it. */
	public const BASIC_SALARY = 'gaji_pokok';

	/** The payroll code of the basic salary (Proposal I01 feeds a {gaji_pokok} medical formula). */
	public const BASIC_SALARY_CODE = 'I01';

	/** The payroll code of Tunjangan Prestasi, the second money line of the PKWT/PKWTT letter. */
	public const PERFORMANCE_ALLOWANCE_CODE = 'I31';

	/**
	 * The candidates who lock a C&B form template line-up: in process, using this form, and either with an open offering or with the
	 * C&B form sent (submitted or confirmed: submitted_at stays set until HR rejects it). [kode_candidate, ...].
	 *
	 * @return string[]
	 */
	public static function lockedBy(string $kodeForm): array
	{
		$prefix = resolve('db_prefix') . resolve('db_talent_recruitment');

		return DB::table($prefix . 'trn_candidate_form as cf')
			->join($prefix . 'trn_candidate as c', 'c.kode', '=', 'cf.kode_candidate')
			->leftJoin($prefix . 'trn_candidate_cnb as cnb', 'cnb.kode_candidate', '=', 'c.kode')
			->where('cf.kode_form', $kodeForm)
			->where('c.status_rekrutmen', \App\Recruitment\Enums\RecruitmentStatus::InProcess->value)
			->where(fn($q) => $q->whereNotNull('cnb.submitted_at')->orWhereExists(fn($o) => $o->from($prefix . 'trn_offering as o')
				->whereColumn('o.kode_candidate', 'c.kode')->where('o.status', \App\Recruitment\Enums\OfferingStatus::Open->value)))
			->orderBy('c.kode')->distinct()->pluck('c.kode')->all();
	}

	/**
	 * After a C&B form template is saved: the saved lines of its candidates follow the template's payroll codes, and the name of a
	 * line the candidate does not name (not repeatable) follows its label. Lines removed from the template keep what they had.
	 */
	public static function syncItems(string $kodeForm): void
	{
		$prefix = resolve('db_prefix') . resolve('db_talent_recruitment');
		$fields = DB::table($prefix . 'mst_recruitment_form_section as s')
			->join($prefix . 'mst_recruitment_form_field as f', 'f.kode_section', '=', 's.kode')
			->where('s.kode_form', $kodeForm)->where('f.binding', 'like', 'cnb_item.%')
			->get(['f.binding', 'f.label', 'f.kode_komponen_gaji', 'f.cnb_berulang']);
		$forms = DB::table($prefix . 'trn_candidate_form as cf')
			->join($prefix . 'trn_candidate_cnb as cnb', 'cnb.kode_candidate', '=', 'cf.kode_candidate')
			->where('cf.kode_form', $kodeForm)->pluck('cnb.id');
		if ($forms->isEmpty()) return;

		foreach ($fields as $field) {
			$query = DB::table($prefix . 'trn_candidate_cnb_item')->whereIn('id_candidate_cnb', $forms)
				->where('kode_field', substr($field->binding, strlen('cnb_item.')));
			$query->update([
				'kode_komponen_gaji' => $field->kode_komponen_gaji,
				...($field->cnb_berulang ? [] : ['nama_komponen' => $field->label]),
			]);
		}
	}

	/**
	 * [kode_field => line] in form order: kode_field, label, seksi (section code), seksi_judul, cnb_isian, kolom, berulang,
	 * maks_baris, basis_default, wajib, kode_komponen_gaji. Empty when the candidate's process has no C&B form.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public static function lines(TrnCandidateModel $candidate): array
	{
		$kodeForm = $candidate->forms()->where('jenis_form', CandidateForm::CnbForm->value)->value('kode_form');
		if (!$kodeForm) return [];

		$prefix = resolve('db_prefix') . resolve('db_talent_recruitment');
		$rows = DB::table($prefix . 'mst_recruitment_form_section as s')
			->join($prefix . 'mst_recruitment_form_field as f', 'f.kode_section', '=', 's.kode')
			->where('s.kode_form', $kodeForm)
			->where('f.aktif', 1)
			->where('f.binding', 'like', 'cnb_item.%')
			->orderBy('s.urutan')->orderBy('f.urutan')
			->get(['s.kode as seksi', 's.judul as seksi_judul', 's.urutan as seksi_urutan', 'f.binding', 'f.label', 'f.wajib', 'f.kode_komponen_gaji', 'f.cnb_isian', 'f.cnb_berulang', 'f.cnb_basis_default']);

		$lines = [];
		foreach ($rows as $row) {
			$key = substr($row->binding, strlen('cnb_item.'));
			$isian = $row->cnb_isian ?: 'amount';
			$berulang = (bool) $row->cnb_berulang;
			$lines[$key] = [
				'kode_field' => $key,
				'label' => $row->label,
				'seksi' => $row->seksi,
				'seksi_judul' => $row->seksi_judul,
				'seksi_urutan' => (int) $row->seksi_urutan,
				'cnb_isian' => $isian,
				'kolom' => self::COLUMNS[$isian] ?? self::COLUMNS['amount'],
				'berulang' => $berulang,
				'maks_baris' => $berulang ? self::MAX_REPEAT : 1,
				'basis_default' => $row->cnb_basis_default ? json_decode($row->cnb_basis_default, true) : null,
				'wajib' => (bool) $row->wajib || $key === self::BASIC_SALARY,
				'kode_komponen_gaji' => $row->kode_komponen_gaji,
			];
		}

		return $lines;
	}

	/** kode_field of a line payroll added from a salary component: "#" + the payroll code (the C&B proposal corrections use the same). */
	public const COMPONENT_PREFIX = '#';

	/**
	 * The Other line of each section (UAT 2026-12-03): payroll may always add named lines there, up to MAX_REPEAT, whether or not the
	 * template has the line. kode_field => [where (the section it goes to), label, input, basis]. B (take home pay) has no template
	 * line of its own, so its Other line is new: monthly and always nett.
	 */
	public const OTHER_LINES = [
		'tunjangan_lainnya' => ['where' => 'monthly', 'label' => 'Tunjangan Lainnya', 'isian' => 'amount', 'basis' => 'gross'],
		'thp_lainnya' => ['where' => 'thp', 'label' => 'Take Home Pay Lainnya (Nett)', 'isian' => 'amount', 'basis' => 'nett'],
		'tunjangan_tahunan_lainnya' => ['where' => 'annual', 'label' => 'Tunjangan Tahunan Lainnya', 'isian' => 'amount', 'basis' => 'gross'],
		'benefit_lainnya' => ['where' => 'benefit', 'label' => 'Benefit Lainnya', 'isian' => 'teks', 'basis' => null],
	];

	/** Benefit lines that tell which section is the benefit one (D). */
	private const BENEFIT_ANCHORS = ['benefit_lainnya', 'bpjs_kesehatan', 'bpjs_ketenagakerjaan', 'asuransi', 'hari_cuti', 'medical_rawat_jalan'];

	/**
	 * The template lines plus the lines payroll added (Other lines the template lacks, salary component lines) that the form holds,
	 * each in its section: what the screens draw, the C&B proposal reads and corrections may name. $kodeFields: the kode_field of
	 * the form's items (read from the form when null).
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public static function forForm(TrnCandidateModel $candidate, ?array $kodeFields = null): array
	{
		$lines = self::lines($candidate);
		if (!$lines) return [];
		$kodeFields ??= $candidate->cnb?->items()->pluck('kode_field')->all() ?? [];
		$held = array_flip($kodeFields);
		$codes = [];
		foreach (array_keys($held) as $field) {
			if (str_starts_with($field, self::COMPONENT_PREFIX)) $codes[] = substr($field, strlen(self::COMPONENT_PREFIX));
		}
		$extra = array_filter(self::payrollLines($candidate, $lines, $codes), fn(array $line): bool => isset($held[$line['kode_field']]));

		return self::merge($lines, $extra);
	}

	/**
	 * Every line payroll may add (UAT 2026-12-03), [kode_field => line] shaped like lines() with `tambahan` = lainnya / komponen:
	 * the Other line of each section the template lacks (OTHER_LINES), and the salary component lines (componentLines(), limited
	 * to $codes when given).
	 *
	 * @param array<string, array<string, mixed>> $lines lines() of the candidate
	 * @return array<string, array<string, mixed>>
	 */
	public static function payrollLines(TrnCandidateModel $candidate, array $lines, ?array $codes = null): array
	{
		$sections = self::sectionsOf($candidate, $lines);
		$result = [];
		foreach (self::OTHER_LINES as $key => $other) {
			$home = $sections[$other['where']] ?? null;
			if (isset($lines[$key]) || !$home) continue;
			$result[$key] = [
				'kode_field' => $key,
				'label' => $other['label'],
				...$home,
				'cnb_isian' => $other['isian'],
				'kolom' => self::COLUMNS[$other['isian']],
				'berulang' => true,
				'maks_baris' => self::MAX_REPEAT,
				'basis_default' => $other['basis'] ? array_fill(0, self::MAX_REPEAT, ['current' => $other['basis'], 'expected' => $other['basis']]) : null,
				'wajib' => false,
				'kode_komponen_gaji' => null,
				'tambahan' => 'lainnya',
				// B: monthly income paid nett (the C&B proposal's Cash Monthly Nett)
				'bulanan_nett' => $other['where'] === 'thp',
			];
		}

		return $result + ($codes === [] ? [] : self::componentLines($lines, $codes, $sections));
	}

	/**
	 * The sections payroll's lines go to: monthly (the basic salary's), thp (the one holding cnb.thp), annual (THR's), benefit.
	 * [where => [seksi, seksi_judul, seksi_urutan]].
	 */
	private static function sectionsOf(TrnCandidateModel $candidate, array $lines): array
	{
		$of = fn(?array $line): ?array => $line ? ['seksi' => $line['seksi'], 'seksi_judul' => $line['seksi_judul'], 'seksi_urutan' => $line['seksi_urutan']] : null;
		$benefit = null;
		foreach (self::BENEFIT_ANCHORS as $key) {
			if ($benefit = $of($lines[$key] ?? null)) break;
		}
		$thp = null;
		$kodeForm = $candidate->forms()->where('jenis_form', CandidateForm::CnbForm->value)->value('kode_form');
		if ($kodeForm) {
			$prefix = resolve('db_prefix') . resolve('db_talent_recruitment');
			$row = DB::table($prefix . 'mst_recruitment_form_section as s')
				->join($prefix . 'mst_recruitment_form_field as f', 'f.kode_section', '=', 's.kode')
				->where('s.kode_form', $kodeForm)->where('f.binding', 'cnb.thp')
				->first(['s.kode as seksi', 's.judul as seksi_judul', 's.urutan as seksi_urutan']);
			if ($row) $thp = ['seksi' => $row->seksi, 'seksi_judul' => $row->seksi_judul, 'seksi_urutan' => (int) $row->seksi_urutan];
		}

		return array_filter([
			'monthly' => $of($lines[self::BASIC_SALARY] ?? null),
			'thp' => $thp,
			'annual' => $of($lines['thr'] ?? null),
			'benefit' => $benefit,
		]);
	}

	/** $lines and $extra in section order, the template's lines first in each section. */
	public static function merge(array $lines, array $extra): array
	{
		$all = [];
		$i = 0;
		foreach ($lines as $key => $line) $all[] = [$line['seksi_urutan'] ?? 0, 0, $i++, $key, $line];
		foreach ($extra as $key => $line) if (!isset($lines[$key])) $all[] = [$line['seksi_urutan'] ?? 0, 1, $i++, $key, $line];
		usort($all, fn(array $a, array $b): int => [$a[0], $a[1], $a[2]] <=> [$b[0], $b[1], $b[2]]);

		return array_column(array_map(fn(array $x) => [$x[3], $x[4]], $all), 1, 0);
	}

	/**
	 * The lines payroll may add from a salary component (UAT 2026-12-03), shaped like lines(): kode_field "#<kode>", the component's
	 * name, amount input, not repeatable, `tambahan` komponen. By kategori_cnb: gross (or empty) to the basic salary's section (A), net to
	 * the take home pay section (B, nett), annual to THR's (C), deductions too; codes the template already has a line for are left out (payroll fills
	 * that line). $codes limits it to those codes; $sections is sectionsOf(). [kode_field => line].
	 *
	 * @param array<string, array<string, mixed>> $lines lines() of the candidate
	 * @return array<string, array<string, mixed>>
	 */
	private static function componentLines(array $lines, ?array $codes, array $sections): array
	{
		$onTemplate = array_filter(array_column($lines, 'kode_komponen_gaji'));

		$result = [];
		foreach (PayrollRates::cnbFormComponents($codes) as $kode => $component) {
			$home = $sections[match ($component['kategori']) { 'annual' => 'annual', 'net' => 'thp', default => 'monthly' }] ?? null;
			if (!$home || in_array($kode, $onTemplate, true)) continue;
			$basis = $component['kategori'] === 'net' ? 'nett' : 'gross';
			$result[self::COMPONENT_PREFIX . $kode] = [
				'kode_field' => self::COMPONENT_PREFIX . $kode,
				'label' => $component['nama'],
				'seksi' => $home['seksi'],
				'seksi_judul' => $home['seksi_judul'],
				'seksi_urutan' => $home['seksi_urutan'],
				'cnb_isian' => 'amount',
				'kolom' => self::COLUMNS['amount'],
				'berulang' => false,
				'maks_baris' => 1,
				'basis_default' => [['current' => $basis, 'expected' => $basis]],
				'wajib' => false,
				'kode_komponen_gaji' => $kode,
				'tambahan' => 'komponen',
				'bulanan_nett' => $component['kategori'] === 'net',
			];
		}

		return $result;
	}
}
