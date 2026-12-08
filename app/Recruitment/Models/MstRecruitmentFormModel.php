<?php

namespace App\Recruitment\Models;

use App\Recruitment\Enums\CandidateForm;
use App\Recruitment\Models\Concerns\GeneratesSequentialKode;
use App\Recruitment\Support\RecruitmentFormCatalog;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Table mst_recruitment_form in the talent_recruitment database: one candidate form of a form template, built from sections and
 * fields. jenis_form = which kind it is (App\Recruitment\Enums\CandidateForm: where its bound answers go and how its status is read), one form
 * per kind in a template; NULL = a custom form whose answers are only stored. kode: RFM + counter.
 */
class MstRecruitmentFormModel extends ParentModel
{
	use GeneratesSequentialKode;

	public const KODE_PREFIX = 'RFM';

	protected $primaryKey = 'kode';
	protected $keyType = 'string';
	public $incrementing = false;

	protected $fillable = [
		'kode', 'kode_form_template', 'nama', 'deskripsi', 'jenis_form', 'diisi_di', 'tahapan_diizinkan', 'urutan', 'aktif',
		'created_by', 'updated_by',
	];

	protected $casts = [
		'jenis_form' => CandidateForm::class,
		'tahapan_diizinkan' => 'array',
		'urutan' => 'integer',
		'aktif' => 'boolean',
	];

	public function __construct(array $attributes = [])
	{
		parent::__construct($attributes);
		$this->table = $this->talent_recruitment . 'mst_recruitment_form';
	}

	public function template(): BelongsTo
	{
		return $this->belongsTo(MstRecruitmentFormTemplateModel::class, 'kode_form_template', 'kode');
	}

	public function sections(): HasMany
	{
		return $this->hasMany(MstRecruitmentFormSectionModel::class, 'kode_form', 'kode')->orderBy('urutan')->orderBy('kode');
	}

	/** Whether the form may sit on that step (tahapan_diizinkan NULL = any). */
	public function allowedOn(string $tahapan): bool
	{
		return $this->tahapan_diizinkan === null || in_array($tahapan, $this->tahapan_diizinkan, true);
	}

	/**
	 * Replaces the sections, fields and options. $sections is validated by RecruitmentFormRequest. Call inside a transaction, only
	 * while the template is not frozen (no answers point at the old rows then).
	 */
	public function syncSections(array $sections, ?string $nik): void
	{
		$this->sections()->delete();
		$audit = ['created_by' => $nik, 'updated_by' => $nik];

		foreach (array_values($sections) as $s => $row) {
			$section = MstRecruitmentFormSectionModel::createWithKode([
				'kode_form' => $this->kode,
				'judul' => $row['judul'],
				'deskripsi' => $row['deskripsi'] ?? null,
				'urutan' => $s + 1,
				'berulang' => (bool) ($row['berulang'] ?? false),
				'min_baris' => !empty($row['berulang']) ? ($row['min_baris'] ?? 0) : null,
				'max_baris' => !empty($row['berulang']) ? ($row['max_baris'] ?? null) : null,
				'binding' => $row['binding'] ?? null,
				'tampilan' => $row['tampilan'] ?? 'fields',
				'kolom' => ($row['tampilan'] ?? 'fields') === 'table' ? ($row['kolom'] ?? null) : null,
				'tampil_jika' => $row['tampil_jika'] ?? null,
				...$audit,
			]);
			foreach (array_values($row['fields'] ?? []) as $f => $input) {
				$field = MstRecruitmentFormFieldModel::createWithKode([
					'kode_section' => $section->kode,
					'kode_field' => $input['kode_field'],
					'label' => $input['label'],
					'tipe' => $input['tipe'],
					'wajib' => (bool) ($input['wajib'] ?? false),
					'sistem' => (bool) ($input['sistem'] ?? false),
					'binding' => $input['binding'] ?? null,
					'sumber_opsi' => in_array($input['tipe'], RecruitmentFormCatalog::CHOICE_TYPES, true) ? ($input['sumber_opsi'] ?? null) : null,
					'placeholder' => $input['placeholder'] ?? null,
					'bantuan' => $input['bantuan'] ?? null,
					'lebar' => $input['lebar'] ?? 'full',
					'max_panjang' => $input['max_panjang'] ?? null,
					'min_nilai' => $input['min_nilai'] ?? null,
					'max_nilai' => $input['max_nilai'] ?? null,
					'file_tipe' => $input['tipe'] === 'file' ? ($input['file_tipe'] ?? null) : null,
					'file_max_kb' => $input['tipe'] === 'file' ? ($input['file_max_kb'] ?? null) : null,
					'tampil_jika' => $input['tampil_jika'] ?? null,
					'urutan' => $f + 1,
					'aktif' => (bool) ($input['aktif'] ?? true),
					// a C&B form line (cnb_item.<key>): payroll component, input type, repeatable, nett/gross hint
					...(str_starts_with((string) ($input['binding'] ?? ''), 'cnb_item.') ? [
						'kode_komponen_gaji' => ($input['kode_komponen_gaji'] ?? '') !== '' ? $input['kode_komponen_gaji'] : null,
						'cnb_isian' => $input['cnb_isian'] ?? 'amount',
						'cnb_berulang' => (bool) ($input['cnb_berulang'] ?? false),
						'cnb_basis_default' => $input['cnb_basis_default'] ?? null,
					] : []),
					...$audit,
				]);
				if (!in_array($input['tipe'], RecruitmentFormCatalog::CHOICE_TYPES, true) || !empty($input['sumber_opsi'])) continue;
				foreach (array_values($input['options'] ?? []) as $o => $option) {
					MstRecruitmentFormFieldOptionModel::createWithKode([
						'kode_field' => $field->kode, 'nilai' => $option['nilai'], 'label' => $option['label'], 'urutan' => $o + 1, ...$audit,
					]);
				}
			}
		}
	}

