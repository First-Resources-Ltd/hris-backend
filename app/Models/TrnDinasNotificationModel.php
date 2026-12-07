<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\HasMany;

class TrnDinasNotificationModel extends ParentModel
{
    protected $connection = 'ess_transaction';

    public const UPDATED_AT = null;

    public function __construct()
    {
        parent::__construct();
        $this->table = $this->ess_trn.'trn_dinas_notification';
    }

    public function reads(): HasMany
    {
        return $this->hasMany(TrnDinasNotificationReadModel::class, 'id_notification', 'id');
    }
}
