<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

// Read-only here: recruitment owns the talent_recruitment tables. Used by the candidate dinas trip.
class TrnCandidateModel extends ParentModel
{
    protected $primaryKey = 'kode';

    protected $keyType = 'string';

    public $incrementing = false;

    public $timestamps = false;

    public function __construct()
    {
        parent::__construct();
        $this->table = $this->talent_recruitment.'trn_candidate';
    }

    public function detail(): HasOne
    {
        return $this->hasOne(TrnCandidateDetailModel::class, 'kode_candidate', 'kode');
    }

    public function family(): HasMany
    {
        return $this->hasMany(TrnCandidateFamilyModel::class, 'kode_candidate', 'kode');
    }

    public function mcu(): HasMany
    {
        return $this->hasMany(TrnMcuModel::class, 'kode_candidate', 'kode');
    }

    public function onboarding(): HasMany
    {
        return $this->hasMany(TrnOnboardingModel::class, 'kode_candidate', 'kode');
    }
}
