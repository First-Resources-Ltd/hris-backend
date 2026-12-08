<?php

namespace App\Models;

class TrnUserLanguageModel extends ParentModel
{
    protected $connection = 'ess_transaction';

    protected $primaryKey = 'nik';

    protected $keyType = 'string';

    public $incrementing = false;

    public $timestamps = false;

    public function __construct(array $attributes = [])
    {
        parent::__construct($attributes);
        $this->table = $this->ess_trn.'trn_user_language';
    }
}
