<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TrnDinasModel extends ParentModel
{
    protected $primaryKey = 'id';
    public $incrementing = false;
    protected $keyType = 'string';

    public function __construct()
    {
        parent::__construct();
		$this->table = $this->ess_trn.'trn_dinas';
    }

    /** Legacy dinas still waiting on the superior (the create endpoints are closed, old rows may remain). */
    public function scopePendingSuperior(\Illuminate\Database\Eloquent\Builder $query): \Illuminate\Database\Eloquent\Builder
    {
        return $query->whereNull('approved_at')->whereNull('rejected_at')->whereNull('canceled_at');
    }

    public function activity(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo('App\Models\ActivityModel', 'kode_activity', 'kode');
    }

    public function transport(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany('App\Models\TrnTransportModel', 'id_dinas', 'id');
    }

    public function akomodasi(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany('App\Models\TrnAkomodasiModel', 'id_dinas', 'id');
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
