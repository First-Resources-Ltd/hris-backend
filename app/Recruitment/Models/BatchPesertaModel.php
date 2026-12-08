<?php

namespace App\Recruitment\Models;

use Illuminate\Database\Eloquent\Relations\HasMany;

/** Table mst_batch_peserta in the psikotes database: a test session, with the tests (is_*) its participants take. */
class BatchPesertaModel extends ParentModel
{
	protected $fillable = [
		'nama', 'deskripsi', 'is_cfit', 'is_papi', 'is_kraeplin', 'is_ist_ra', 'is_ist_zr', 'tanggal_awal', 'tanggal_akhir'
	];

	protected $casts = [
		"is_cfit" => "string",
		"is_papi" => "string",
		"is_kraeplin" => "string",
		"is_ist_zr" => "string",
		"is_ist_ra" => "string"
	];

	public function __construct(array $attributes = [])
	{
		parent::__construct($attributes);
		$this->table = $this->psikotes . 'mst_batch_peserta';
	}

	public function peserta(): HasMany
	{
		return $this->hasMany(PesertaPsikotesModel::class, 'id_batch_peserta', 'id');
	}
}
