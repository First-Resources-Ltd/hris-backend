<?php

namespace App\Recruitment\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Table mst_soal_detail in the psikotes database: one option of a soal, with its kunci_jawaban. */
class SoalDetailPsikotesModel extends ParentModel
{
	public function __construct(array $attributes = [])
	{
		parent::__construct($attributes);
		$this->table = $this->psikotes . 'mst_soal_detail';
	}

	public function soalPsikotes(): BelongsTo
	{
		return $this->belongsTo(SoalPsikotesModel::class, 'id_soal', 'id');
	}

	public function opsi(): BelongsTo
	{
		return $this->belongsTo(OpsiPsikotesModel::class, 'id_opsi', 'id');
	}
}
