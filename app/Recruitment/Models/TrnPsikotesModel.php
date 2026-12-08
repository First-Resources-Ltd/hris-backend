<?php

namespace App\Recruitment\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Table trn_psikotes in the psikotes database: a participant's answer to a choice question (options picked in trn_psikotes_detail). */
class TrnPsikotesModel extends ParentModel
{
	public function __construct(array $attributes = [])
	{
		parent::__construct($attributes);
		$this->table = $this->psikotes . 'trn_psikotes';
	}

	public function peserta(): BelongsTo
	{
		return $this->belongsTo(PesertaPsikotesModel::class, 'id_peserta', 'id');
	}

	public function soalPsikotes(): BelongsTo
	{
		return $this->belongsTo(SoalPsikotesModel::class, 'id_soal', 'id');
	}

	public function trnPsikotesDetail(): HasMany
	{
		return $this->hasMany(TrnPsikotesDetailModel::class, 'id_trn_psikotes', 'id');
	}
}
