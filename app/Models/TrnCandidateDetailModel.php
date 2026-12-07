<?php

namespace App\Models;

// Read-only here: recruitment owns the talent_recruitment tables.
class TrnCandidateDetailModel extends ParentModel
{
    protected $primaryKey = 'kode_candidate';

    protected $keyType = 'string';

    public $incrementing = false;

    public $timestamps = false;

    public function __construct()
    {
        parent::__construct();
        $this->table = $this->talent_recruitment.'trn_candidate_detail';
    }
}
