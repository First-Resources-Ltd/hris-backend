<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Table trn_talent_request_approver in the talent_recruitment database: the people who may approve or cancel a PTK.
 * One row per person, written when the PTK is created (snapshot). approved_at stays empty until that person approves.
 */
class TrnTalentRequestApproverModel extends ParentModel
{
    protected $fillable = [
        'kode_talent_request', 'nik', 'id_struktur_organisasi_detail', 'approved_at', 'created_by', 'updated_by',
    ];

    protected $casts = [
        'approved_at' => 'datetime',
    ];

    public function __construct(array $attributes = [])
    {
        parent::__construct($attributes);
        $this->table = $this->talent_recruitment . "trn_talent_request_approver";
    }

    public function talent_request(): BelongsTo
    {
        return $this->belongsTo(TrnTalentRequestModel::class, 'kode_talent_request', 'kode');
    }

    public function biodata(): BelongsTo
    {
        return $this->belongsTo(BiodataModel::class, 'nik', 'nik');
    }

    public function struktur_organisasi_detail(): BelongsTo
    {
        return $this->belongsTo(StrukturOrganisasiDetailModel::class, 'id_struktur_organisasi_detail', 'id');
    }
}
