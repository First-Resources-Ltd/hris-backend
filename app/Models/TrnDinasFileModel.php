<?php

// Keep in sync with api-employee-self-service/app/Models/TrnDinasFileModel.php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TrnDinasFileModel extends ParentModel
{
    public const OWNER_ROUND = 'round';

    public const OWNER_TRANSPORT_PASSENGER = 'transport_passenger';

    public const OWNER_HOTEL_PASSENGER = 'hotel_passenger';

    public const OWNER_CANCELLATION = 'cancellation';

    protected $connection = 'ess_transaction';

    // Rows are never edited and the table has no updated_at; DinasFileService::record() sets created_at.
    public $timestamps = false;

    protected $casts = ['seq' => 'integer', 'owner_id' => 'integer'];

    public function __construct()
    {
        parent::__construct();
        $this->table = $this->ess_trn.'trn_dinas_file';
    }

    public function trip(): BelongsTo
    {
        return $this->belongsTo(TrnDinasNewModel::class, 'id_dinas', 'id');
    }
}
