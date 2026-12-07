<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class TrnChangeRequestSODetailModel extends ParentModel
{
    public $timestamps = false;
    public function __construct()
    {
        parent::__construct();
        $this->table = $this->hr_trn.'trn_so_change_request_so_detail';
    }

    public function change_request(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo("App\Models\TrnChangeRequestModel", "id_trn_so_cr", "id");
    }

    public function so_detail(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo("App\Models\SODetailModel", "id_so_detail", "id");
    }
}
