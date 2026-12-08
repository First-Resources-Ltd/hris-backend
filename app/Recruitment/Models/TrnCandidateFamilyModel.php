<?php

namespace App\Recruitment\Models;

use App\Recruitment\Enums\Gender;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Table trn_candidate_family in the talent_recruitment database. */
class TrnCandidateFamilyModel extends ParentModel
{
	protected $fillable = ['kode_candidate', 'nama', 'kode_hubungan', 'jenis_kelamin', 'kode_status_pernikahan', 'tanggal_lahir', 'masih_hidup', 'pekerjaan', 'created_by', 'updated_by'];

	protected $casts = [
		'jenis_kelamin' => Gender::class,
		'tanggal_lahir' => 'date:Y-m-d',
		'masih_hidup' => 'boolean',
	];

	/** mst_hubungan codes whose gender is known (ayah, suami: L; ibu, istri: P): the API sets it, whatever was sent. */
	public const GENDER_OF_RELATION = ['HB01' => 'L', 'HB02' => 'P', 'HB03' => 'L', 'HB04' => 'P'];

	/** Spouses are married (SP001 Nikah in hr_master mst_status_pernikahan): the API sets it, whatever was sent. */
	public const STATUS_OF_RELATION = ['HB03' => 'SP001', 'HB04' => 'SP001'];

	/** mst_hubungan code -> HRIS's family relation (api-hris takes only these five, each with a marital status). */
	public const HRIS_RELATION = ['HB01' => 'ayah', 'HB02' => 'ibu', 'HB03' => 'suami', 'HB04' => 'istri', 'HB05' => 'anak'];

	protected static function booted(): void
	{
		static::saving(function (self $row) {
			if ($gender = self::GENDER_OF_RELATION[$row->kode_hubungan] ?? null) $row->jenis_kelamin = $gender;
			if ($status = self::STATUS_OF_RELATION[$row->kode_hubungan] ?? null) $row->kode_status_pernikahan = $status;
		});
	}

	public function __construct(array $attributes = [])
	{
		parent::__construct($attributes);
		$this->table = $this->talent_recruitment . 'trn_candidate_family';
	}

	public function hubungan(): BelongsTo
	{
		return $this->belongsTo(MstHubunganModel::class, 'kode_hubungan', 'kode');
	}
}
