<?php

namespace App\Recruitment\Models;

use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;

/**
 * Table mst_mcu_template in the talent_recruitment database: the examinations the MCU letter lists. Assigned like the interview
 * template: to PTKs and recruiters (one template each, mst_mcu_template_ptk / _recruiter), one template is the default. A
 * letter lists the template of the PTK, else of the PTK's recruiter, else the default (forTalentRequest), read when it is
 * generated.
 */
class MstMcuTemplateModel extends ParentModel
{
	protected $fillable = ['nama', 'is_default', 'created_by', 'updated_by'];

	protected $casts = [
		'is_default' => 'boolean',
	];

	public function __construct(array $attributes = [])
	{
		parent::__construct($attributes);
		$this->table = $this->talent_recruitment . 'mst_mcu_template';
	}

	/** The examinations in order. */
	public function items(): HasMany
	{
		return $this->hasMany(MstMcuTemplateItemModel::class, 'id_template', 'id')->orderBy('urutan');
	}

	/** Replaces the examinations, in this order: [{nama, usia_di_atas?}]. */
	public function syncItems(array $items): void
	{
		$this->items()->delete();
		$this->items()->createMany(array_map(fn($item, $i) => [
			'urutan' => $i + 1,
			'nama' => trim($item['nama']),
			'usia_di_atas' => $item['usia_di_atas'] ?? null,
		], array_values($items), array_keys(array_values($items))));
	}

	/** PTK kodes this template is assigned to. */
	public function ptkKodes(): array
	{
		return DB::table($this->talent_recruitment . 'mst_mcu_template_ptk')->where('id_template', $this->id)
			->orderBy('kode_talent_request')->pluck('kode_talent_request')->all();
	}

	/** Recruiter NIKs this template is assigned to. */
	public function recruiterNiks(): array
	{
		return DB::table($this->talent_recruitment . 'mst_mcu_template_recruiter')->where('id_template', $this->id)
			->orderBy('nik')->pluck('nik')->all();
	}

	/** Replaces the PTKs or recruiters of this template; one assigned to another template moves here. */
	public function syncAssignments(string $kind, array $keys): void
	{
		[$table, $column] = $kind === 'ptk'
			? [$this->talent_recruitment . 'mst_mcu_template_ptk', 'kode_talent_request']
			: [$this->talent_recruitment . 'mst_mcu_template_recruiter', 'nik'];
		$keys = array_values(array_unique($keys));
		DB::table($table)->where('id_template', $this->id)->delete();
		DB::table($table)->whereIn($column, $keys)->delete();
		DB::table($table)->insert(array_map(fn($key) => [$column => $key, 'id_template' => $this->id], $keys));
	}

	/** Makes this the only default template. */
	public function makeDefault(): void
	{
		self::where('is_default', true)->where('id', '!=', $this->id)->update(['is_default' => false]);
	}

	/** The template of the PTK, else of the PTK's recruiter, else the default template, else null. */
	public static function forTalentRequest(?string $kode): ?self
	{
		$prefix = (new self)->talent_recruitment;
		$id = $kode ? DB::table($prefix . 'mst_mcu_template_ptk')->where('kode_talent_request', $kode)->value('id_template') : null;
		$recruiter = $kode && !$id ? TrnJobVacancyModel::where('kode_talent_request', $kode)->value('nik_recruiter') : null;
		$id ??= $recruiter ? DB::table($prefix . 'mst_mcu_template_recruiter')->where('nik', $recruiter)->value('id_template') : null;

		return ($id ? self::find($id) : null) ?? self::where('is_default', true)->first();
	}
}
