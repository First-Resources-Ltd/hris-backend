<?php

namespace App\Recruitment\Models;

use App\Recruitment\Models\Concerns\GeneratesSequentialKode;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Table mst_recruitment_form_template in the talent_recruitment database: a set of candidate forms (mst_recruitment_form). A
 * recruitment template picks one (mst_recruitment_template.kode_form_template) and its steps use that set's forms. One template is
 * the default, preselected for new recruitment templates. kode: RFT + counter. Frozen once a candidate got one of its forms (HR
 * picked them): its forms' content can no longer change (duplicate it instead).
 */
class MstRecruitmentFormTemplateModel extends ParentModel
{
	use GeneratesSequentialKode;

	public const KODE_PREFIX = 'RFT';

	protected $primaryKey = 'kode';
	protected $keyType = 'string';
	public $incrementing = false;

	protected $fillable = ['kode', 'nama', 'deskripsi', 'is_default', 'aktif', 'created_by', 'updated_by'];

	protected $casts = [
		'is_default' => 'boolean',
		'aktif' => 'boolean',
	];

	public function __construct(array $attributes = [])
	{
		parent::__construct($attributes);
		$this->table = $this->talent_recruitment . 'mst_recruitment_form_template';
	}

	public function forms(): HasMany
	{
		return $this->hasMany(MstRecruitmentFormModel::class, 'kode_form_template', 'kode')->orderBy('urutan')->orderBy('kode');
	}

	public function recruitmentTemplates(): HasMany
	{
		return $this->hasMany(MstRecruitmentTemplateModel::class, 'kode_form_template', 'kode');
	}

	/** Frozen: a candidate's process holds one of its forms (their answers follow its fields). */
	public function isUsed(): bool
	{
		return TrnCandidateFormModel::whereIn('kode_form', $this->forms()->select('kode'))->exists();
	}

	public static function default(): ?self
	{
		return self::where('is_default', true)->where('aktif', true)->first();
	}
}
