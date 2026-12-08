<?php

namespace App\Recruitment\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Table mst_soal in the psikotes database: a question of one test (kode_test), with its options in mst_soal_detail. */
class SoalPsikotesModel extends ParentModel
{
	public function __construct(array $attributes = [])
	{
		parent::__construct($attributes);
		$this->table = $this->psikotes . 'mst_soal';
	}

	public function testType(): BelongsTo
	{
		return $this->belongsTo(TestTypePsikotesModel::class, 'kode_test', 'kode_test');
	}

	public function pertanyaanPsikotes(): BelongsTo
	{
		return $this->belongsTo(PertanyaanPsikotesModel::class, 'id_pertanyaan', 'id');
	}

	public function soalPsikotesDetail(): HasMany
	{
		return $this->hasMany(SoalDetailPsikotesModel::class, 'id_soal', 'id');
	}
}
