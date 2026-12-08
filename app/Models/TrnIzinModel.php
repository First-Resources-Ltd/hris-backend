<?php

namespace App\Models;

use App\Models\Concerns\HasPendingSuperiorStage;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TrnIzinModel extends ParentModel
{
    use HasPendingSuperiorStage;

    public function __construct()
    {
        parent::__construct();
		$this->table = $this->ess_trn.'trn_izin';
    }

    public function izin_detail(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany('App\Models\TrnIzinDetailModel', 'id_header', 'id');
    }

    public function izin_image(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany('App\Models\TrnIzinImageModel', 'id_trn_izin', 'id');
    }

    public function biodata(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo('App\Models\BiodataModel', 'nik', 'nik');
    }

	public function rejecter(): BelongsTo
	{
		return $this->belongsTo(BiodataModel::class, 'rejected_by', 'nik');
	}

	public function canceler(): BelongsTo
	{
		return $this->belongsTo(BiodataModel::class, 'canceled_by', 'nik');
	}

	public function approver(): BelongsTo
	{
		return $this->belongsTo(BiodataModel::class, 'approved_by', 'nik');
	}
}
