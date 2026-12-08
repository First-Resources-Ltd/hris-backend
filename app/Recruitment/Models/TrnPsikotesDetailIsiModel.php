<?php

namespace App\Recruitment\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Table trn_psikotes_detail_isi in the psikotes database: the value filled in for a trn_psikotes_isi answer. */
class TrnPsikotesDetailIsiModel extends ParentModel
{
	public function __construct(array $attributes = [])
	{
		parent::__construct($attributes);
		$this->table = $this->psikotes . 'trn_psikotes_detail_isi';
	}

	/** id_trn_psikotes points at trn_psikotes_isi here, not at trn_psikotes. */
	public function trnPsikotesIsi(): BelongsTo
	{
		return $this->belongsTo(TrnPsikotesIsiModel::class, 'id_trn_psikotes', 'id');
	}

	public function soalPsikotesDetail(): BelongsTo
	{
		return $this->belongsTo(SoalDetailPsikotesModel::class, 'id_soal_detail', 'id');
	}
}
