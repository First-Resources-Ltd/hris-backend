<?php

namespace App\Recruitment\Models;

use App\Recruitment\Enums\OfferingAction;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Table trn_offering_proposal_history in the talent_recruitment database: one action on a version. */
class TrnOfferingProposalHistoryModel extends ParentModel
{
	public $timestamps = false;

	protected $fillable = ['id_offering_proposal', 'aksi', 'kode_alasan', 'catatan', 'nik', 'created_at'];

	protected $casts = [
		'aksi' => OfferingAction::class,
		'created_at' => 'datetime:Y-m-d H:i:s',
	];

	public function __construct(array $attributes = [])
	{
		parent::__construct($attributes);
		$this->table = $this->talent_recruitment . 'trn_offering_proposal_history';
	}

	public function alasan(): BelongsTo
	{
		return $this->belongsTo(MstAlasanModel::class, 'kode_alasan', 'kode');
	}
}
