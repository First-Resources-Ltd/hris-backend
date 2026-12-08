<?php

namespace App\Recruitment\Models;

use App\Recruitment\Enums\InterviewRecommendation;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Facades\DB;

/**
 * Table mst_interview_template in the talent_recruitment database: the criteria an interviewer scores and the rules they are
 * scored with (scale, scoring guide, recommendation thresholds, minimum note length, a weight per criterion). It is assigned
 * to PTKs and recruiters (one template each, mst_interview_template_ptk / _recruiter); one template is the default. An
 * interviewer gets the template of the PTK, else of the PTK's recruiter, else the default (forTalentRequest), and keeps a copy
 * of its rules and weights.
 */
class MstInterviewTemplateModel extends ParentModel
{
	/** The rules an interviewer copies when added (trn_interview_interviewer.aturan). */
	public const RULES = ['batas_lanjut', 'batas_pertimbangkan', 'min_karakter_catatan', 'panduan_skor'];

	protected $fillable = [
		'nama', 'is_default', 'skor_min', 'skor_max', 'panduan_skor', 'batas_lanjut', 'batas_pertimbangkan', 'min_karakter_catatan',
		'created_by', 'updated_by',
	];

	protected $casts = [
		'is_default' => 'boolean',
		'skor_min' => 'integer',
		'skor_max' => 'integer',
		'panduan_skor' => 'array',
		'batas_lanjut' => 'float',
		'batas_pertimbangkan' => 'float',
		'min_karakter_catatan' => 'integer',
	];

	public function __construct(array $attributes = [])
	{
		parent::__construct($attributes);
		$this->table = $this->talent_recruitment . 'mst_interview_template';
	}

	/** The criteria in order, with urutan and bobot. */
	public function kriteria(): BelongsToMany
	{
		return $this->belongsToMany(
			MstInterviewKriteriaModel::class,
			$this->talent_recruitment . 'mst_interview_template_kriteria',
			'id_template',
			'id_kriteria'
		)->withPivot('urutan', 'bobot')->orderByPivot('urutan');
	}

	/** Replaces the criteria, in this order: [{id, bobot?}] (a bare id = no weight). */
	public function syncKriteria(array $kriteria): void
	{
		$table = $this->talent_recruitment . 'mst_interview_template_kriteria';
		DB::table($table)->where('id_template', $this->id)->delete();
		DB::table($table)->insert(array_map(fn($row, $i) => [
			'id_template' => $this->id,
			'id_kriteria' => is_array($row) ? $row['id'] : $row,
			'urutan' => $i + 1,
			'bobot' => is_array($row) ? ($row['bobot'] ?? null) : null,
		], array_values($kriteria), array_keys(array_values($kriteria))));
	}

	/** PTK kodes this template is assigned to. */
	public function ptkKodes(): array
	{
		return DB::table($this->talent_recruitment . 'mst_interview_template_ptk')->where('id_template', $this->id)
			->orderBy('kode_talent_request')->pluck('kode_talent_request')->all();
	}

	/** Recruiter NIKs this template is assigned to. */
	public function recruiterNiks(): array
	{
		return DB::table($this->talent_recruitment . 'mst_interview_template_recruiter')->where('id_template', $this->id)
			->orderBy('nik')->pluck('nik')->all();
	}

	/** Replaces the PTKs or recruiters of this template; one assigned to another template moves here. */
	public function syncAssignments(string $kind, array $keys): void
	{
		[$table, $column] = $kind === 'ptk'
			? [$this->talent_recruitment . 'mst_interview_template_ptk', 'kode_talent_request']
			: [$this->talent_recruitment . 'mst_interview_template_recruiter', 'nik'];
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
		$id = $kode ? DB::table($prefix . 'mst_interview_template_ptk')->where('kode_talent_request', $kode)->value('id_template') : null;
		$recruiter = $kode && !$id ? TrnJobVacancyModel::where('kode_talent_request', $kode)->value('nik_recruiter') : null;
		$id ??= $recruiter ? DB::table($prefix . 'mst_interview_template_recruiter')->where('nik', $recruiter)->value('id_template') : null;

		return ($id ? self::find($id) : null) ?? self::where('is_default', true)->first();
	}

	/** The active criteria an interviewer is pre-filled with, in order: [id => bobot]. */
	public function activeKriteria(): array
	{
		return $this->kriteria()->where('aktif', true)->get()
			->mapWithKeys(fn($kriteria) => [$kriteria->id => $kriteria->pivot->bobot === null ? null : (float) $kriteria->pivot->bobot])
			->all();
	}

	/** The rules an interviewer copies when added. */
	public function rules(): array
	{
		return array_intersect_key($this->only(self::RULES), array_flip(self::RULES));
	}

	/**
	 * The recommendation the rules give for this average: above batas_lanjut = lanjut, above batas_pertimbangkan = pertimbangkan,
	 * else tidak_lanjut. Null without an average or without thresholds.
	 */
	public static function recommendationFor(?float $average, array $rules): ?InterviewRecommendation
	{
		$lanjut = $rules['batas_lanjut'] ?? null;
		$pertimbangkan = $rules['batas_pertimbangkan'] ?? null;
		if ($average === null || ($lanjut === null && $pertimbangkan === null)) return null;
		if ($lanjut !== null && $average > $lanjut) return InterviewRecommendation::Lanjut;
		if ($pertimbangkan !== null && $average > $pertimbangkan) return InterviewRecommendation::Pertimbangkan;

		return InterviewRecommendation::TidakLanjut;
	}
}
