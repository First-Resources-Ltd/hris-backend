<?php

namespace App\Recruitment\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Table trn_psikotes_isi in the psikotes database: a participant's answer to a fill-in question (IST, Kraepelin). */
class TrnPsikotesIsiModel extends ParentModel
{
	public function __construct(array $attributes = [])
	{
		parent::__construct($attributes);
		$this->table = $this->psikotes . 'trn_psikotes_isi';
	}

	public function peserta(): BelongsTo
	{
		return $this->belongsTo(PesertaPsikotesModel::class, 'id_peserta', 'id');
	}

	public function soalPsikotes(): BelongsTo
	{
		return $this->belongsTo(SoalPsikotesModel::class, 'id_soal', 'id');
	}

	/** The filled-in values (trn_psikotes_detail_isi). Same name as in TrnPsikotesModel so the score code reads both alike. */
	public function trnPsikotesDetail(): HasMany
	{
		return $this->hasMany(TrnPsikotesDetailIsiModel::class, 'id_trn_psikotes', 'id');
	}
}
