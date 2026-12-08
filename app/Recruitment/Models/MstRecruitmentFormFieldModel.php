<?php

namespace App\Recruitment\Models;

use App\Recruitment\Models\Concerns\GeneratesSequentialKode;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Table mst_recruitment_form_field in the talent_recruitment database: a field of a form section. kode_field = the answer key,
 * unique in the form. tipe = App\Recruitment\Support\RecruitmentFormCatalog::FIELD_TYPES; a choice field reads sumber_opsi or its own options.
 * binding = the system column its answer also fills (catalog); sistem = a later step needs it, so it stays active and required.
 * kode: RFF + counter.
 */
class MstRecruitmentFormFieldModel extends ParentModel
{
	use GeneratesSequentialKode;

	public const KODE_PREFIX = 'RFF';

	protected $primaryKey = 'kode';
	protected $keyType = 'string';
	public $incrementing = false;

	protected $fillable = [
		'kode', 'kode_section', 'kode_field', 'label', 'tipe', 'wajib', 'sistem', 'binding', 'sumber_opsi', 'placeholder', 'bantuan',
		'lebar', 'max_panjang', 'min_nilai', 'max_nilai', 'file_tipe', 'file_max_kb', 'tampil_jika', 'urutan', 'aktif',
		'kode_komponen_gaji', 'cnb_isian', 'cnb_berulang', 'cnb_basis_default',
		'created_by', 'updated_by',
	];

	protected $casts = [
		'wajib' => 'boolean',
		'sistem' => 'boolean',
		'max_panjang' => 'integer',
		'min_nilai' => 'float',
		'max_nilai' => 'float',
		'file_max_kb' => 'integer',
		'tampil_jika' => 'array',
		'urutan' => 'integer',
		'aktif' => 'boolean',
		'cnb_berulang' => 'boolean',
		'cnb_basis_default' => 'array',
	];

	public function __construct(array $attributes = [])
	{
		parent::__construct($attributes);
		$this->table = $this->talent_recruitment . 'mst_recruitment_form_field';
	}

	public function section(): BelongsTo
	{
		return $this->belongsTo(MstRecruitmentFormSectionModel::class, 'kode_section', 'kode');
	}

	public function options(): HasMany
	{
		return $this->hasMany(MstRecruitmentFormFieldOptionModel::class, 'kode_field', 'kode')->orderBy('urutan');
	}
}
