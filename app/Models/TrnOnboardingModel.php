<?php

namespace App\Models;

// Read-only here: recruitment owns the talent_recruitment tables.
class TrnOnboardingModel extends ParentModel
{
    public $timestamps = false;

    public function __construct()
    {
        parent::__construct();
        $this->table = $this->talent_recruitment.'trn_onboarding';
    }
}
