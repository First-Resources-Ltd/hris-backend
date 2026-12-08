<?php

namespace App\Recruitment\Models;

use App\Recruitment\Models\Concerns\GeneratesSequentialKode;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Table mst_recruitment_form_section in the talent_recruitment database: a section of a candidate form. berulang = the candidate
 * adds rows (min_baris..max_baris), binding = the repeatable group its rows fill (family, training, ...). tampilan table = every field
 * is a row and kolom the columns (the C&B current / expected). tampil_jika = {field, operator, nilai}. kode: RFS + counter.
 */
class MstRecruitmentFormSectionModel extends ParentModel
{
	use GeneratesSequentialKode;

	public const KODE_PREFIX = 'RFS';

	protected $primaryKey = 'kode';
	protected $keyType = 'string';
	public $incrementing = false;

	protected $fillable = [
		'kode', 'kode_form', 'judul', 'deskripsi', 'urutan', 'berulang', 'min_baris', 'max_baris', 'binding', 'tampilan', 'kolom',
		'tampil_jika', 'created_by', 'updated_by',
	];

	protected $casts = [
		'urutan' => 'integer',
		'berulang' => 'boolean',
		'min_baris' => 'integer',
		'max_baris' => 'integer',
		'kolom' => 'array',
		'tampil_jika' => 'array',
	];

	public function __construct(array $attributes = [])
	{
		parent::__construct($attributes);
		$this->table = $this->talent_recruitment . 'mst_recruitment_form_section';
	}

	public function fields(): HasMany
	{
		return $this->hasMany(MstRecruitmentFormFieldModel::class, 'kode_section', 'kode')->orderBy('urutan')->orderBy('kode');
	}
}
