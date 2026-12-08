<?php

namespace App\Recruitment\Models;

use Illuminate\Database\Eloquent\Relations\HasMany;

/** Table mst_pertanyaan in the psikotes database: the question text or image a soal shows. */
class PertanyaanPsikotesModel extends ParentModel
{
	public function __construct(array $attributes = [])
	{
		parent::__construct($attributes);
		$this->table = $this->psikotes . 'mst_pertanyaan';
	}

	public function soalPsikotes(): HasMany
	{
		return $this->hasMany(SoalPsikotesModel::class, 'id_pertanyaan', 'id');
	}
}
