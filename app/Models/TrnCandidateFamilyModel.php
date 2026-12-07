<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

// Read-only here: recruitment owns the talent_recruitment tables.
class TrnCandidateFamilyModel extends ParentModel
{
    public $timestamps = false;

    public function __construct()
    {
        parent::__construct();
        $this->table = $this->talent_recruitment.'trn_candidate_family';
    }

    public function hubungan(): BelongsTo
    {
        return $this->belongsTo(MstHubunganModel::class, 'kode_hubungan', 'kode');
    }
}