	/** The definition as the builder and the portal read it. */
	public function definition(): array
	{
		$sections = $this->sections()->with('fields.options')->get();

		return [
			'kode' => $this->kode,
			'kode_form_template' => $this->kode_form_template,
			'nama' => $this->nama,
			'deskripsi' => $this->deskripsi,
			'jenis_form' => $this->jenis_form,
			'jenis_form_nama' => RecruitmentFormCatalog::kindLabel($this->jenis_form?->value),
			'diisi_di' => $this->diisi_di,
			'tahapan_diizinkan' => $this->tahapan_diizinkan,
			'urutan' => $this->urutan,
			'aktif' => $this->aktif,
			'sections' => $sections->map(fn($section) => [
				'kode' => $section->kode,
				'judul' => $section->judul,
				'deskripsi' => $section->deskripsi,
				'berulang' => $section->berulang,
				'min_baris' => $section->min_baris,
				'max_baris' => $section->max_baris,
				'binding' => $section->binding,
				'tampilan' => $section->tampilan,
				'kolom' => $section->kolom,
				'tampil_jika' => $section->tampil_jika,
				'fields' => $section->fields->map(fn($field) => [
					...$field->only([
						'kode', 'kode_field', 'label', 'tipe', 'wajib', 'sistem', 'binding', 'sumber_opsi', 'placeholder', 'bantuan', 'lebar',
						'max_panjang', 'min_nilai', 'max_nilai', 'file_tipe', 'file_max_kb', 'tampil_jika', 'aktif',
						'kode_komponen_gaji', 'cnb_isian', 'cnb_berulang', 'cnb_basis_default',
					]),
					'options' => $field->options->map(fn($option) => $option->only(['nilai', 'label']))->values(),
				])->values(),
			])->values(),
		];
	}

	/** Short row for lists: counts instead of the content. */
	public function summary(): array
	{
		$sections = $this->sections()->withCount('fields')->get();

		return [
			'kode' => $this->kode,
			'nama' => $this->nama,
			'deskripsi' => $this->deskripsi,
			'jenis_form' => $this->jenis_form,
			'jenis_form_nama' => RecruitmentFormCatalog::kindLabel($this->jenis_form?->value),
			'diisi_di' => $this->diisi_di,
			'tahapan_diizinkan' => $this->tahapan_diizinkan,
			'urutan' => $this->urutan,
			'aktif' => $this->aktif,
			'jumlah_section' => $sections->count(),
			'jumlah_field' => (int) $sections->sum('fields_count'),
		];
	}
}
