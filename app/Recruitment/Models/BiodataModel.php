<?php

namespace App\Recruitment\Models;

use Illuminate\Database\Eloquent\Relations\HasMany;

/** Table mst_biodata in the hr_master database. */
class BiodataModel extends ParentModel
{
	protected $primaryKey = 'nik';
	protected $keyType = 'string';
	public $incrementing = false;

	protected $fillable = [
		'nik', 'nama', 'tanggal_lahir', 'tempat_lahir', 'tanggal_bergabung', 'tanggal_resign',
		'jenis_kelamin', 'kode_status_pernikahan', 'kode_agama', 'kode_etnis', 'kewarganegaraan',
		'email_kantor', 'email_pribadi', 'no_telp_01', 'no_telp_02', 'alamat_ktp', 'alamat_domisili',
		'nomor_npwp', 'alamat_npwp', 'nik_superior_01', 'nik_superior_02', 'created_by', 'updated_by',
	];

	protected $casts = [
		'tanggal_lahir' => 'date',
		'tanggal_bergabung' => 'date',
		'tanggal_resign' => 'date',
	];

	public function __construct(array $attributes = [])
	{
		parent::__construct($attributes);
		$this->table = $this->hr_mst . 'mst_biodata';
	}

	public function superior01()
	{
		return $this->belongsTo(self::class, 'nik_superior_01', 'nik');
	}

	public function superior02()
	{
		return $this->belongsTo(self::class, 'nik_superior_02', 'nik');
	}

	/** Talent pool rows where this person is the blacklister. */
	public function blacklistedTalentPools(): HasMany
	{
		return $this->hasMany(TrnTalentPoolModel::class, 'blacklisted_by', 'nik');
	}
}
